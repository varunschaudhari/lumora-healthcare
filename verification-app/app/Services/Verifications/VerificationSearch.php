<?php

namespace App\Services\Verifications;

use App\Enums\SearchField;
use App\Enums\VerificationStatus;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\Subscriber;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Crypto\BlindIndex;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Finding verifications: the universal search (one field and a term), the
 * filters and sorting shared by the search page and the verification list,
 * and the row each result is shown as.
 *
 * Every query starts from VerificationRecord, whose practice scope already
 * limits results to the practices the user can see; the patient and
 * subscriber look-ups are scoped the same way.
 */
final class VerificationSearch
{
    public const SORTS = ['created_at', 'verification_date', 'date_of_service', 'record_number', 'patient', 'updated_at'];

    /** Up to this many matching patients are passed as a list; more, as a subquery. */
    private const MAX_LISTED_IDS = 2000;

    /**
     * Validation rules for the filters, sorting and search term.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'practice' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', Rule::enum(VerificationStatus::class)],
            'form' => ['nullable', 'string', 'in:short,full'],
            'employee' => ['nullable', 'string', 'size:26'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'direction' => ['nullable', 'in:asc,desc'],
            'field' => ['nullable', Rule::enum(SearchField::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * The filters that narrow results: practice, status, form, employee and a
     * verification date range.
     *
     * @param  Builder<VerificationRecord>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<VerificationRecord>
     */
    public function filter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['practice'] ?? null, fn (Builder $q, string $id) => $q->where('verification_records.client_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('verification_records.status', $status))
            ->when($filters['form'] ?? null, fn (Builder $q, string $form) => $q->where('verification_records.form_type', $form))
            ->when($filters['employee'] ?? null, fn (Builder $q, string $id) => $q->where('verification_records.verified_by', $id))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->where('verification_records.verification_date', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->where('verification_records.verification_date', '<=', $to));
    }

    /**
     * Names of the filters in use, for the audit log (never their values'
     * meaning beyond that, and never the search term).
     *
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    public static function filtersUsed(array $filters): array
    {
        $used = [];
        foreach (['practice', 'status', 'form', 'employee', 'from', 'to'] as $name) {
            if (($filters[$name] ?? null) !== null && $filters[$name] !== '') {
                $used[] = $name;
            }
        }

        return $used;
    }

    /**
     * @param  Builder<VerificationRecord>  $query
     * @return Builder<VerificationRecord>
     */
    public function sort(Builder $query, ?string $sort, ?string $direction, string $default): Builder
    {
        $sort = in_array($sort, self::SORTS, true) ? $sort : $default;
        $direction = $direction === 'asc' ? 'asc' : 'desc';

        if ($sort === 'patient') {
            $query->orderBy(
                Patient::query()->withoutGlobalScopes()->select('last_name')->whereColumn('patients.id', 'verification_records.patient_id'),
                $direction,
            )->orderBy(
                Patient::query()->withoutGlobalScopes()->select('first_name')->whereColumn('patients.id', 'verification_records.patient_id'),
                $direction,
            );
        } else {
            $query->orderBy('verification_records.'.$sort, $direction);
        }

        // The same order every time for equal values, so pages don't overlap.
        return $query->orderByDesc('verification_records.created_at')->orderByDesc('verification_records.id');
    }

    /**
     * Narrows the query to records whose chosen field matches the term.
     *
     * @param  Builder<VerificationRecord>  $query
     * @return Builder<VerificationRecord>
     *
     * @throws ValidationException when the term can't be read for that field, such as a date that isn't one
     */
    public function search(Builder $query, SearchField $field, string $term): Builder
    {
        $term = trim($term);

        return match ($field) {
            SearchField::PatientName => $query->whereIn('verification_records.patient_id', self::ids(self::people(Patient::query(), $term))),
            SearchField::SubscriberName => $query->whereIn('verification_records.subscriber_id', self::ids(self::people(Subscriber::query(), $term))),
            SearchField::PatientId => $query->whereIn(
                'verification_records.patient_id',
                self::ids(Patient::query()->select('id')->where('practice_patient_id', 'like', self::prefix($term))),
            ),
            SearchField::DateOfBirth => $query->whereIn(
                'verification_records.patient_id',
                self::ids(Patient::query()->select('id')->where('dob_bidx', Patient::dobIndex(self::date($term)))),
            ),
            SearchField::MemberId => $query->where('verification_records.member_id_bidx', self::memberIdIndex($term)),
            SearchField::InsuranceCompany => $query->whereIn('verification_records.insurance_company_id', self::companies($term)),
            SearchField::GroupName => $query->where('verification_records.group_name', 'like', self::prefix($term)),
            SearchField::GroupNumber => $query->where('verification_records.group_number', 'like', self::prefix($term)),
            SearchField::RecordNumber => self::recordNumber($query, $term),
            SearchField::VerificationDate => $query->where('verification_records.verification_date', self::date($term)),
            SearchField::DateOfService => $query->where('verification_records.date_of_service', self::date($term)),
        };
    }

    /**
     * The verification list's quick search box: a verification ID if it
     * looks like one, otherwise a patient name.
     *
     * @param  Builder<VerificationRecord>  $query
     * @return Builder<VerificationRecord>
     */
    public function quick(Builder $query, string $term): Builder
    {
        $term = trim($term);
        $field = preg_match('/^(VER-|\d+$)/i', $term) === 1 ? SearchField::RecordNumber : SearchField::PatientName;

        return $this->search($query, $field, $term);
    }

    /**
     * Practices where this user may also change Completed records; null means all (admins).
     *
     * @return list<string>|null
     */
    public static function editsCompleted(User $user): ?array
    {
        if ($user->isAdmin()) {
            return null;
        }

        /** @var list<string> $ids */
        $ids = DB::table('client_user')->where('user_id', $user->getKey())->where('can_edit_completed', true)->pluck('client_id')->all();

        return $ids;
    }

    /**
     * The relations a result row needs.
     *
     * @return list<string>
     */
    public static function rowRelations(): array
    {
        return ['client:id,name,code', 'patient', 'insuranceCompany:id,name', 'verifier:id,name'];
    }

    /**
     * One result, as the results table shows it. The date of birth and
     * patient ID tell apart patients who share a name.
     *
     * @param  list<string>|null  $editsCompleted  from editsCompleted()
     * @return array<string, mixed>
     */
    public static function row(VerificationRecord $record, ?array $editsCompleted): array
    {
        return [
            'id' => $record->id,
            'recordNumber' => $record->record_number,
            'formType' => $record->form_type->value,
            'status' => $record->status->value,
            'eligibilityStatus' => $record->eligibility_status?->value,
            'practice' => $record->client->name,
            'patient' => [
                'id' => $record->patient->id,
                'name' => $record->patient->full_name,
                'dob' => $record->patient->dob,
                'practicePatientId' => $record->patient->practice_patient_id,
            ],
            'insuranceCompany' => $record->insuranceCompany?->name,
            'verificationDate' => $record->verification_date?->format('Y-m-d'),
            'dateOfService' => $record->date_of_service?->format('Y-m-d'),
            'verifiedBy' => $record->verifier?->name,
            'canEdit' => ! $record->isCompleted() || $editsCompleted === null || in_array($record->client_id, $editsCompleted, true),
            'canPdf' => $record->canHavePdf(),
        ];
    }

    /**
     * The matching patients' or subscribers' IDs as a list, looked up first
     * on their own indexes. Filtering verifications by a list keeps the
     * worst case to one pass over the records, whatever the database's
     * statistics say; a subquery here let MySQL pick a plan that compared
     * every match with every record (seconds instead of milliseconds). A
     * very broad search that matches more people than that falls back to the
     * subquery.
     *
     * @template TModel of Patient|Subscriber
     *
     * @param  Builder<TModel>  $people  selecting id
     * @return list<string>|Builder<TModel>
     */
    private static function ids(Builder $people): array|Builder
    {
        /** @var list<string> $ids */
        $ids = (clone $people)->limit(self::MAX_LISTED_IDS + 1)->pluck('id')->map(fn ($id): string => (string) $id)->all();

        return count($ids) > self::MAX_LISTED_IDS ? $people : $ids;
    }

    /**
     * Patients or subscribers whose names match: every word typed must be
     * the start of their first or last name, in either order. "Ave Sam"
     * finds Avery Sample and Sam Avery.
     *
     * @template TModel of Patient|Subscriber
     *
     * @param  Builder<TModel>  $people
     * @return Builder<TModel>
     */
    private static function people(Builder $people, string $term): Builder
    {
        $words = array_slice(preg_split('/[\s,]+/', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 4);

        if ($words === []) {
            self::invalid('Type a name to search for.');
        }

        $people->select('id');
        foreach ($words as $word) {
            $like = self::prefix($word);
            $people->where(fn (Builder $q) => $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like));
        }

        return $people;
    }

    /**
     * Insurance companies whose name, or one of their other names, contains the term.
     *
     * @return list<string>
     */
    private static function companies(string $term): array
    {
        if ($term === '') {
            self::invalid('Type part of an insurance company\'s name.');
        }

        $like = '%'.self::escapeLike($term).'%';

        /** @var list<string> $ids */
        $ids = InsuranceCompany::query()
            ->where('name', 'like', $like)
            ->orWhereHas('aliases', fn (Builder $q) => $q->where('alias', 'like', $like))
            ->pluck('id')
            ->all();

        return $ids;
    }

    /**
     * "VER-2026-001234" or its start, or just the last digits ("1234").
     *
     * @param  Builder<VerificationRecord>  $query
     * @return Builder<VerificationRecord>
     */
    private static function recordNumber(Builder $query, string $term): Builder
    {
        $term = strtoupper($term);

        if (preg_match('/^\d{1,6}$/', $term) === 1) {
            return $query->where('verification_records.record_number', 'like', 'VER-%-'.str_pad($term, 6, '0', STR_PAD_LEFT));
        }

        if (preg_match('/^VER-[\d-]*$/', $term) === 1) {
            return $query->where('verification_records.record_number', 'like', self::prefix($term));
        }

        self::invalid('Enter a verification ID such as VER-2026-001234, or its last digits.');
    }

    private static function memberIdIndex(string $term): string
    {
        $index = BlindIndex::hash('member_id', $term);

        if ($index === null || BlindIndex::normalize('member_id', $term) === '') {
            self::invalid('Type the member ID.');
        }

        return $index;
    }

    /**
     * A date typed as 12/24/2026 or 2026-12-24, as Y-m-d.
     */
    private static function date(string $term): string
    {
        foreach (['!Y-m-d', '!m/d/Y', '!n/j/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, $term);
            } catch (InvalidFormatException) {
                continue;
            }
            // Reject dates that roll over, such as 02/30/2026.
            if ($date instanceof CarbonImmutable && $date->format(ltrim($format, '!')) === $term) {
                return $date->format('Y-m-d');
            }
        }

        self::invalid('Enter a date such as 12/24/2026.');
    }

    private static function prefix(string $term): string
    {
        if ($term === '') {
            self::invalid('Type something to search for.');
        }

        return self::escapeLike($term).'%';
    }

    private static function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['q' => $message]);
    }
}
