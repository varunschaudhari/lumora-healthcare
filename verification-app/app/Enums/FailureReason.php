<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Why a verification couldn't be completed. If the payer confirms the policy ended, that's a Completed verification with eligibility Terminated, not a failure.
 */
enum FailureReason: string
{
    use HasOptions;

    case PayerUnavailable = 'payer_unavailable';
    case PatientNotFound = 'patient_not_found';
    case MemberIdMismatch = 'member_id_mismatch';
    case PolicyTerminated = 'policy_terminated';
    case EligibilityNotFound = 'eligibility_not_found';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PayerUnavailable => 'Insurance company unavailable',
            self::PatientNotFound => 'Unable to locate patient',
            self::MemberIdMismatch => 'Member ID mismatch',
            self::PolicyTerminated => 'Policy terminated (not confirmed)',
            self::EligibilityNotFound => 'Eligibility not found',
            self::Other => 'Other',
        };
    }
}
