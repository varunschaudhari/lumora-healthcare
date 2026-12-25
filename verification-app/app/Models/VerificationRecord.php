<?php

namespace App\Models;

use App\Enums\EligibilityStatus;
use App\Enums\FailureReason;
use App\Enums\FormType;
use App\Enums\Relationship;
use App\Enums\VerificationStatus;
use App\Models\Concerns\BelongsToClient;
use App\Services\Crypto\BlindIndex;
use Carbon\CarbonImmutable;
use Database\Factories\VerificationRecordFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Crypt;

/**
 * One insurance verification. A new verification for the same patient is a
 * new row; this row is only changed by editing it, with the old values kept
 * in the audit log. Saved through App\Actions\Verifications\SaveVerification.
 *
 * @property string $id
 * @property string $record_number
 * @property string $client_id
 * @property FormType $form_type
 * @property string|null $previous_verification_id
 * @property int $attempt 1 for a first try; a retry of a failed verification is that one's attempt + 1.
 * @property string $patient_id
 * @property string|null $subscriber_id
 * @property Relationship|null $relationship_to_subscriber
 * @property CarbonImmutable|null $date_of_service
 * @property CarbonImmutable|null $due_on Open work only: when it's due (App\Services\Worklist\DueDates).
 * @property string|null $insurance_company_id
 * @property string|null $plan_name
 * @property string|null $member_id Stored encrypted.
 * @property string|null $member_id_enc
 * @property string|null $member_id_bidx
 * @property string|null $group_name
 * @property string|null $group_number
 * @property string|null $payer_id
 * @property CarbonImmutable|null $verification_date
 * @property EligibilityStatus|null $eligibility_status
 * @property CarbonImmutable|null $effective_date
 * @property CarbonImmutable|null $termination_date
 * @property string|null $individual_deductible
 * @property string|null $remaining_individual_deductible
 * @property string|null $annual_maximum
 * @property string|null $remaining_annual_maximum
 * @property VerificationStatus $status
 * @property FailureReason|null $failure_reason
 * @property string|null $failure_comment
 * @property CarbonImmutable|null $retry_on Failed only: the day it comes back to the worklist.
 * @property CarbonImmutable|null $completed_at
 * @property string|null $reference_number
 * @property string|null $rep_name
 * @property string|null $call_reference_number
 * @property string|null $remarks
 * @property string|null $verified_by
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property string|null $assigned_to
 * @property CarbonImmutable|null $assigned_at
 * @property int $lock_version
 * @property string $source
 * @property string|null $import_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Client $client
 * @property-read Patient $patient
 * @property-read Subscriber|null $subscriber
 * @property-read InsuranceCompany|null $insuranceCompany
 * @property-read User|null $verifier
 * @property-read User|null $creator
 * @property-read User|null $updater
 * @property-read User|null $assignee
 * @property-read VerificationRecord|null $previousVerification
 * @property-read VerificationFullDetail|null $fullDetails
 */
class VerificationRecord extends Model
{
    /** @use HasFactory<VerificationRecordFactory> */
    use BelongsToClient, HasFactory, HasUlids;

    /**
     * Columns set by SaveVerification only; nothing is mass assigned from a request.
     *
     * @var list<string>
     */
    protected $guarded = ['id', 'record_number', 'member_id_enc', 'member_id_bidx', 'lock_version', 'attempt', 'due_on', 'assigned_to', 'assigned_at'];

    /**
     * @var list<string>
     */
    protected $hidden = ['member_id_enc', 'member_id_bidx'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'form_type' => FormType::class,
            'relationship_to_subscriber' => Relationship::class,
            'eligibility_status' => EligibilityStatus::class,
            'status' => VerificationStatus::class,
            'failure_reason' => FailureReason::class,
            'date_of_service' => 'date',
            'due_on' => 'date',
            'retry_on' => 'date',
            'verification_date' => 'date',
            'effective_date' => 'date',
            'termination_date' => 'date',
            'individual_deductible' => 'decimal:2',
            'remaining_individual_deductible' => 'decimal:2',
            'annual_maximum' => 'decimal:2',
            'remaining_annual_maximum' => 'decimal:2',
            'completed_at' => 'datetime',
            'assigned_at' => 'datetime',
            'attempt' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    /**
     * The member ID as entered, stored encrypted, with a keyed hash of the
     * normalised value (upper case, no spaces or dashes) for exact search.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function memberId(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes): ?string => isset($attributes['member_id_enc'])
                ? Crypt::decryptString($attributes['member_id_enc'])
                : null,
            set: function (?string $value): array {
                $value = $value !== null && trim($value) !== '' ? trim($value) : null;

                return [
                    'member_id_enc' => $value !== null ? Crypt::encryptString($value) : null,
                    'member_id_bidx' => BlindIndex::hash('member_id', $value),
                ];
            },
        );
    }

    public function isCompleted(): bool
    {
        return $this->status === VerificationStatus::Completed;
    }

    /**
     * Work still to do: a draft, a pending verification, or a failed one that
     * may be retried. Only these can be assigned.
     */
    public function isOpenWork(): bool
    {
        return $this->status !== VerificationStatus::Completed;
    }

    /**
     * PDFs are made only for finished outcomes: Completed or Failed.
     */
    public function canHavePdf(): bool
    {
        return in_array($this->status, [VerificationStatus::Completed, VerificationStatus::Failed], true);
    }

    public function isFull(): bool
    {
        return $this->form_type === FormType::Full;
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return BelongsTo<InsuranceCompany, $this>
     */
    public function insuranceCompany(): BelongsTo
    {
        return $this->belongsTo(InsuranceCompany::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Who is working on it (null: unassigned).
     *
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<VerificationRecord, $this>
     */
    public function previousVerification(): BelongsTo
    {
        return $this->belongsTo(VerificationRecord::class, 'previous_verification_id');
    }

    /**
     * @return HasOne<VerificationFullDetail, $this>
     */
    public function fullDetails(): HasOne
    {
        return $this->hasOne(VerificationFullDetail::class, 'verification_id');
    }

    /**
     * @return HasMany<VerificationBenefit, $this>
     */
    public function benefits(): HasMany
    {
        return $this->hasMany(VerificationBenefit::class, 'verification_id');
    }

    /**
     * @return HasMany<VerificationFrequencyLimit, $this>
     */
    public function frequencyLimits(): HasMany
    {
        return $this->hasMany(VerificationFrequencyLimit::class, 'verification_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<VerificationCustomField, $this>
     */
    public function customFields(): HasMany
    {
        return $this->hasMany(VerificationCustomField::class, 'verification_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<VerificationStatusHistory, $this>
     */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(VerificationStatusHistory::class, 'verification_id')->orderBy('changed_at')->orderBy('id');
    }

    /**
     * @return HasMany<VerificationDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(VerificationDocument::class, 'verification_id')->orderBy('created_at');
    }

    /**
     * @return HasMany<PdfVersion, $this>
     */
    public function pdfVersions(): HasMany
    {
        return $this->hasMany(PdfVersion::class, 'verification_id')->orderByDesc('version_no');
    }
}
