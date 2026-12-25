<?php

namespace App\Actions\Verifications;

use App\Enums\BenefitCategory;
use App\Enums\FormType;
use App\Enums\Relationship;
use App\Enums\VerificationStatus;
use App\Models\Patient;
use App\Models\Subscriber;
use App\Models\User;
use App\Models\VerificationBenefit;
use App\Models\VerificationFullDetail;
use App\Models\VerificationRecord;
use App\Models\VerificationStatusHistory;
use App\Services\Access\ClientAccess;
use App\Services\Audit\AuditLogger;
use App\Services\Verifications\PatientMatcher;
use App\Services\Verifications\VerificationData;
use App\Services\Verifications\VerificationNumbers;
use App\Services\Worklist\DueDates;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or edits one verification, with everything that must happen with
 * it in the same transaction: the patient and subscriber, the full-form
 * details, the status history and the audit log.
 *
 * Rules enforced here, whatever the request:
 * - A new patient is never created when a possible match exists unless staff
 *   confirmed it's a different person, and nothing is ever merged.
 * - An edit is refused when someone else saved the record since it was
 *   opened (lock_version).
 * - A Completed record changes only for staff allowed to edit completed
 *   records, and only with a reason.
 *
 * Worklist fields are set here too: a new verification is assigned to whoever
 * starts it (imports stay unassigned), open work gets its due date, a retry
 * date is kept only while it's Failed, and a retry of a failed verification
 * is the next attempt.
 */
final class SaveVerification
{
    /**
     * A save that hits a database deadlock is run again from the start, up to this many times.
     */
    private const ATTEMPTS = 3;

    public function __construct(
        private readonly ClientAccess $access,
        private readonly AuditLogger $audit,
        private readonly PatientMatcher $matcher,
        private readonly VerificationNumbers $numbers,
        private readonly DueDates $dueDates,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Validated by SaveVerificationRequest, or parsed by the import.
     * @param  ImportContext|null  $import  For a new verification from a spreadsheet import.
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function handle(User $actor, array $data, ?VerificationRecord $record = null, ?ImportContext $import = null): VerificationRecord
    {
        return DB::transaction(function () use ($actor, $data, $record, $import): VerificationRecord {
            $before = null;
            $fromStatus = null;

            if ($record !== null) {
                $record = $this->lockForEdit($actor, $record, $data);
                $before = VerificationData::snapshot($record);
                $fromStatus = $record->status;
                $clientId = $record->client_id;
            } else {
                $clientId = (string) $data['client_id'];
                $record = new VerificationRecord([
                    'client_id' => $clientId,
                    'form_type' => FormType::from((string) $data['form_type']),
                    'created_by' => $actor->getKey(),
                    'verified_by' => $import !== null ? $import->verifiedBy : $actor->getKey(),
                    'source' => $import !== null ? 'import' : 'manual',
                    'import_id' => $import?->importId,
                ]);
                $previous = $this->previousVerification($clientId, $data);
                $record->previous_verification_id = $previous?->id;
                // Retrying a failed verification is its next attempt; re-verifying a finished one starts again at 1.
                $record->attempt = $previous?->status === VerificationStatus::Failed ? min(255, $previous->attempt + 1) : 1;

                if ($import === null) {
                    $record->assigned_to = $actor->getKey();
                    $record->assigned_at = now();
                }
            }

            $toStatus = VerificationStatus::from((string) $data['status']);
            $patient = $this->resolvePatient($actor, $clientId, $data, $import !== null);
            $subscriber = $this->resolveSubscriber($actor, $clientId, $patient, $data, $record);

            $record->patient_id = $patient->id;
            $record->subscriber_id = $subscriber?->id;

            foreach (VerificationData::RECORD_FIELDS as $field) {
                $record->setAttribute($field, $data[$field] ?? null);
            }

            $record->status = $toStatus;
            if ($toStatus !== VerificationStatus::Failed) {
                $record->failure_reason = null;
                $record->failure_comment = null;
                $record->retry_on = null;
            }

            // Open work is due before the appointment; finished work isn't due.
            $record->due_on = in_array($toStatus, [VerificationStatus::Draft, VerificationStatus::Pending], true)
                ? CarbonImmutable::parse($this->dueDates->dueOn($record->date_of_service, $record->created_at ?? now()))
                : null;

            if ($toStatus === VerificationStatus::Completed && $fromStatus !== VerificationStatus::Completed) {
                $record->completed_at = $import->happenedAt ?? now();
            } elseif ($toStatus !== VerificationStatus::Completed) {
                $record->completed_at = null;
            }

            // The verifying employee is whoever recorded the outcome (for an import, the one named in the sheet).
            if ($import === null && $fromStatus !== $toStatus && in_array($toStatus, [VerificationStatus::Completed, VerificationStatus::Failed], true)) {
                $record->verified_by = $actor->getKey();
            }

            $record->updated_by = $actor->getKey();

            if ($record->exists) {
                $record->lock_version = $record->lock_version + 1;
            } else {
                $record->record_number = $this->numbers->next();
                $record->lock_version = 1;
            }

            $record->save();

            if ($record->isFull()) {
                $this->saveFullForm($record, $data);
            }

            if ($fromStatus !== $toStatus) {
                VerificationStatusHistory::create([
                    'verification_id' => $record->id,
                    'client_id' => $record->client_id,
                    'from_status' => $fromStatus,
                    'to_status' => $toStatus,
                    'failure_reason' => $record->failure_reason,
                    'comment' => $toStatus === VerificationStatus::Failed ? $record->failure_comment : ($data['edit_reason'] ?? null),
                    'changed_by' => $import !== null ? $import->verifiedBy : $actor->getKey(),
                    'changed_at' => $import->happenedAt ?? now(),
                ]);
            }

            $this->writeAudit($actor, $record, $before, $fromStatus, $toStatus, $data['edit_reason'] ?? null);

            return $record;
        }, self::ATTEMPTS);
    }

    /**
     * Re-reads the record under a row lock and checks it may still be edited.
     *
     * @param  array<string, mixed>  $data
     */
    private function lockForEdit(User $actor, VerificationRecord $record, array $data): VerificationRecord
    {
        $fresh = VerificationRecord::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

        if ($fresh->lock_version !== (int) ($data['lock_version'] ?? 0)) {
            $who = $fresh->updater->name ?? 'Someone else';
            $when = $fresh->updated_at?->timezone((string) config('lumora.report_timezone'))->format('M j, Y g:i A T');

            throw ValidationException::withMessages([
                'lock_version' => "{$who} saved this verification".($when !== null ? " at {$when}" : '')
                    .' while you were editing it. Your changes were not saved. Reload the page to see the latest version, then make your changes again.',
            ]);
        }

        if ($fresh->isCompleted()) {
            if (! $this->access->canEditCompleted($actor, $fresh->client_id)) {
                throw new AuthorizationException('You are not allowed to change a completed verification.');
            }

            if (trim((string) ($data['edit_reason'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'edit_reason' => 'Give a reason for changing a completed verification.',
                ]);
            }
        }

        return $fresh;
    }

    /**
     * The earlier verification this one starts from (Re-verify or Retry).
     *
     * @param  array<string, mixed>  $data
     */
    private function previousVerification(string $clientId, array $data): ?VerificationRecord
    {
        $previousId = $data['previous_verification_id'] ?? null;

        if ($previousId === null) {
            return null;
        }

        $previous = VerificationRecord::query()->where('client_id', $clientId)->whereKey($previousId)->first(['id', 'status', 'attempt']);

        if ($previous === null) {
            throw ValidationException::withMessages(['previous_verification_id' => 'The earlier verification was not found in this practice.']);
        }

        return $previous;
    }

    /**
     * Uses the chosen patient (and saves any corrections to their details), or
     * creates a new one. Never picks an existing patient on its own. An
     * import uses a chosen patient as it is: a spreadsheet's spelling never
     * overwrites a patient's details.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolvePatient(User $actor, string $clientId, array $data, bool $fromImport = false): Patient
    {
        $details = [
            'first_name' => trim((string) $data['patient_first_name']),
            'last_name' => trim((string) $data['patient_last_name']),
            'practice_patient_id' => self::clean($data['practice_patient_id'] ?? null),
            'dob' => self::date($data['patient_dob'] ?? null),
        ];
        $patientId = self::clean($data['patient_id'] ?? null);

        $this->ensurePracticePatientIdIsFree($clientId, $details['practice_patient_id'], $patientId);

        if ($patientId !== null) {
            $patient = Patient::query()->where('client_id', $clientId)->whereKey($patientId)->first();

            if ($patient === null) {
                throw ValidationException::withMessages(['patient_id' => 'Choose a patient from this practice.']);
            }

            if ($fromImport) {
                return $patient;
            }

            $oldDob = $patient->dob;
            if ($details['dob'] === $oldDob) {
                // Encrypting the same date again would look like a change.
                unset($details['dob']);
            }
            $patient->fill($details);

            if ($patient->isDirty()) {
                $patient->save();
                $changes = AuditLogger::changesOf($patient);
                unset($changes['dob_enc'], $changes['dob_bidx']);
                if (array_key_exists('dob', $details)) {
                    $changes['dob'] = ['old' => $oldDob, 'new' => $patient->dob];
                }
                $this->audit->record('patient.updated', $patient, $clientId, $changes, actor: $actor);
            }

            return $patient;
        }

        $matches = $this->matcher->candidates($clientId, $details['first_name'], $details['last_name'], $details['dob'], $details['practice_patient_id']);

        if ($matches->isNotEmpty() && ! filter_var($data['create_new_patient'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw ValidationException::withMessages([
                'patient_id' => 'This may be a patient who is already in this practice. Choose them from the list, or confirm this is a different person.',
            ]);
        }

        $patient = Patient::create([...$details, 'client_id' => $clientId, 'created_by' => $actor->getKey()]);

        $this->audit->record('patient.created', $patient, $clientId, [
            'first_name' => ['old' => null, 'new' => $patient->first_name],
            'last_name' => ['old' => null, 'new' => $patient->last_name],
            'practice_patient_id' => ['old' => null, 'new' => $patient->practice_patient_id],
            'dob' => ['old' => null, 'new' => $patient->dob],
        ], actor: $actor);

        return $patient;
    }

    private function ensurePracticePatientIdIsFree(string $clientId, ?string $practicePatientId, ?string $exceptPatientId): void
    {
        if ($practicePatientId === null) {
            return;
        }

        $taken = Patient::query()
            ->where('client_id', $clientId)
            ->where('practice_patient_id', $practicePatientId)
            ->when($exceptPatientId !== null, fn ($query) => $query->whereKeyNot($exceptPatientId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'practice_patient_id' => 'Another patient in this practice already has this patient ID. Choose that patient instead.',
            ]);
        }
    }

    /**
     * Subscriber rows are never edited in place. The record keeps its current
     * subscriber if nothing changed; otherwise an exact name and date-of-birth
     * match is reused, or a new row is created.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveSubscriber(User $actor, string $clientId, Patient $patient, array $data, VerificationRecord $record): ?Subscriber
    {
        $relationship = isset($data['relationship_to_subscriber']) ? Relationship::tryFrom((string) $data['relationship_to_subscriber']) : null;

        if ($relationship === Relationship::Self) {
            $first = $patient->first_name;
            $last = $patient->last_name;
            $dob = $patient->dob;
        } else {
            $first = self::clean($data['subscriber_first_name'] ?? null);
            $last = self::clean($data['subscriber_last_name'] ?? null);
            $dob = self::date($data['subscriber_dob'] ?? null);
        }

        if ($first === null || $last === null) {
            return null;
        }

        $current = $record->subscriber_id !== null ? Subscriber::query()->find($record->subscriber_id) : null;
        if ($current !== null && $current->first_name === $first && $current->last_name === $last && $current->dob === $dob) {
            return $current;
        }

        if ($dob !== null) {
            $existing = Subscriber::query()
                ->where('client_id', $clientId)
                ->where('dob_bidx', Subscriber::dobIndex($dob))
                ->where('first_name', $first)
                ->where('last_name', $last)
                ->get()
                // Names compare without case in the database; reuse only an exact match.
                ->first(fn (Subscriber $subscriber): bool => $subscriber->first_name === $first && $subscriber->last_name === $last);

            if ($existing !== null) {
                return $existing;
            }
        }

        return Subscriber::create([
            'client_id' => $clientId,
            'first_name' => $first,
            'last_name' => $last,
            'dob' => $dob,
            'created_by' => $actor->getKey(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveFullForm(VerificationRecord $record, array $data): void
    {
        $details = ['client_id' => $record->client_id, 'missing_tooth_clause' => $data['missing_tooth_clause'] ?? null];
        foreach ([...VerificationFullDetail::AMOUNT_FIELDS, ...VerificationFullDetail::TEXT_FIELDS] as $field) {
            $details[$field] = $data[$field] ?? null;
        }

        VerificationFullDetail::query()->updateOrCreate(['verification_id' => $record->id], $details);

        /** @var array<string, array<string, mixed>> $benefits */
        $benefits = $data['benefits'] ?? [];
        foreach (BenefitCategory::cases() as $category) {
            $values = ['client_id' => $record->client_id];
            foreach (VerificationBenefit::FIELDS as $field) {
                $values[$field] = $benefits[$category->value][$field] ?? null;
            }

            VerificationBenefit::query()->updateOrCreate(
                ['verification_id' => $record->id, 'category' => $category->value],
                $values,
            );
        }

        // These rows are a list that is replaced as a whole; the audit log keeps the old values.
        $record->frequencyLimits()->delete();
        foreach (array_values($data['frequency_limits'] ?? []) as $order => $row) {
            $record->frequencyLimits()->create([
                'client_id' => $record->client_id,
                'procedure_key' => $row['procedure_key'],
                'procedure_label' => $row['procedure_key'] === 'other' ? ($row['procedure_label'] ?? null) : null,
                'limit_text' => $row['limit_text'] ?? null,
                'last_service_date' => $row['last_service_date'] ?? null,
                'notes' => $row['notes'] ?? null,
                'sort_order' => $order,
            ]);
        }

        $record->customFields()->delete();
        foreach (array_values($data['custom_fields'] ?? []) as $order => $row) {
            $record->customFields()->create([
                'client_id' => $record->client_id,
                'label' => $row['label'],
                'value' => $row['value'] ?? null,
                'sort_order' => $order,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>|null  $before
     */
    private function writeAudit(
        User $actor,
        VerificationRecord $record,
        ?array $before,
        ?VerificationStatus $fromStatus,
        VerificationStatus $toStatus,
        ?string $reason,
    ): void {
        $record->unsetRelations();
        $after = VerificationData::snapshot($record);
        $meta = ['record_number' => $record->record_number, 'form_type' => $record->form_type->value, 'lock_version' => $record->lock_version];

        if ($before === null) {
            $this->audit->record('verification.created', $record, $record->client_id, VerificationData::diff([], $after), [
                ...$meta, 'status' => $toStatus->value, ...($record->import_id !== null ? ['import_id' => $record->import_id] : []),
            ], $actor);
        } else {
            $this->audit->record('verification.updated', $record, $record->client_id, VerificationData::diff($before, $after), $meta, $actor, $reason);
        }

        if ($fromStatus !== null && $fromStatus !== $toStatus) {
            $this->audit->record('verification.status_changed', $record, $record->client_id, [], [
                ...$meta, 'from' => $fromStatus->value, 'to' => $toStatus->value,
            ], $actor, $reason);
        }
    }

    private static function date(mixed $value): ?string
    {
        $value = self::clean($value);

        return $value !== null ? Carbon::parse($value)->format('Y-m-d') : null;
    }

    private static function clean(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
