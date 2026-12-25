<?php

namespace App\Services\Verifications;

use App\Enums\BenefitCategory;
use App\Enums\FrequencyProcedure;
use App\Models\VerificationBenefit;
use App\Models\VerificationFullDetail;
use App\Models\VerificationRecord;
use Illuminate\Support\Arr;

/**
 * A verification as one flat set of form fields. The same shape is sent to
 * the form, read back from it, shown on the record page and compared before
 * and after a save for the audit log, so a field can't be saved one way and
 * shown another.
 */
final class VerificationData
{
    /**
     * Fields stored on verification_records that the form edits directly.
     */
    public const RECORD_FIELDS = [
        'date_of_service', 'relationship_to_subscriber', 'insurance_company_id', 'plan_name', 'member_id',
        'group_name', 'group_number', 'payer_id', 'verification_date', 'eligibility_status', 'effective_date',
        'termination_date', 'individual_deductible', 'remaining_individual_deductible', 'annual_maximum',
        'remaining_annual_maximum', 'failure_reason', 'failure_comment', 'retry_on', 'reference_number', 'rep_name',
        'call_reference_number', 'remarks',
    ];

    public const AMOUNT_FIELDS = [
        'individual_deductible', 'remaining_individual_deductible', 'annual_maximum', 'remaining_annual_maximum',
    ];

    public const DATE_FIELDS = ['date_of_service', 'verification_date', 'effective_date', 'termination_date', 'retry_on'];

    /**
     * An empty form, for a new verification.
     *
     * @return array<string, mixed>
     */
    public static function blank(): array
    {
        $data = [
            'client_id' => null,
            'form_type' => 'short',
            'status' => 'draft',
            'lock_version' => null,
            'previous_verification_id' => null,
            'patient_id' => null,
            'patient_first_name' => null,
            'patient_last_name' => null,
            'practice_patient_id' => null,
            'patient_dob' => null,
            'subscriber_first_name' => null,
            'subscriber_last_name' => null,
            'subscriber_dob' => null,
        ];

        foreach (self::RECORD_FIELDS as $field) {
            $data[$field] = null;
        }

        foreach ([...VerificationFullDetail::AMOUNT_FIELDS, 'missing_tooth_clause', ...VerificationFullDetail::TEXT_FIELDS] as $field) {
            $data[$field] = null;
        }

        $data['benefits'] = [];
        foreach (BenefitCategory::cases() as $category) {
            $data['benefits'][$category->value] = array_fill_keys(VerificationBenefit::FIELDS, null);
        }

        $data['frequency_limits'] = array_map(
            fn (FrequencyProcedure $procedure): array => self::frequencyRow($procedure->value),
            self::standardProcedures(),
        );
        $data['custom_fields'] = [];

        return $data;
    }

    /**
     * The saved verification, field by field.
     *
     * @return array<string, mixed>
     */
    public static function form(VerificationRecord $record): array
    {
        $record->loadMissing(['patient', 'subscriber', 'fullDetails', 'benefits', 'frequencyLimits', 'customFields']);
        $data = self::blank();

        $data['client_id'] = $record->client_id;
        $data['form_type'] = $record->form_type->value;
        $data['status'] = $record->status->value;
        $data['lock_version'] = $record->lock_version;
        $data['previous_verification_id'] = $record->previous_verification_id;

        $data['patient_id'] = $record->patient_id;
        $data['patient_first_name'] = $record->patient->first_name;
        $data['patient_last_name'] = $record->patient->last_name;
        $data['practice_patient_id'] = $record->patient->practice_patient_id;
        $data['patient_dob'] = $record->patient->dob;

        $data['subscriber_first_name'] = $record->subscriber?->first_name;
        $data['subscriber_last_name'] = $record->subscriber?->last_name;
        $data['subscriber_dob'] = $record->subscriber?->dob;

        foreach (self::RECORD_FIELDS as $field) {
            $data[$field] = self::plain($record->getAttribute($field));
        }

        if ($record->isFull()) {
            $details = $record->fullDetails;
            foreach ([...VerificationFullDetail::AMOUNT_FIELDS, 'missing_tooth_clause', ...VerificationFullDetail::TEXT_FIELDS] as $field) {
                $data[$field] = self::plain($details?->getAttribute($field));
            }

            foreach ($record->benefits as $benefit) {
                foreach (VerificationBenefit::FIELDS as $field) {
                    $data['benefits'][$benefit->category->value][$field] = self::plain($benefit->getAttribute($field));
                }
            }

            if ($record->frequencyLimits->isNotEmpty()) {
                $data['frequency_limits'] = $record->frequencyLimits->map(fn ($row): array => [
                    'procedure_key' => $row->procedure_key->value,
                    'procedure_label' => $row->procedure_label,
                    'limit_text' => $row->limit_text,
                    'last_service_date' => self::plain($row->last_service_date),
                    'notes' => $row->notes,
                ])->all();
            }

            $data['custom_fields'] = $record->customFields->map(fn ($row): array => [
                'label' => $row->label,
                'value' => $row->value,
            ])->all();
        }

        return $data;
    }

    /**
     * The form fields in dot notation, for comparing before and after a save.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(VerificationRecord $record): array
    {
        $data = self::form($record);
        unset($data['lock_version']);

        if (! $record->isFull()) {
            $data = Arr::except($data, [
                ...VerificationFullDetail::AMOUNT_FIELDS, 'missing_tooth_clause', ...VerificationFullDetail::TEXT_FIELDS,
                'benefits', 'frequency_limits', 'custom_fields',
            ]);
        }

        return array_filter(Arr::dot($data), fn (mixed $value): bool => ! is_array($value));
    }

    /**
     * Fields that differ between two snapshots, as { field: { old, new } }.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;

            if ((string) $old !== (string) $new || ($old === null) !== ($new === null)) {
                $changes[$key] = ['old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }

    /**
     * @return list<FrequencyProcedure>
     */
    public static function standardProcedures(): array
    {
        $standard = [];
        foreach (FrequencyProcedure::cases() as $procedure) {
            if ($procedure !== FrequencyProcedure::Other) {
                $standard[] = $procedure;
            }
        }

        return $standard;
    }

    /**
     * @return array{procedure_key: string, procedure_label: null, limit_text: null, last_service_date: null, notes: null}
     */
    private static function frequencyRow(string $key): array
    {
        return ['procedure_key' => $key, 'procedure_label' => null, 'limit_text' => null, 'last_service_date' => null, 'notes' => null];
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            default => $value,
        };
    }
}
