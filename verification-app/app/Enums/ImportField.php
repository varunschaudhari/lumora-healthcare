<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The app fields a spreadsheet column can be imported into, with the header
 * names each one is recognised by. Headers are compared after normalise():
 * lower case, "#" read as "number", punctuation removed.
 */
enum ImportField: string
{
    use HasOptions;

    case PatientName = 'patient_name';
    case PatientFirstName = 'patient_first_name';
    case PatientLastName = 'patient_last_name';
    case PracticePatientId = 'practice_patient_id';
    case PatientDob = 'patient_dob';
    case DateOfService = 'date_of_service';
    case Relationship = 'relationship_to_subscriber';
    case SubscriberName = 'subscriber_name';
    case SubscriberFirstName = 'subscriber_first_name';
    case SubscriberLastName = 'subscriber_last_name';
    case SubscriberDob = 'subscriber_dob';
    case InsuranceCompany = 'insurance_company';
    case PlanName = 'plan_name';
    case MemberId = 'member_id';
    case GroupName = 'group_name';
    case GroupNumber = 'group_number';
    case PayerId = 'payer_id';
    case VerificationDate = 'verification_date';
    case EligibilityStatus = 'eligibility_status';
    case EffectiveDate = 'effective_date';
    case TerminationDate = 'termination_date';
    case IndividualDeductible = 'individual_deductible';
    case RemainingIndividualDeductible = 'remaining_individual_deductible';
    case AnnualMaximum = 'annual_maximum';
    case RemainingAnnualMaximum = 'remaining_annual_maximum';
    case Status = 'status';
    case FailureReason = 'failure_reason';
    case FailureComment = 'failure_comment';
    case ReferenceNumber = 'reference_number';
    case RepName = 'rep_name';
    case CallReferenceNumber = 'call_reference_number';
    case Remarks = 'remarks';
    case Employee = 'employee';
    // Full form only.
    case FamilyDeductible = 'family_deductible';
    case RemainingFamilyDeductible = 'remaining_family_deductible';
    case CoveragePreventive = 'coverage_preventive';
    case CoverageBasic = 'coverage_basic';
    case CoverageMajor = 'coverage_major';
    case CoverageEndodontics = 'coverage_endodontics';
    case CoveragePeriodontics = 'coverage_periodontics';
    case CoverageOralSurgery = 'coverage_oral_surgery';
    case CoverageProsthodontics = 'coverage_prosthodontics';
    case CoverageOrthodontics = 'coverage_orthodontics';
    case MissingToothClause = 'missing_tooth_clause';
    case ReplacementLimitations = 'replacement_limitations';
    case DowngradeProvisions = 'downgrade_provisions';
    case AlternateBenefits = 'alternate_benefits';
    case AgeLimitations = 'age_limitations';
    case Exclusions = 'exclusions';
    case CoordinationOfBenefits = 'coordination_of_benefits';
    case OutOfNetworkBenefits = 'out_of_network_benefits';
    case ClaimSubmissionAddress = 'claim_submission_address';
    case PayerContactDetails = 'payer_contact_details';

    public function label(): string
    {
        return match ($this) {
            self::PatientName => 'Patient name (first and last together)',
            self::PatientFirstName => 'Patient first name',
            self::PatientLastName => 'Patient last name',
            self::PracticePatientId => 'Patient ID',
            self::PatientDob => 'Patient date of birth',
            self::DateOfService => 'Date of service',
            self::Relationship => 'Relationship to subscriber',
            self::SubscriberName => 'Subscriber name (first and last together)',
            self::SubscriberFirstName => 'Subscriber first name',
            self::SubscriberLastName => 'Subscriber last name',
            self::SubscriberDob => 'Subscriber date of birth',
            self::InsuranceCompany => 'Insurance company',
            self::PlanName => 'Plan name',
            self::MemberId => 'Member ID',
            self::GroupName => 'Group name',
            self::GroupNumber => 'Group number',
            self::PayerId => 'Payer ID',
            self::VerificationDate => 'Verification date',
            self::EligibilityStatus => 'Eligibility status',
            self::EffectiveDate => 'Effective date',
            self::TerminationDate => 'Termination date',
            self::IndividualDeductible => 'Individual deductible',
            self::RemainingIndividualDeductible => 'Remaining individual deductible',
            self::AnnualMaximum => 'Annual maximum',
            self::RemainingAnnualMaximum => 'Remaining annual maximum',
            self::Status => 'Verification status',
            self::FailureReason => 'Failure reason',
            self::FailureComment => 'Failure comments',
            self::ReferenceNumber => 'Verification reference number',
            self::RepName => 'Insurance representative',
            self::CallReferenceNumber => 'Call reference number',
            self::Remarks => 'Additional remarks',
            self::Employee => 'Employee',
            self::FamilyDeductible => 'Family deductible',
            self::RemainingFamilyDeductible => 'Remaining family deductible',
            self::CoveragePreventive => 'Coverage %: Preventive',
            self::CoverageBasic => 'Coverage %: Basic',
            self::CoverageMajor => 'Coverage %: Major',
            self::CoverageEndodontics => 'Coverage %: Endodontics',
            self::CoveragePeriodontics => 'Coverage %: Periodontics',
            self::CoverageOralSurgery => 'Coverage %: Oral surgery',
            self::CoverageProsthodontics => 'Coverage %: Prosthodontics',
            self::CoverageOrthodontics => 'Coverage %: Orthodontics',
            self::MissingToothClause => 'Missing tooth clause',
            self::ReplacementLimitations => 'Replacement limitations',
            self::DowngradeProvisions => 'Downgrade provisions',
            self::AlternateBenefits => 'Alternate benefits',
            self::AgeLimitations => 'Age limitations',
            self::Exclusions => 'Exclusions',
            self::CoordinationOfBenefits => 'Coordination of benefits',
            self::OutOfNetworkBenefits => 'Out-of-network benefits',
            self::ClaimSubmissionAddress => 'Claim submission address',
            self::PayerContactDetails => 'Payer contact details',
        };
    }

    /**
     * How the cell is read.
     */
    public function kind(): string
    {
        return match ($this) {
            self::PatientName, self::SubscriberName => 'full_name',
            self::PatientDob, self::DateOfService, self::SubscriberDob, self::VerificationDate,
            self::EffectiveDate, self::TerminationDate => 'date',
            self::IndividualDeductible, self::RemainingIndividualDeductible, self::AnnualMaximum,
            self::RemainingAnnualMaximum, self::FamilyDeductible, self::RemainingFamilyDeductible => 'money',
            self::CoveragePreventive, self::CoverageBasic, self::CoverageMajor, self::CoverageEndodontics,
            self::CoveragePeriodontics, self::CoverageOralSurgery, self::CoverageProsthodontics,
            self::CoverageOrthodontics => 'percent',
            default => 'text',
        };
    }

    /**
     * Fields only the full form has.
     */
    public function fullFormOnly(): bool
    {
        return in_array($this, [
            self::FamilyDeductible, self::RemainingFamilyDeductible,
            self::CoveragePreventive, self::CoverageBasic, self::CoverageMajor, self::CoverageEndodontics,
            self::CoveragePeriodontics, self::CoverageOralSurgery, self::CoverageProsthodontics, self::CoverageOrthodontics,
            self::MissingToothClause, self::ReplacementLimitations, self::DowngradeProvisions, self::AlternateBenefits,
            self::AgeLimitations, self::Exclusions, self::CoordinationOfBenefits, self::OutOfNetworkBenefits,
            self::ClaimSubmissionAddress, self::PayerContactDetails,
        ], true);
    }

    /**
     * For a coverage column, its benefit category.
     */
    public function benefitCategory(): ?BenefitCategory
    {
        return match ($this) {
            self::CoveragePreventive => BenefitCategory::Preventive,
            self::CoverageBasic => BenefitCategory::Basic,
            self::CoverageMajor => BenefitCategory::Major,
            self::CoverageEndodontics => BenefitCategory::Endodontics,
            self::CoveragePeriodontics => BenefitCategory::Periodontics,
            self::CoverageOralSurgery => BenefitCategory::OralSurgery,
            self::CoverageProsthodontics => BenefitCategory::Prosthodontics,
            self::CoverageOrthodontics => BenefitCategory::Orthodontics,
            default => null,
        };
    }

    /**
     * Header names (normalised) that suggest this field, besides its label.
     *
     * @return list<string>
     */
    public function synonyms(): array
    {
        return match ($this) {
            self::PatientName => ['patient name', 'patient', 'name', 'patient full name', 'pt name', 'full name'],
            self::PatientFirstName => ['first name', 'patient first name', 'first', 'pt first name', 'fname'],
            self::PatientLastName => ['last name', 'patient last name', 'last', 'surname', 'pt last name', 'lname'],
            self::PracticePatientId => ['patient id', 'patient number', 'chart number', 'chart', 'chart no', 'account number', 'acct number', 'mrn', 'pt id', 'patient no'],
            self::PatientDob => ['dob', 'date of birth', 'birth date', 'birthdate', 'patient dob', 'd o b', 'pt dob', 'patient date of birth'],
            self::DateOfService => ['dos', 'date of service', 'appointment date', 'appt date', 'service date', 'appointment'],
            self::Relationship => ['relationship', 'relation', 'relationship to subscriber', 'rel to subscriber', 'relationship to insured', 'patient relationship'],
            self::SubscriberName => ['subscriber', 'subscriber name', 'insured', 'insured name', 'policy holder', 'policyholder', 'primary insured', 'policy holder name'],
            self::SubscriberFirstName => ['subscriber first name', 'insured first name', 'policy holder first name'],
            self::SubscriberLastName => ['subscriber last name', 'insured last name', 'policy holder last name'],
            self::SubscriberDob => ['subscriber dob', 'insured dob', 'subscriber date of birth', 'policy holder dob', 'subscriber birth date'],
            self::InsuranceCompany => ['insurance', 'insurance company', 'carrier', 'payer', 'payor', 'insurance name', 'ins company', 'insurance carrier', 'ins name', 'dental insurance'],
            self::PlanName => ['plan', 'plan name', 'plan type', 'insurance plan'],
            self::MemberId => ['member id', 'subscriber id', 'id number', 'member number', 'policy number', 'insurance id', 'member', 'policy id', 'ins id'],
            self::GroupName => ['group', 'group name', 'employer', 'employer name'],
            self::GroupNumber => ['group number', 'group no', 'grp number', 'group id', 'grp no'],
            self::PayerId => ['payer id', 'payor id', 'electronic payer id', 'eligibility payer id'],
            self::VerificationDate => ['verification date', 'verified on', 'date verified', 'date of verification', 'date', 'verified date', 'check date', 'date checked'],
            self::EligibilityStatus => ['eligibility', 'eligibility status', 'eligible', 'coverage status', 'insurance status', 'active inactive'],
            self::EffectiveDate => ['effective date', 'eff date', 'coverage start', 'start date', 'effective'],
            self::TerminationDate => ['termination date', 'term date', 'end date', 'coverage end', 'terminated on'],
            self::IndividualDeductible => ['deductible', 'individual deductible', 'ind deductible', 'deductible individual', 'indiv deductible'],
            self::RemainingIndividualDeductible => ['remaining deductible', 'deductible remaining', 'remaining individual deductible', 'ind deductible remaining'],
            self::AnnualMaximum => ['annual max', 'annual maximum', 'maximum', 'yearly max', 'max', 'yearly maximum', 'annual benefit maximum'],
            self::RemainingAnnualMaximum => ['remaining max', 'remaining maximum', 'max remaining', 'remaining annual maximum', 'benefits remaining', 'remaining benefits', 'remaining annual max'],
            self::Status => ['status', 'verification status', 'outcome', 'result'],
            self::FailureReason => ['failure reason', 'reason', 'reason failed', 'failed reason', 'reason for failure'],
            self::FailureComment => ['failure comment', 'failure comments', 'failure notes'],
            self::ReferenceNumber => ['reference number', 'ref number', 'reference', 'ref no', 'verification reference', 'verification reference number'],
            self::RepName => ['rep', 'rep name', 'representative', 'insurance rep', 'spoke with', 'spoke to', 'representative name'],
            self::CallReferenceNumber => ['call reference', 'call ref', 'call reference number', 'call number', 'call id', 'call ref number'],
            self::Remarks => ['remarks', 'notes', 'comments', 'comment', 'note', 'additional notes', 'additional remarks'],
            self::Employee => ['employee', 'verified by', 'done by', 'staff', 'agent', 'verifier', 'employee name', 'checked by'],
            self::FamilyDeductible => ['family deductible', 'fam deductible', 'deductible family'],
            self::RemainingFamilyDeductible => ['remaining family deductible', 'family deductible remaining'],
            self::CoveragePreventive => ['preventive', 'preventive percent', 'preventive coverage', 'diagnostic preventive', 'prev'],
            self::CoverageBasic => ['basic', 'basic percent', 'basic coverage', 'basic services'],
            self::CoverageMajor => ['major', 'major percent', 'major coverage', 'major services'],
            self::CoverageEndodontics => ['endodontics', 'endo', 'endo percent'],
            self::CoveragePeriodontics => ['periodontics', 'perio', 'perio percent'],
            self::CoverageOralSurgery => ['oral surgery', 'oral surgery percent', 'extractions'],
            self::CoverageProsthodontics => ['prosthodontics', 'prostho', 'prosthodontics percent'],
            self::CoverageOrthodontics => ['orthodontics', 'ortho', 'ortho percent'],
            self::MissingToothClause => ['missing tooth', 'missing tooth clause'],
            self::ReplacementLimitations => ['replacement limitations', 'replacement', 'replacement clause'],
            self::DowngradeProvisions => ['downgrade', 'downgrades', 'downgrade provisions'],
            self::AlternateBenefits => ['alternate benefits', 'alternate benefit'],
            self::AgeLimitations => ['age limitations', 'age limits', 'age limit'],
            self::Exclusions => ['exclusions', 'exclusion'],
            self::CoordinationOfBenefits => ['coordination of benefits', 'cob'],
            self::OutOfNetworkBenefits => ['out of network', 'out of network benefits', 'oon', 'oon benefits'],
            self::ClaimSubmissionAddress => ['claim submission address', 'claims address', 'claim address', 'mailing address'],
            self::PayerContactDetails => ['payer contact details', 'payer phone', 'insurance phone', 'payer contact', 'phone'],
        };
    }

    /**
     * A header as it is compared: "Group #" and "group no." both become "group number"/"group no".
     */
    public static function normalise(string $header): string
    {
        $header = mb_strtolower(trim($header));
        $header = str_replace(['#', '%'], [' number ', ' percent '], $header);
        $header = (string) preg_replace('/[^a-z0-9]+/u', ' ', $header);

        return trim((string) preg_replace('/\s+/', ' ', $header));
    }

    /**
     * Fields to choose from for a form type, as options for the page.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function optionsFor(string $formType, ImportKind $kind = ImportKind::History): array
    {
        $options = [];
        foreach (self::cases() as $field) {
            if ($field->allowedFor($formType, $kind)) {
                $options[] = ['value' => $field->value, 'label' => $field->label()];
            }
        }

        return $options;
    }

    /**
     * Whether a column can be imported into this field. A schedule creates
     * Pending verifications, so it only takes who the patient is, their
     * insurance and the appointment: nothing about an outcome.
     */
    public function allowedFor(string $formType, ImportKind $kind): bool
    {
        if ($kind === ImportKind::Schedule) {
            return in_array($this, self::SCHEDULE_FIELDS, true);
        }

        return $formType === 'full' || ! $this->fullFormOnly();
    }

    private const SCHEDULE_FIELDS = [
        self::PatientName, self::PatientFirstName, self::PatientLastName, self::PracticePatientId, self::PatientDob,
        self::DateOfService, self::Relationship, self::SubscriberName, self::SubscriberFirstName, self::SubscriberLastName,
        self::SubscriberDob, self::InsuranceCompany, self::PlanName, self::MemberId, self::GroupName, self::GroupNumber,
        self::PayerId, self::Remarks,
    ];
}
