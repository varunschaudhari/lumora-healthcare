<?php

namespace App\Services\Pdf;

use App\Enums\BenefitCategory;
use App\Enums\EligibilityStatus;
use App\Enums\FailureReason;
use App\Enums\FrequencyProcedure;
use App\Enums\MissingToothClause;
use App\Enums\Relationship;
use App\Enums\VerificationStatus;
use App\Models\VerificationRecord;
use App\Services\Verifications\VerificationData;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Everything a verification PDF prints, already formatted, in the order it
 * is printed. The PDF is rendered from this array alone, and each PDF
 * version stores it, so a past PDF can always be explained. Comparing it
 * with the latest version's copy tells whether a new version is needed.
 *
 * Values are strings, or null where the payer didn't state anything: the
 * PDF prints "Not stated" for those, never 0 or "None". Labels match the
 * record page.
 */
final class VerificationPdfData
{
    /** Bump when the shape below changes. */
    public const LAYOUT = 1;

    /**
     * @return array<string, mixed>
     */
    public static function for(VerificationRecord $record): array
    {
        $record->loadMissing(['client', 'insuranceCompany', 'verifier']);
        $v = VerificationData::form($record);
        $full = $record->isFull();

        $sections = [
            self::fields('Patient', [
                ['Patient name', self::join(' ', [$v['patient_first_name'], $v['patient_last_name']])],
                ['Patient ID', $v['practice_patient_id']],
                ['Date of birth', self::date($v['patient_dob'])],
                ['Date of service', self::date($v['date_of_service'])],
                ['Subscriber', $v['relationship_to_subscriber'] === Relationship::Self->value
                    ? self::join(' ', [$v['patient_first_name'], $v['patient_last_name']]).' (the patient)'
                    : self::join(' ', [$v['subscriber_first_name'], $v['subscriber_last_name']])],
                ['Relationship to subscriber', Relationship::tryFrom((string) $v['relationship_to_subscriber'])?->label()],
                ...($v['relationship_to_subscriber'] !== Relationship::Self->value
                    ? [['Subscriber date of birth', self::date($v['subscriber_dob'])]]
                    : []),
            ]),
            self::fields('Insurance', [
                ['Insurance company', $record->insuranceCompany?->name],
                ['Plan name', $v['plan_name']],
                ['Member ID', $v['member_id']],
                ['Group name', $v['group_name']],
                ['Group number', $v['group_number']],
                ['Payer ID', $v['payer_id']],
            ]),
            self::fields($full ? 'Eligibility and deductibles' : 'Eligibility', [
                ['Verification date', self::date($v['verification_date'])],
                ['Eligibility status', EligibilityStatus::tryFrom((string) $v['eligibility_status'])?->label()],
                ['Effective date', self::date($v['effective_date'])],
                ['Termination date', self::date($v['termination_date'])],
                ['Individual deductible', self::money($v['individual_deductible'])],
                [$full ? 'Remaining individual deductible' : 'Remaining deductible', self::money($v['remaining_individual_deductible'])],
                ...($full ? [
                    ['Family deductible', self::money($v['family_deductible'])],
                    ['Remaining family deductible', self::money($v['remaining_family_deductible'])],
                ] : []),
                ['Annual maximum', self::money($v['annual_maximum'])],
                ['Remaining annual maximum', self::money($v['remaining_annual_maximum'])],
            ]),
        ];

        if ($full) {
            $sections[] = self::coverage($v);
            $sections[] = self::fields('Additional benefits', [
                ['Missing tooth clause', self::join("\n", [
                    MissingToothClause::tryFrom((string) $v['missing_tooth_clause'])?->label(),
                    $v['missing_tooth_notes'],
                ]), true],
                ['Replacement limitations', $v['replacement_limitations'], true],
                ['Downgrade provisions', $v['downgrade_provisions'], true],
                ['Alternate benefits', $v['alternate_benefits'], true],
                ['Age limitations', $v['age_limitations'], true],
                ['Exclusions', $v['exclusions'], true],
                ['Coordination of benefits', $v['coordination_of_benefits'], true],
                ['Out-of-network benefits', $v['out_of_network_benefits'], true],
                ['Claim submission address', $v['claim_submission_address'], true],
                ['Payer contact details', $v['payer_contact_details'], true],
            ]);
            $sections[] = self::fields('Frequency limitations', array_map(
                fn (array $row): array => [
                    $row['procedure_key'] === FrequencyProcedure::Other->value
                        ? ($row['procedure_label'] ?? 'Other')
                        : (FrequencyProcedure::tryFrom((string) $row['procedure_key'])?->label() ?? (string) $row['procedure_key']),
                    self::join("\n", [
                        $row['limit_text'],
                        $row['last_service_date'] !== null ? 'Last service '.self::date($row['last_service_date']) : null,
                        $row['notes'],
                    ]),
                    true,
                ],
                $v['frequency_limits'],
            ));

            if ($v['custom_fields'] !== []) {
                $sections[] = self::fields('Additional fields', array_map(
                    fn (array $row): array => [(string) $row['label'], $row['value'], true],
                    $v['custom_fields'],
                ));
            }
        }

        $sections[] = self::fields('Verification notes', [
            ['Verification reference number', $v['reference_number']],
            ['Insurance representative', $v['rep_name']],
            ['Call reference number', $v['call_reference_number']],
            ['Employee', $record->verifier?->name],
            ['Additional remarks', $v['remarks'], true],
        ]);

        $failed = $record->status === VerificationStatus::Failed;
        $sections[] = self::fields('Outcome', [
            ['Status', $record->status->label()],
            ['Completed', $record->completed_at !== null ? self::dateTime($record->completed_at) : 'Not completed'],
            ...($failed ? [
                ['Failure reason', FailureReason::tryFrom((string) $v['failure_reason'])?->label()],
                ['Comments', $v['failure_comment'], true],
            ] : []),
        ]);

        return [
            'layout' => self::LAYOUT,
            'record_number' => $record->record_number,
            'practice' => $record->client->name,
            'form' => $full ? 'Full form' : 'Short form',
            'status' => $record->status->label(),
            'eligibility' => $record->eligibility_status?->label(),
            'sections' => $sections,
        ];
    }

    /**
     * A time as printed on PDFs, in the reporting timezone, e.g. "Dec 24, 2026 3:00 PM CST".
     */
    public static function dateTime(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone((string) config('lumora.report_timezone'))->format('M j, Y g:i A T');
    }

    /**
     * A section of labelled values. Short values print two to a row; "wide"
     * ones (long free text) print full width after them, where they can run
     * onto the next page.
     *
     * @param  array<array{0: mixed, 1: mixed, 2?: bool}>  $items
     * @return array{type: 'fields', title: string, fields: list<array{label: string, value: string|null, wide: bool}>}
     */
    private static function fields(string $title, array $items): array
    {
        $fields = [];
        foreach ($items as $item) {
            $fields[] = ['label' => (string) $item[0], 'value' => self::text($item[1]), 'wide' => $item[2] ?? false];
        }

        return ['type' => 'fields', 'title' => $title, 'fields' => $fields];
    }

    /**
     * The coverage table: one row per benefit category.
     *
     * @param  array<string, mixed>  $v
     * @return array{type: 'coverage', title: string, rows: list<array<string, string|null>>}
     */
    private static function coverage(array $v): array
    {
        $rows = [];

        foreach (BenefitCategory::cases() as $category) {
            /** @var array<string, mixed> $b */
            $b = $v['benefits'][$category->value] ?? [];
            $rows[] = [
                'category' => $category->label(),
                'coverage' => self::join(' · ', [self::percent($b['coverage_percent'] ?? null), $b['coverage_text'] ?? null]),
                'waiting_period' => self::text($b['waiting_period'] ?? null),
                'frequency' => self::text($b['frequency_limits'] ?? null),
                'remaining' => self::text($b['remaining_benefits'] ?? null),
                'restrictions' => self::join("\n", [$b['restrictions'] ?? null, $b['notes'] ?? null]),
            ];
        }

        return ['type' => 'coverage', 'title' => 'Coverage details', 'rows' => $rows];
    }

    private static function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  list<mixed>  $parts
     */
    private static function join(string $glue, array $parts): ?string
    {
        $parts = array_values(array_filter(array_map(self::text(...), $parts), fn (?string $part): bool => $part !== null));

        return $parts === [] ? null : implode($glue, $parts);
    }

    private static function date(mixed $value): ?string
    {
        $value = self::text($value);

        return $value === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $value)?->format('M j, Y');
    }

    private static function money(mixed $value): ?string
    {
        $value = self::text($value);

        return $value === null ? null : '$'.number_format((float) $value, 2);
    }

    private static function percent(mixed $value): ?string
    {
        $value = self::text($value);

        return $value === null ? null : rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.').'%';
    }
}
