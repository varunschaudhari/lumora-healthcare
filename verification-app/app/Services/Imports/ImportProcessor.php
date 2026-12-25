<?php

namespace App\Services\Imports;

use App\Actions\Verifications\ImportContext;
use App\Actions\Verifications\SaveVerification;
use App\Enums\ImportKind;
use App\Enums\ImportResolution;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\Patient;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Audit\AuditLogger;
use App\Services\Verifications\PatientMatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The work behind an import, in steps a queued job can run a batch at a time:
 *
 * 1. stage: read the file once into import_rows (raw values, encrypted).
 * 2. checkBatch / finishCheck: parse and check each row, and look for
 *    possible duplicate patients in the practice. Nothing is merged: rows
 *    that may be an existing patient wait for an admin's decision.
 * 3. importBatch: create the verifications, a batch per transaction. A
 *    row is marked imported in the same transaction as its verification,
 *    so a resumed or repeated batch never imports a row twice. For an
 *    appointment schedule each row is a Pending verification, left out when
 *    the patient already has a verification for that date of service.
 * 4. purgeRaw: 30 days after an import finishes, delete the file and the
 *    rows' raw values.
 */
final class ImportProcessor
{
    public function __construct(
        private readonly ImportFiles $files,
        private readonly SpreadsheetReader $reader,
        private readonly PatientMatcher $matcher,
        private readonly SaveVerification $save,
        private readonly AuditLogger $audit,
    ) {}

    public static function batchSize(): int
    {
        return max(1, (int) config('lumora.imports.batch_size'));
    }

    /**
     * Reads every row of the file into import_rows, once.
     */
    public function stage(Import $import): void
    {
        if (ImportRow::query()->where('import_id', $import->id)->exists()) {
            return;
        }

        $total = $this->files->withDecrypted($import, function (string $path, string $type) use ($import): int {
            $batch = [];
            $total = 0;
            $now = now();

            foreach ($this->reader->rows($path, $type, $import->sheet_name) as $number => $cells) {
                $batch[] = [
                    'import_id' => $import->id,
                    'client_id' => $import->client_id,
                    'row_number' => $number,
                    'status' => ImportRowStatus::Unchecked->value,
                    // The same format as the model's encrypted:array cast.
                    'raw_data_enc' => Crypt::encryptString(json_encode($cells, JSON_THROW_ON_ERROR)),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $total++;

                if (count($batch) === 500) {
                    DB::table('import_rows')->insert($batch);
                    $batch = [];
                }
            }
            if ($batch !== []) {
                DB::table('import_rows')->insert($batch);
            }

            return $total;
        });

        $import->forceFill(['total_rows' => $total])->save();
    }

    /**
     * Clears an earlier check, including duplicate decisions, before checking again.
     */
    public function resetCheck(Import $import): void
    {
        ImportRow::query()->where('import_id', $import->id)->update([
            'status' => ImportRowStatus::Unchecked->value,
            'errors' => null,
            'patient_key' => null,
            'candidate_patient_ids' => null,
            'resolution' => null,
            'resolved_patient_id' => null,
        ]);

        $import->forceFill([
            'status' => ImportStatus::Checking,
            'problem' => null,
            'findings' => null,
            'valid_rows' => 0,
            'duplicate_rows' => 0,
            'error_rows' => 0,
            'skipped_rows' => 0,
            'checked_at' => null,
        ])->save();
    }

    /**
     * Checks the rows after $afterRow, a batch at a time. Returns the last
     * row number checked, or null when every row has been checked.
     */
    public function checkBatch(Import $import, int $afterRow): ?int
    {
        $rows = ImportRow::query()
            ->where('import_id', $import->id)
            ->where('row_number', '>', $afterRow)
            ->orderBy('row_number')
            ->limit(self::batchSize())
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $parser = new RowParser;
        /** @var array<int|string, string|null> $mapping */
        $mapping = $import->column_mapping ?? [];
        $employees = [];
        $payers = [];

        foreach ($rows as $row) {
            $parsed = $parser->parse($row->raw_data_enc ?? [], $mapping, $import);

            if ($parsed->unknownEmployee !== null) {
                $employees[$parsed->unknownEmployee] = ($employees[$parsed->unknownEmployee] ?? 0) + 1;
            }
            if ($parsed->unknownPayer !== null) {
                $payers[$parsed->unknownPayer] = ($payers[$parsed->unknownPayer] ?? 0) + 1;
            }

            $row->patient_key = $parsed->patientKey;
            $row->errors = $parsed->isValid() ? null : $parsed->errors;
            $row->candidate_patient_ids = null;

            if (! $parsed->isValid()) {
                $row->status = ImportRowStatus::Error;
            } else {
                $data = $parsed->data;
                $candidates = [];
                foreach ($this->matcher->candidates(
                    $import->client_id,
                    (string) $data['patient_first_name'],
                    (string) $data['patient_last_name'],
                    $data['patient_dob'],
                    $data['practice_patient_id'],
                ) as $candidate) {
                    $candidates[] = (string) $candidate->id;
                }

                $row->status = $candidates === [] ? ImportRowStatus::Valid : ImportRowStatus::PossibleDuplicate;
                $row->candidate_patient_ids = $candidates === [] ? null : $candidates;
            }

            $row->save();
        }

        // Add this batch's unknown names to the import's findings.
        DB::transaction(function () use ($import, $employees, $payers): void {
            $locked = Import::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            $findings = $locked->findings ?? [];
            foreach (['unknown_employees' => $employees, 'unknown_payers' => $payers] as $key => $names) {
                foreach ($names as $name => $count) {
                    $findings[$key][$name] = ($findings[$key][$name] ?? 0) + $count;
                }
            }
            $locked->forceFill(['findings' => $findings])->save();
        });

        return $rows->last()->row_number;
    }

    public function finishCheck(Import $import, ?User $actor = null): void
    {
        $import->refresh();
        $import->forceFill([
            ...$this->counts($import),
            'status' => ImportStatus::Checked,
            'checked_at' => now(),
        ])->save();

        $this->audit->record('import.checked', $import, $import->client_id, [], [
            'rows' => $import->total_rows,
            'valid' => $import->valid_rows,
            'possible_duplicates' => $import->duplicate_rows,
            'errors' => $import->error_rows,
        ], $actor);
    }

    /**
     * An admin's decision for the rows of one possible duplicate patient (all
     * rows with the same patient key). Linking is only to a patient the check
     * offered as a candidate.
     */
    public function resolve(Import $import, string $patientKey, ImportResolution $resolution, ?string $patientId, User $actor): int
    {
        $rows = ImportRow::query()
            ->where('import_id', $import->id)
            ->where('patient_key', $patientKey)
            ->where('status', ImportRowStatus::PossibleDuplicate->value)
            ->get();

        if ($rows->isEmpty()) {
            return 0;
        }
        if ($resolution === ImportResolution::LinkExisting) {
            $candidates = $rows->flatMap(fn (ImportRow $row): array => $row->candidate_patient_ids ?? [])->unique()->all();
            if ($patientId === null || ! in_array($patientId, $candidates, true)) {
                throw ValidationException::withMessages(['patient_id' => 'Choose one of the patients the check found.']);
            }
        }

        ImportRow::query()->whereIn('id', $rows->pluck('id'))->update([
            'resolution' => $resolution->value,
            'resolved_patient_id' => $resolution === ImportResolution::LinkExisting ? $patientId : null,
            'status' => $resolution === ImportResolution::Skip ? ImportRowStatus::Skipped->value : ImportRowStatus::PossibleDuplicate->value,
        ]);
        $import->forceFill($this->counts($import))->save();

        $this->audit->record('import.duplicate_resolved', $import, $import->client_id, [], [
            'resolution' => $resolution->value,
            'rows' => $rows->count(),
        ], $actor);

        return $rows->count();
    }

    /**
     * Possible duplicate patients still waiting for a decision.
     */
    public function unresolvedKeys(Import $import): int
    {
        return ImportRow::query()
            ->where('import_id', $import->id)
            ->where('status', ImportRowStatus::PossibleDuplicate->value)
            ->whereNull('resolution')
            ->distinct()
            ->count('patient_key');
    }

    /**
     * Imports the next batch of ready rows in one transaction. Returns true
     * while rows remain, false once the import has finished (or isn't running).
     */
    public function importBatch(Import $import): bool
    {
        return DB::transaction(function () use ($import): bool {
            // One batch at a time per import, even with two workers.
            $locked = Import::query()->whereKey($import->id)->lockForUpdate()->first();
            if ($locked === null || $locked->status !== ImportStatus::Importing) {
                return false;
            }

            $rows = ImportRow::query()
                ->where('import_id', $locked->id)
                ->whereIn('status', [ImportRowStatus::Valid->value, ImportRowStatus::PossibleDuplicate->value])
                ->whereNull('verification_id')
                ->where(fn ($q) => $q->where('status', ImportRowStatus::Valid->value)->orWhereIn('resolution', [ImportResolution::LinkExisting->value, ImportResolution::CreateNew->value]))
                ->orderBy('row_number')
                ->limit(self::batchSize())
                ->get();

            if ($rows->isEmpty()) {
                $this->finishImport($locked);

                return false;
            }

            $actor = User::query()->findOrFail($locked->started_by ?? $locked->uploaded_by);
            $parser = new RowParser;
            /** @var array<int|string, string|null> $mapping */
            $mapping = $locked->column_mapping ?? [];
            // Patients created in this batch, by patient key, for later rows of the same person.
            $created = [];

            foreach ($rows as $row) {
                $parsed = $parser->parse($row->raw_data_enc ?? [], $mapping, $locked);
                if (! $parsed->isValid()) {
                    $row->forceFill(['status' => ImportRowStatus::Error, 'errors' => $parsed->errors])->save();

                    continue;
                }

                $patientId = $row->resolved_patient_id ?? ($row->patient_key !== null ? ($created[$row->patient_key] ?? null) : null);
                $data = $parsed->data + ($patientId !== null ? ['patient_id' => $patientId] : ['create_new_patient' => true]);
                $schedule = $locked->kind === ImportKind::Schedule;

                // Schedules overlap: an appointment that already has a verification isn't requested again.
                if ($schedule && $patientId !== null && VerificationRecord::query()
                    ->where('client_id', $locked->client_id)
                    ->where('patient_id', $patientId)
                    ->whereDate('date_of_service', (string) $data['date_of_service'])
                    ->exists()) {
                    $row->forceFill(['status' => ImportRowStatus::AlreadyRequested])->save();

                    continue;
                }

                try {
                    $record = $this->save->handle($actor, $data, null, new ImportContext(
                        $locked->id,
                        $parsed->employeeId,
                        // A schedule's verification hasn't happened yet: it's requested now.
                        $schedule ? CarbonImmutable::now() : self::happenedAt((string) $data['verification_date']),
                    ));
                } catch (ValidationException $e) {
                    $row->forceFill(['status' => ImportRowStatus::Error, 'errors' => self::errorsFrom($e)])->save();

                    continue;
                }

                $row->forceFill(['status' => ImportRowStatus::Imported, 'verification_id' => $record->id])->save();

                if ($patientId === null && $row->patient_key !== null) {
                    // Later rows for the same person use this patient.
                    $created[$row->patient_key] = $record->patient_id;
                    ImportRow::query()
                        ->where('import_id', $locked->id)
                        ->where('patient_key', $row->patient_key)
                        ->whereNull('resolved_patient_id')
                        ->update(['resolved_patient_id' => $record->patient_id]);
                }
            }

            // Touched even when no count changed, so a stalled import shows as stalled.
            $locked->forceFill($this->counts($locked))->touch();

            return true;
        });
    }

    /**
     * Deletes the file and every row's raw values once an import has been
     * finished (or cancelled) for longer than the keep period.
     */
    public function purgeRaw(Import $import): void
    {
        $this->files->delete($import);
        ImportRow::query()->where('import_id', $import->id)->update(['raw_data_enc' => null]);
        $import->forceFill(['storage_path' => null, 'raw_purged_at' => now()])->save();

        $this->audit->record('import.raw_deleted', $import, $import->client_id, [], [
            'rows' => $import->total_rows,
        ]);
    }

    private function finishImport(Import $import): void
    {
        $import->forceFill([
            ...$this->counts($import),
            'status' => ImportStatus::Completed,
            'finished_at' => now(),
        ])->save();

        $this->audit->record('import.completed', $import, $import->client_id, [], [
            'imported' => $import->imported_rows,
            'errors' => $import->error_rows,
            'skipped' => $import->skipped_rows,
            ...($import->kind === ImportKind::Schedule ? ['already_requested' => $this->alreadyRequested($import)] : []),
        ], User::query()->find($import->started_by));
    }

    /**
     * Schedule rows left out because the appointment already had a verification.
     */
    public function alreadyRequested(Import $import): int
    {
        return ImportRow::query()->where('import_id', $import->id)->where('status', ImportRowStatus::AlreadyRequested->value)->count();
    }

    /**
     * @return array{valid_rows: int, duplicate_rows: int, error_rows: int, imported_rows: int, skipped_rows: int}
     */
    private function counts(Import $import): array
    {
        /** @var array<string, int> $byStatus */
        $byStatus = ImportRow::query()->where('import_id', $import->id)
            ->toBase()->select('status')->selectRaw('COUNT(*) as n')->groupBy('status')
            ->pluck('n', 'status')->map(fn ($n): int => (int) $n)->all();

        return [
            'valid_rows' => $byStatus[ImportRowStatus::Valid->value] ?? 0,
            'duplicate_rows' => $byStatus[ImportRowStatus::PossibleDuplicate->value] ?? 0,
            'error_rows' => $byStatus[ImportRowStatus::Error->value] ?? 0,
            'imported_rows' => $byStatus[ImportRowStatus::Imported->value] ?? 0,
            'skipped_rows' => $byStatus[ImportRowStatus::Skipped->value] ?? 0,
        ];
    }

    /**
     * When the verification happened: midday (US Central) on its verification date.
     */
    private static function happenedAt(string $verificationDate): CarbonImmutable
    {
        return CarbonImmutable::parse($verificationDate.' 12:00', (string) config('lumora.report_timezone'))->utc();
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    private static function errorsFrom(ValidationException $e): array
    {
        $errors = [];
        foreach ($e->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $errors[] = ['field' => (string) $field, 'message' => (string) $message];
            }
        }

        return $errors;
    }

    /**
     * The patient details on a possible duplicate's first row, for the decision screen.
     *
     * @return array{firstName: string|null, lastName: string|null, dob: string|null, practicePatientId: string|null}
     */
    public static function patientOf(ImportRow $row, Import $import): array
    {
        $parsed = (new RowParser)->parse($row->raw_data_enc ?? [], $import->column_mapping ?? [], $import);

        return [
            'firstName' => $parsed->data['patient_first_name'] ?? null,
            'lastName' => $parsed->data['patient_last_name'] ?? null,
            'dob' => $parsed->data['patient_dob'] ?? null,
            'practicePatientId' => $parsed->data['practice_patient_id'] ?? null,
        ];
    }

    /**
     * Whether a candidate is the same person exactly: same first and last
     * name (ignoring case), date of birth, and patient ID (or neither has one).
     *
     * @param  array{firstName: string|null, lastName: string|null, dob: string|null, practicePatientId: string|null}  $person
     */
    public static function isExactMatch(array $person, Patient $patient): bool
    {
        return mb_strtolower((string) $person['firstName']) === mb_strtolower($patient->first_name)
            && mb_strtolower((string) $person['lastName']) === mb_strtolower($patient->last_name)
            && $person['dob'] === $patient->dob
            && mb_strtolower((string) $person['practicePatientId']) === mb_strtolower((string) $patient->practice_patient_id);
    }
}
