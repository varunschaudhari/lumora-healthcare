<?php

namespace App\Http\Requests\Verifications;

use App\Enums\BenefitCategory;
use App\Enums\EligibilityStatus;
use App\Enums\FailureReason;
use App\Enums\FormType;
use App\Enums\FrequencyProcedure;
use App\Enums\MissingToothClause;
use App\Enums\Relationship;
use App\Enums\VerificationStatus;
use App\Models\User;
use App\Models\VerificationFullDetail;
use App\Models\VerificationRecord;
use App\Services\Access\ClientAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\RequiredIf;

/**
 * The short and full forms, for a new verification and for an edit.
 *
 * What's required depends on the status being saved:
 * - Draft: the practice, the form and the patient's name.
 * - Pending, Completed or Failed: also the patient's date of birth, the
 *   relationship and subscriber, the insurance company, member ID and
 *   verification date.
 * - Completed: also the eligibility status.
 * - Failed: also a failure reason, and a comment when the reason is Other.
 *
 * Amounts are optional: blank means "not stated by the payer", never zero.
 */
class SaveVerificationRequest extends FormRequest
{
    private const MONEY = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'];

    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    private function record(): ?VerificationRecord
    {
        $record = $this->route('verification');

        return $record instanceof VerificationRecord ? $record : null;
    }

    protected function prepareForValidation(): void
    {
        $record = $this->record();

        // An edit keeps its practice and form type: they can't be changed.
        if ($record !== null) {
            $this->merge(['client_id' => $record->client_id, 'form_type' => $record->form_type->value]);
        }

        // Drop empty rows the form adds for convenience.
        $limits = $this->input('frequency_limits');
        if (is_array($limits)) {
            $this->merge(['frequency_limits' => array_values(array_filter($limits, fn (mixed $row): bool => is_array($row) && ! (
                ($row['procedure_key'] ?? null) === FrequencyProcedure::Other->value
                && self::blank($row, ['procedure_label', 'limit_text', 'last_service_date', 'notes'])
            )))]);
        }

        $fields = $this->input('custom_fields');
        if (is_array($fields)) {
            $this->merge(['custom_fields' => array_values(array_filter(
                $fields,
                fn (mixed $row): bool => is_array($row) && ! self::blank($row, ['label', 'value']),
            ))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        $record = $this->record();
        $today = now((string) config('lumora.report_timezone'))->toDateString();
        $notDraft = 'required_unless:status,draft';

        $statusRule = Rule::enum(VerificationStatus::class);
        if ($record !== null && $record->status !== VerificationStatus::Draft) {
            // Once saved as Pending, Completed or Failed, a record doesn't go back to Draft.
            $statusRule = $statusRule->except([VerificationStatus::Draft]);
        }

        $rules = [
            'client_id' => ['required', 'string', Rule::in($this->allowedClientIds($user, $record))],
            'form_type' => ['required', Rule::enum(FormType::class)],
            'status' => ['required', $statusRule],
            'lock_version' => $record !== null ? ['required', 'integer'] : ['prohibited'],
            'edit_reason' => $record?->isCompleted()
                ? ['required', 'string', 'min:5', 'max:500']
                : ['nullable', 'string', 'max:500'],
            'previous_verification_id' => $record !== null ? ['prohibited'] : ['nullable', 'string', 'size:26'],

            // Patient
            'patient_id' => ['nullable', 'string', 'size:26'],
            'create_new_patient' => ['boolean'],
            'patient_first_name' => ['required', 'string', 'max:80'],
            'patient_last_name' => ['required', 'string', 'max:80'],
            'practice_patient_id' => ['nullable', 'string', 'max:50'],
            'patient_dob' => [$notDraft, 'nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.$today],
            'date_of_service' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'relationship_to_subscriber' => [$notDraft, 'nullable', Rule::enum(Relationship::class)],
            'subscriber_first_name' => [$this->subscriberRequired(), 'nullable', 'string', 'max:80'],
            'subscriber_last_name' => [$this->subscriberRequired(), 'nullable', 'string', 'max:80'],
            'subscriber_dob' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.$today],

            // Insurance
            'insurance_company_id' => [$notDraft, 'nullable', 'string', Rule::exists('insurance_companies', 'id')->where(
                fn (Builder $query) => $query->where('is_active', true)->when(
                    $record?->insurance_company_id !== null,
                    fn (Builder $query) => $query->orWhere('id', $record?->insurance_company_id),
                ),
            )],
            'plan_name' => ['nullable', 'string', 'max:150'],
            'member_id' => [$notDraft, 'nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-]*$/'],
            'group_name' => ['nullable', 'string', 'max:150'],
            'group_number' => ['nullable', 'string', 'max:50'],
            'payer_id' => ['nullable', 'string', 'max:30'],

            // Eligibility
            'verification_date' => [$notDraft, 'nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$today],
            'eligibility_status' => ['nullable', 'required_if:status,completed', Rule::enum(EligibilityStatus::class)],
            'effective_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1950-01-01'],
            'termination_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_date'],
            'individual_deductible' => self::MONEY,
            'remaining_individual_deductible' => self::MONEY,
            'annual_maximum' => self::MONEY,
            'remaining_annual_maximum' => self::MONEY,

            // Outcome
            'failure_reason' => ['exclude_unless:status,failed', 'required', Rule::enum(FailureReason::class)],
            'failure_comment' => ['exclude_unless:status,failed', 'nullable', 'required_if:failure_reason,other', 'string', 'max:2000'],
            // When a failed verification comes back to the worklist; empty waits for the practice.
            'retry_on' => ['exclude_unless:status,failed', 'nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],

            // Call notes
            'reference_number' => ['nullable', 'string', 'max:80'],
            'rep_name' => ['nullable', 'string', 'max:120'],
            'call_reference_number' => ['nullable', 'string', 'max:80'],
            'remarks' => ['nullable', 'string', 'max:5000'],

            // Full form
            'family_deductible' => ['exclude_unless:form_type,full', ...self::MONEY],
            'remaining_family_deductible' => ['exclude_unless:form_type,full', ...self::MONEY],
            'missing_tooth_clause' => ['exclude_unless:form_type,full', 'nullable', Rule::enum(MissingToothClause::class)],
            'benefits' => ['exclude_unless:form_type,full', 'nullable', 'array:'.implode(',', array_column(BenefitCategory::cases(), 'value'))],
            'frequency_limits' => ['exclude_unless:form_type,full', 'nullable', 'array', 'max:30'],
            'frequency_limits.*' => ['array:procedure_key,procedure_label,limit_text,last_service_date,notes'],
            'frequency_limits.*.procedure_key' => ['required', Rule::enum(FrequencyProcedure::class)],
            'frequency_limits.*.procedure_label' => ['nullable', 'required_if:frequency_limits.*.procedure_key,other', 'string', 'max:100'],
            'frequency_limits.*.limit_text' => ['nullable', 'string', 'max:190'],
            'frequency_limits.*.last_service_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1950-01-01', 'before_or_equal:'.$today],
            'frequency_limits.*.notes' => ['nullable', 'string', 'max:1000'],
            'custom_fields' => ['exclude_unless:form_type,full', 'nullable', 'array', 'max:30'],
            'custom_fields.*' => ['array:label,value'],
            'custom_fields.*.label' => ['required', 'string', 'max:100'],
            'custom_fields.*.value' => ['nullable', 'string', 'max:2000'],
        ];

        foreach (VerificationFullDetail::TEXT_FIELDS as $field) {
            $rules[$field] = ['exclude_unless:form_type,full', 'nullable', 'string', 'max:5000'];
        }

        foreach (BenefitCategory::cases() as $category) {
            $prefix = 'benefits.'.$category->value.'.';
            $rules['benefits.'.$category->value] = ['nullable', 'array:coverage_percent,coverage_text,waiting_period,frequency_limits,remaining_benefits,restrictions,notes'];
            $rules[$prefix.'coverage_percent'] = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'];
            $rules[$prefix.'coverage_text'] = ['nullable', 'string', 'max:100'];
            $rules[$prefix.'waiting_period'] = ['nullable', 'string', 'max:100'];
            $rules[$prefix.'frequency_limits'] = ['nullable', 'string', 'max:255'];
            $rules[$prefix.'remaining_benefits'] = ['nullable', 'string', 'max:100'];
            $rules[$prefix.'restrictions'] = ['nullable', 'string', 'max:1000'];
            $rules[$prefix.'notes'] = ['nullable', 'string', 'max:1000'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required_unless' => 'Enter the :attribute, or save as a draft.',
            'client_id.in' => 'Choose one of your practices.',
            'status.enum' => 'Choose a status. A saved verification can’t go back to Draft.',
            'eligibility_status.required_if' => 'Choose the eligibility status to mark this verification Completed.',
            'failure_reason.required' => 'Choose a failure reason to mark this verification Failed.',
            'failure_comment.required_if' => 'Describe what happened when the failure reason is Other.',
            'termination_date.after_or_equal' => 'The termination date can’t be before the effective date.',
            'edit_reason.required' => 'Give a reason for changing a completed verification.',
            'edit_reason.min' => 'Give a reason of at least 5 characters.',
            'member_id.regex' => 'The member ID can only contain letters, numbers, spaces and dashes.',
            'insurance_company_id.exists' => 'Choose an active insurance company from the list.',
            'patient_dob.before_or_equal' => 'The date of birth can’t be in the future.',
            'verification_date.before_or_equal' => 'The verification date can’t be in the future.',
            'frequency_limits.*.procedure_label.required_if' => 'Name the procedure.',
            'custom_fields.*.label.required' => 'Give this field a label.',
            'lock_version.prohibited' => 'This form can’t be saved. Reload the page.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [
            'client_id' => 'practice',
            'form_type' => 'form type',
            'patient_first_name' => 'patient’s first name',
            'patient_last_name' => 'patient’s last name',
            'practice_patient_id' => 'patient ID',
            'patient_dob' => 'patient’s date of birth',
            'relationship_to_subscriber' => 'relationship to subscriber',
            'subscriber_first_name' => 'subscriber’s first name',
            'subscriber_last_name' => 'subscriber’s last name',
            'subscriber_dob' => 'subscriber’s date of birth',
            'insurance_company_id' => 'insurance company',
            'member_id' => 'member ID',
            'payer_id' => 'payer ID',
            'verification_date' => 'verification date',
            'retry_on' => 'retry date',
            'individual_deductible' => 'individual deductible',
            'remaining_individual_deductible' => 'remaining deductible',
            'annual_maximum' => 'annual maximum',
            'remaining_annual_maximum' => 'remaining annual maximum',
            'family_deductible' => 'family deductible',
            'remaining_family_deductible' => 'remaining family deductible',
            'frequency_limits.*.last_service_date' => 'last service date',
        ];

        foreach (BenefitCategory::cases() as $category) {
            $attributes['benefits.'.$category->value.'.coverage_percent'] = strtolower($category->label()).' coverage %';
        }

        return $attributes;
    }

    /**
     * The subscriber's name is needed unless this is a draft or the patient is the subscriber.
     */
    private function subscriberRequired(): RequiredIf
    {
        return Rule::requiredIf(fn (): bool => $this->input('status') !== VerificationStatus::Draft->value
            && $this->input('relationship_to_subscriber') !== Relationship::Self->value);
    }

    /**
     * Practices the user may save to: on a new verification, their active
     * practices; on an edit, the record's own practice.
     *
     * @return list<string>
     */
    private function allowedClientIds(User $user, ?VerificationRecord $record): array
    {
        if ($record !== null) {
            return [$record->client_id];
        }

        /** @var list<string> $ids */
        $ids = app(ClientAccess::class)->clients($user)->where('is_active', true)->pluck('id')->all();

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $keys
     */
    private static function blank(array $row, array $keys): bool
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Every field the form may send, after validation, with an edit's practice and form type.
     *
     * @return array<string, mixed>
     */
    public function verificationData(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        return $data;
    }
}
