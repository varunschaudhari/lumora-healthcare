<?php

namespace App\Services\Imports;

use App\Enums\FailureReason;
use App\Enums\ImportField;
use App\Enums\ImportKind;
use App\Enums\Relationship;
use App\Enums\VerificationStatus;
use App\Models\Import;
use App\Models\InsuranceCompany;
use App\Models\User;
use App\Services\Crypto\BlindIndex;
use App\Services\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * Turns one spreadsheet row into the data SaveVerification takes, or a list
 * of problems. Problems name the field, never the cell's value, so the error
 * report holds no patient details.
 *
 * Rules (Lumora's answers, 25 December 2026):
 * - With no status column, or a blank status: Failed if a failure reason is
 *   given, Completed if an eligibility result is given, otherwise Pending.
 * - An employee name matching a staff account (ignoring case) is credited;
 *   an unknown name leaves the employee blank and is listed in the summary.
 *
 * An appointment schedule (Lumora's answers, 26 December 2026) makes each row
 * a Pending verification: the patient's name, date of birth and an
 * appointment from today on are required; insurance and member ID may be
 * filled in later. Nothing about an outcome is read.
 */
final class RowParser
{
    /** @var array<string, string> normalised payer name or alias => company id */
    private array $payers = [];

    /** @var array<string, string> lower-case name or email => user id */
    private array $staff = [];

    private CarbonImmutable $today;

    public function __construct()
    {
        foreach (InsuranceCompany::query()->with('aliases:id,insurance_company_id,normalized_alias')->get(['id', 'normalized_name']) as $company) {
            $this->payers[(string) $company->normalized_name] = (string) $company->id;
            foreach ($company->aliases as $alias) {
                $this->payers[(string) $alias->normalized_alias] = (string) $company->id;
            }
        }
        foreach (User::query()->get(['id', 'name', 'email']) as $user) {
            $this->staff[mb_strtolower(trim($user->name))] ??= (string) $user->id;
            $this->staff[mb_strtolower(trim($user->email))] ??= (string) $user->id;
        }
        $this->today = ReportPeriod::today();
    }

    /**
     * Suggested field for each header (null: don't import), each field at most once.
     *
     * @param  list<string>  $headers
     * @return list<string|null>
     */
    public static function suggest(array $headers, string $formType, ImportKind $kind = ImportKind::History): array
    {
        $taken = [];
        $suggestions = [];

        foreach ($headers as $header) {
            $normalised = ImportField::normalise($header);
            $match = null;
            foreach (ImportField::cases() as $field) {
                if (isset($taken[$field->value]) || ! $field->allowedFor($formType, $kind)) {
                    continue;
                }
                if ($normalised !== '' && ($normalised === ImportField::normalise($field->label()) || in_array($normalised, $field->synonyms(), true))) {
                    $match = $field->value;
                    break;
                }
            }
            if ($match !== null) {
                $taken[$match] = true;
            }
            $suggestions[] = $match;
        }

        return $suggestions;
    }

    /**
     * What a mapping is missing or gets wrong, as messages for the page.
     *
     * @param  array<int|string, string|null>  $mapping  column index => field
     * @return list<string>
     */
    public static function mappingProblems(array $mapping, ImportKind $kind = ImportKind::History): array
    {
        $fields = array_values(array_filter($mapping));
        $problems = [];

        foreach (array_count_values($fields) as $field => $count) {
            if ($count > 1) {
                $problems[] = ImportField::from($field)->label().' is chosen for more than one column.';
            }
        }

        $has = fn (ImportField $field): bool => in_array($field->value, $fields, true);
        if ($has(ImportField::PatientName) && ($has(ImportField::PatientFirstName) || $has(ImportField::PatientLastName))) {
            $problems[] = 'Choose either one patient name column, or separate first and last name columns, not both.';
        } elseif (! $has(ImportField::PatientName) && ! ($has(ImportField::PatientFirstName) && $has(ImportField::PatientLastName))) {
            $problems[] = 'Choose the column with the patient’s name (one column, or first and last name columns).';
        }
        $required = $kind === ImportKind::Schedule
            // A schedule needs who the patient is and the appointment; insurance can be filled in later.
            ? [ImportField::PatientDob, ImportField::DateOfService]
            : [ImportField::PatientDob, ImportField::InsuranceCompany, ImportField::MemberId, ImportField::VerificationDate];
        foreach ($required as $field) {
            if (! $has($field)) {
                $problems[] = 'Choose the column with the '.lcfirst($field->label()).'.';
            }
        }

        return $problems;
    }

    /**
     * @param  list<string|int|float|null>  $cells
     * @param  array<int|string, string|null>  $mapping  column index => field
     */
    public function parse(array $cells, array $mapping, Import $import): ParsedRow
    {
        $row = new ParsedRow;
        /** @var array<string, string|int|float|null> $value */
        $value = [];
        foreach ($mapping as $index => $field) {
            if ($field !== null && $field !== '') {
                $value[$field] = $cells[(int) $index] ?? null;
            }
        }
        $text = fn (ImportField $field): ?string => self::text($value[$field->value] ?? null);

        // Names: one column ("Last, First" or "First Last"), or two.
        [$first, $last] = array_key_exists(ImportField::PatientName->value, $value)
            ? self::splitName($text(ImportField::PatientName))
            : [$text(ImportField::PatientFirstName), $text(ImportField::PatientLastName)];
        [$subFirst, $subLast] = array_key_exists(ImportField::SubscriberName->value, $value)
            ? self::splitName($text(ImportField::SubscriberName))
            : [$text(ImportField::SubscriberFirstName), $text(ImportField::SubscriberLastName)];

        $data = [
            'client_id' => $import->client_id,
            'form_type' => $import->form_type->value,
            'patient_first_name' => $first,
            'patient_last_name' => $last,
            'practice_patient_id' => $text(ImportField::PracticePatientId),
            'patient_dob' => $this->date($row, ImportField::PatientDob, $value, birthDate: true),
            'date_of_service' => $this->date($row, ImportField::DateOfService, $value, allowFuture: true),
            'subscriber_first_name' => $subFirst,
            'subscriber_last_name' => $subLast,
            'subscriber_dob' => $this->date($row, ImportField::SubscriberDob, $value, birthDate: true),
            'plan_name' => $text(ImportField::PlanName),
            'member_id' => $text(ImportField::MemberId),
            'group_name' => $text(ImportField::GroupName),
            'group_number' => $text(ImportField::GroupNumber),
            'payer_id' => $text(ImportField::PayerId),
            'verification_date' => $this->date($row, ImportField::VerificationDate, $value),
            'effective_date' => $this->date($row, ImportField::EffectiveDate, $value, allowFuture: true),
            'termination_date' => $this->date($row, ImportField::TerminationDate, $value, allowFuture: true),
            'individual_deductible' => $this->money($row, ImportField::IndividualDeductible, $value),
            'remaining_individual_deductible' => $this->money($row, ImportField::RemainingIndividualDeductible, $value),
            'annual_maximum' => $this->money($row, ImportField::AnnualMaximum, $value),
            'remaining_annual_maximum' => $this->money($row, ImportField::RemainingAnnualMaximum, $value),
            'failure_comment' => $text(ImportField::FailureComment),
            'reference_number' => $text(ImportField::ReferenceNumber),
            'rep_name' => $text(ImportField::RepName),
            'call_reference_number' => $text(ImportField::CallReferenceNumber),
            'remarks' => $text(ImportField::Remarks),
        ];

        $schedule = $import->kind === ImportKind::Schedule;

        // Required for every imported verification (it is never a draft).
        $required = $schedule
            ? [[ImportField::PatientFirstName, $first], [ImportField::PatientLastName, $last],
                [ImportField::PatientDob, $data['patient_dob']], [ImportField::DateOfService, $data['date_of_service']]]
            : [[ImportField::PatientFirstName, $first], [ImportField::PatientLastName, $last],
                [ImportField::PatientDob, $data['patient_dob']], [ImportField::MemberId, $data['member_id']],
                [ImportField::VerificationDate, $data['verification_date']]];
        foreach ($required as [$field, $current]) {
            if ($current === null && ! $row->hasError($field)) {
                $row->error($field, 'is missing');
            }
        }

        // A schedule is for appointments still to come.
        if ($schedule && $data['date_of_service'] !== null && $data['date_of_service'] < $this->today->toDateString()) {
            $row->error(ImportField::DateOfService, 'is in the past');
        }

        // Insurance company: by name or a known other name.
        $payerName = $text(ImportField::InsuranceCompany);
        $data['insurance_company_id'] = null;
        if ($payerName === null) {
            if (! $schedule) {
                $row->error(ImportField::InsuranceCompany, 'is missing');
            }
        } elseif (($id = $this->payers[InsuranceCompany::normalize($payerName)] ?? null) !== null) {
            $data['insurance_company_id'] = $id;
        } else {
            $row->error(ImportField::InsuranceCompany, 'isn’t one the app knows; match it to a company in the summary');
            $row->unknownPayer = $payerName;
        }

        // Employee: a staff account by name or email, or blank.
        $employee = $text(ImportField::Employee);
        if ($employee !== null) {
            $row->employeeId = $this->staff[mb_strtolower($employee)] ?? null;
            if ($row->employeeId === null) {
                $row->unknownEmployee = $employee;
            }
        }

        $data['relationship_to_subscriber'] = $this->relationship($row, $text(ImportField::Relationship), $first, $last, $subFirst, $subLast);
        $data['eligibility_status'] = $this->choice($row, ImportField::EligibilityStatus, $text(ImportField::EligibilityStatus), self::ELIGIBILITY);
        [$data['failure_reason'], $failureText] = $this->failureReason($row, $text(ImportField::FailureReason));
        if ($data['failure_reason'] === FailureReason::Other->value && $data['failure_comment'] === null) {
            $data['failure_comment'] = $failureText;
        }
        $data['status'] = $schedule ? VerificationStatus::Pending->value : $this->status($row, $text(ImportField::Status), $data);
        if ($schedule) {
            // An appointment to verify: nothing has happened yet.
            $row->employeeId = null;
            $row->unknownEmployee = null;
            foreach (['verification_date', 'eligibility_status', 'effective_date', 'termination_date', 'individual_deductible',
                'remaining_individual_deductible', 'annual_maximum', 'remaining_annual_maximum', 'failure_reason',
                'failure_comment', 'reference_number', 'rep_name', 'call_reference_number'] as $outcome) {
                $data[$outcome] = null;
            }
        }

        if ($import->form_type->value === 'full') {
            $data['family_deductible'] = $this->money($row, ImportField::FamilyDeductible, $value);
            $data['remaining_family_deductible'] = $this->money($row, ImportField::RemainingFamilyDeductible, $value);
            $data['missing_tooth_clause'] = $this->choice($row, ImportField::MissingToothClause, $text(ImportField::MissingToothClause), self::MISSING_TOOTH);
            foreach ([ImportField::ReplacementLimitations, ImportField::DowngradeProvisions, ImportField::AlternateBenefits, ImportField::AgeLimitations,
                ImportField::Exclusions, ImportField::CoordinationOfBenefits, ImportField::OutOfNetworkBenefits,
                ImportField::ClaimSubmissionAddress, ImportField::PayerContactDetails] as $field) {
                $data[$field->value] = $text($field);
            }
            $data['benefits'] = [];
            foreach (ImportField::cases() as $field) {
                if ($field->benefitCategory() !== null && array_key_exists($field->value, $value)) {
                    $data['benefits'][$field->benefitCategory()->value] = ['coverage_percent' => $this->percent($row, $field, $value[$field->value])];
                }
            }
        }

        $this->checkLengths($row, $data);

        if ($data['effective_date'] !== null && $data['termination_date'] !== null && $data['termination_date'] < $data['effective_date']) {
            $row->error(ImportField::TerminationDate, 'is before the effective date');
        }

        $row->data = $data;
        if ($first !== null && $last !== null && $data['patient_dob'] !== null) {
            $row->patientKey = BlindIndex::hash('import_patient', implode('|', [
                mb_strtolower($first), mb_strtolower($last), $data['patient_dob'], mb_strtolower((string) $data['practice_patient_id']),
            ]));
        }

        return $row;
    }

    private const ELIGIBILITY = [
        'active' => 'active', 'eligible' => 'active', 'yes' => 'active', 'active coverage' => 'active', 'covered' => 'active',
        'inactive' => 'inactive', 'not active' => 'inactive', 'ineligible' => 'inactive', 'not eligible' => 'inactive', 'no' => 'inactive',
        'terminated' => 'terminated', 'termed' => 'terminated', 'term' => 'terminated', 'cancelled' => 'terminated',
        'not yet effective' => 'not_yet_effective', 'future' => 'not_yet_effective', 'future effective' => 'not_yet_effective', 'pending effective' => 'not_yet_effective',
        'unknown' => 'unknown',
    ];

    private const MISSING_TOOTH = [
        'applies' => 'applies', 'yes' => 'applies', 'y' => 'applies',
        'does not apply' => 'does_not_apply', 'no' => 'does_not_apply', 'n' => 'does_not_apply', 'none' => 'does_not_apply',
        'not stated' => 'not_stated', 'not stated by payer' => 'not_stated', 'unknown' => 'not_stated',
    ];

    private const STATUSES = [
        'completed' => 'completed', 'complete' => 'completed', 'done' => 'completed', 'verified' => 'completed', 'success' => 'completed', 'successful' => 'completed',
        'failed' => 'failed', 'fail' => 'failed', 'unable' => 'failed', 'unable to verify' => 'failed', 'not verified' => 'failed',
        'pending' => 'pending', 'in progress' => 'pending', 'open' => 'pending', 'to do' => 'pending', 'follow up' => 'pending',
    ];

    private const FAILURE_REASONS = [
        'insurance company unavailable' => 'payer_unavailable', 'payer unavailable' => 'payer_unavailable', 'insurance unavailable' => 'payer_unavailable',
        'portal down' => 'payer_unavailable', 'phone down' => 'payer_unavailable', 'no answer' => 'payer_unavailable',
        'unable to locate patient' => 'patient_not_found', 'patient not found' => 'patient_not_found', 'not found' => 'patient_not_found',
        'member id mismatch' => 'member_id_mismatch', 'id mismatch' => 'member_id_mismatch', 'wrong member id' => 'member_id_mismatch', 'invalid member id' => 'member_id_mismatch',
        'policy terminated' => 'policy_terminated', 'policy terminated not confirmed' => 'policy_terminated', 'terminated' => 'policy_terminated',
        'eligibility not found' => 'eligibility_not_found', 'no eligibility' => 'eligibility_not_found',
        'other' => 'other',
    ];

    private const RELATIONSHIPS = [
        'self' => 'self', 'subscriber' => 'self', 'patient' => 'self', 'same' => 'self', 'insured' => 'self',
        'spouse' => 'spouse', 'wife' => 'spouse', 'husband' => 'spouse', 'partner' => 'spouse',
        'child' => 'child', 'son' => 'child', 'daughter' => 'child', 'dependent' => 'child', 'dependant' => 'child',
        'other' => 'other', 'other dependent' => 'other',
    ];

    /**
     * @param  array<string, string>  $choices  normalised text => value
     */
    private function choice(ParsedRow $row, ImportField $field, ?string $text, array $choices): ?string
    {
        if ($text === null) {
            return null;
        }

        $value = $choices[ImportField::normalise($text)] ?? null;
        if ($value === null) {
            $row->error($field, 'isn’t a value the app knows');
        }

        return $value;
    }

    /**
     * @return array{0: string|null, 1: string|null} the reason, and the text when it's "Other"
     */
    private function failureReason(ParsedRow $row, ?string $text): array
    {
        if ($text === null) {
            return [null, null];
        }

        $known = self::FAILURE_REASONS[ImportField::normalise($text)] ?? null;

        return $known !== null ? [$known, null] : [FailureReason::Other->value, $text];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function status(ParsedRow $row, ?string $text, array $data): string
    {
        if ($text !== null) {
            $status = self::STATUSES[ImportField::normalise($text)] ?? null;
            if ($status === null) {
                $row->error(ImportField::Status, ImportField::normalise($text) === 'draft' ? 'can’t be Draft for an import' : 'isn’t a value the app knows');

                return VerificationStatus::Pending->value;
            }
        } else {
            $status = $data['failure_reason'] !== null ? 'failed' : ($data['eligibility_status'] !== null ? 'completed' : 'pending');
        }

        if ($status === 'completed' && $data['eligibility_status'] === null) {
            $row->error(ImportField::EligibilityStatus, 'is needed for a completed verification');
        }
        if ($status === 'failed' && $data['failure_reason'] === null) {
            $row->error(ImportField::FailureReason, 'is needed for a failed verification');
        }

        return $status;
    }

    private function relationship(ParsedRow $row, ?string $text, ?string $first, ?string $last, ?string $subFirst, ?string $subLast): ?string
    {
        if ($text !== null) {
            return $this->choice($row, ImportField::Relationship, $text, self::RELATIONSHIPS);
        }

        $noSubscriber = $subFirst === null && $subLast === null;
        $samePerson = $subFirst !== null && $subLast !== null
            && mb_strtolower($subFirst) === mb_strtolower((string) $first) && mb_strtolower($subLast) === mb_strtolower((string) $last);

        if ($noSubscriber || $samePerson) {
            return Relationship::Self->value;
        }

        $row->error(ImportField::Relationship, 'is missing (the subscriber isn’t the patient)');

        return null;
    }

    /**
     * @param  array<string, string|int|float|null>  $value
     */
    private function date(ParsedRow $row, ImportField $field, array $value, bool $birthDate = false, bool $allowFuture = false): ?string
    {
        $cell = $value[$field->value] ?? null;
        if (self::blank($cell)) {
            return null;
        }

        $date = self::readDate($cell);
        if ($date === null) {
            $row->error($field, 'isn’t a date the app can read (use a date such as 12/24/2026)');

            return null;
        }
        // A two-digit year such as 45 reads as 2045; a birth date can't be in the future.
        if ($birthDate && $date->greaterThan($this->today)) {
            $date = $date->subYears(100);
        }
        if (! $allowFuture && $date->greaterThan($this->today)) {
            $row->error($field, 'is in the future');

            return null;
        }

        return $date->format('Y-m-d');
    }

    public static function readDate(string|int|float $cell): ?CarbonImmutable
    {
        // A spreadsheet date stored as a number of days since 1899-12-30.
        if (is_int($cell) || is_float($cell) || preg_match('/^\d{5}(\.\d+)?$/', (string) $cell) === 1) {
            $days = (int) floor((float) $cell);

            return $days > 0 && $days < 2958466 ? CarbonImmutable::create(1899, 12, 30)?->addDays($days) : null;
        }

        $text = trim((string) $cell);
        foreach (['!Y-m-d', '!n/j/Y', '!m/d/Y', '!n/j/y', '!m/d/y', '!n-j-Y', '!m-d-Y', '!Y/m/d', '!M j, Y', '!F j, Y', '!j-M-Y', '!j M Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, $text);
            } catch (InvalidFormatException) {
                continue;
            }
            if ($date instanceof CarbonImmutable && $date->format(ltrim($format, '!')) === $text) {
                return $date;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string|int|float|null>  $value
     */
    private function money(ParsedRow $row, ImportField $field, array $value): ?string
    {
        $cell = $value[$field->value] ?? null;
        if (self::blank($cell)) {
            return null;
        }

        $number = is_int($cell) || is_float($cell) ? (float) $cell : null;
        if ($number === null) {
            $text = str_replace(['$', ',', ' '], '', (string) $cell);
            $number = is_numeric($text) ? (float) $text : null;
        }
        if ($number === null || $number < 0 || $number > 99999999.99) {
            $row->error($field, 'isn’t an amount the app can read');

            return null;
        }

        return number_format($number, 2, '.', '');
    }

    /**
     * "80%", "80", or a spreadsheet percentage stored as 0.8.
     */
    private function percent(ParsedRow $row, ImportField $field, string|int|float|null $cell): ?string
    {
        if (self::blank($cell)) {
            return null;
        }

        if (is_int($cell) || is_float($cell)) {
            $number = (float) $cell <= 1 ? (float) $cell * 100 : (float) $cell;
        } else {
            $text = trim(str_replace(' ', '', (string) $cell));
            $hasSign = str_ends_with($text, '%');
            $text = rtrim($text, '%');
            $number = is_numeric($text) ? (float) $text : null;
            if ($number !== null && ! $hasSign && $number <= 1 && str_contains($text, '.')) {
                $number *= 100;
            }
        }

        if ($number === null || $number < 0 || $number > 100) {
            $row->error($field, 'isn’t a percentage from 0 to 100');

            return null;
        }

        return number_format($number, 2, '.', '');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function checkLengths(ParsedRow $row, array $data): void
    {
        $limits = [
            'patient_first_name' => [ImportField::PatientFirstName, 80], 'patient_last_name' => [ImportField::PatientLastName, 80],
            'subscriber_first_name' => [ImportField::SubscriberFirstName, 80], 'subscriber_last_name' => [ImportField::SubscriberLastName, 80],
            'practice_patient_id' => [ImportField::PracticePatientId, 50], 'plan_name' => [ImportField::PlanName, 150],
            'member_id' => [ImportField::MemberId, 50], 'group_name' => [ImportField::GroupName, 150],
            'group_number' => [ImportField::GroupNumber, 50], 'payer_id' => [ImportField::PayerId, 30],
            'reference_number' => [ImportField::ReferenceNumber, 80], 'rep_name' => [ImportField::RepName, 120],
            'call_reference_number' => [ImportField::CallReferenceNumber, 80], 'remarks' => [ImportField::Remarks, 5000],
            'failure_comment' => [ImportField::FailureComment, 2000],
        ];
        foreach ([ImportField::ReplacementLimitations, ImportField::DowngradeProvisions, ImportField::AlternateBenefits, ImportField::AgeLimitations,
            ImportField::Exclusions, ImportField::CoordinationOfBenefits, ImportField::OutOfNetworkBenefits,
            ImportField::ClaimSubmissionAddress, ImportField::PayerContactDetails] as $field) {
            $limits[$field->value] = [$field, 5000];
        }

        foreach ($limits as $key => [$field, $max]) {
            if (isset($data[$key]) && mb_strlen((string) $data[$key]) > $max) {
                $row->error($field, "is longer than {$max} characters");
            }
        }

        if (isset($data['member_id']) && preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-]*$/', (string) $data['member_id']) !== 1) {
            $row->error(ImportField::MemberId, 'can only have letters, numbers, spaces and dashes');
        }
    }

    /**
     * "Last, First" or "First Middle Last" (the last word is the last name).
     *
     * @return array{0: string|null, 1: string|null}
     */
    private static function splitName(?string $name): array
    {
        if ($name === null) {
            return [null, null];
        }
        if (str_contains($name, ',')) {
            [$last, $first] = array_map('trim', explode(',', $name, 2));

            return [$first !== '' ? $first : null, $last !== '' ? $last : null];
        }

        $words = preg_split('/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) < 2) {
            return [null, $words[0] ?? null];
        }
        $last = array_pop($words);

        return [implode(' ', $words), $last];
    }

    private static function text(string|int|float|null $cell): ?string
    {
        if ($cell === null) {
            return null;
        }
        $text = trim(is_float($cell) && floor($cell) === $cell ? (string) (int) $cell : (string) $cell);

        return $text === '' ? null : $text;
    }

    /**
     * Empty, or a "not given" placeholder (N/A, -, none), for dates and amounts.
     */
    private static function blank(string|int|float|null $cell): bool
    {
        if ($cell === null) {
            return true;
        }
        if (is_int($cell) || is_float($cell)) {
            return false;
        }

        return in_array(mb_strtolower(trim($cell)), ['', 'n/a', 'na', '-', '--', 'none', 'null', 'not stated'], true);
    }
}
