/**
 * A verification as one set of form fields. The server sends and reads
 * exactly this shape (App\Services\Verifications\VerificationData), for the
 * form, the record page and the audit log.
 */
export type BenefitFields = {
    coverage_percent: string | null;
    coverage_text: string | null;
    waiting_period: string | null;
    frequency_limits: string | null;
    remaining_benefits: string | null;
    restrictions: string | null;
    notes: string | null;
};

export type FrequencyLimitRow = {
    procedure_key: string;
    procedure_label: string | null;
    limit_text: string | null;
    last_service_date: string | null;
    notes: string | null;
};

export type CustomFieldRow = { label: string | null; value: string | null };

export type VerificationFields = {
    client_id: string | null;
    form_type: 'short' | 'full';
    status: VerificationStatus;
    lock_version: number | null;
    previous_verification_id: string | null;
    edit_reason?: string | null;
    patient_id: string | null;
    create_new_patient?: boolean;
    patient_first_name: string | null;
    patient_last_name: string | null;
    practice_patient_id: string | null;
    patient_dob: string | null;
    date_of_service: string | null;
    relationship_to_subscriber: string | null;
    subscriber_first_name: string | null;
    subscriber_last_name: string | null;
    subscriber_dob: string | null;
    insurance_company_id: string | null;
    plan_name: string | null;
    member_id: string | null;
    group_name: string | null;
    group_number: string | null;
    payer_id: string | null;
    verification_date: string | null;
    eligibility_status: string | null;
    effective_date: string | null;
    termination_date: string | null;
    individual_deductible: string | null;
    remaining_individual_deductible: string | null;
    annual_maximum: string | null;
    remaining_annual_maximum: string | null;
    failure_reason: string | null;
    failure_comment: string | null;
    /** Failed only: the day it comes back to the worklist. */
    retry_on: string | null;
    reference_number: string | null;
    rep_name: string | null;
    call_reference_number: string | null;
    remarks: string | null;
    family_deductible: string | null;
    remaining_family_deductible: string | null;
    missing_tooth_clause: string | null;
    missing_tooth_notes: string | null;
    replacement_limitations: string | null;
    downgrade_provisions: string | null;
    alternate_benefits: string | null;
    age_limitations: string | null;
    exclusions: string | null;
    coordination_of_benefits: string | null;
    out_of_network_benefits: string | null;
    claim_submission_address: string | null;
    payer_contact_details: string | null;
    benefits: Record<string, BenefitFields>;
    frequency_limits: FrequencyLimitRow[];
    custom_fields: CustomFieldRow[];
};

export type VerificationStatus = 'draft' | 'pending' | 'completed' | 'failed';

export type Option = { value: string; label: string };

export type VerificationOptions = {
    formTypes: Option[];
    statuses: Option[];
    eligibilityStatuses: Option[];
    failureReasons: Option[];
    relationships: Option[];
    benefitCategories: Option[];
    frequencyProcedures: Option[];
    missingToothClauses: Option[];
};

export type PracticeOption = { id: string; name: string; code: string };

export type InsuranceCompanyOption = {
    id: string;
    name: string;
    defaultPayerId: string | null;
    aliases: string[];
    isActive: boolean;
};

export type PatientMatch = {
    id: string;
    firstName: string;
    lastName: string;
    practicePatientId: string | null;
    dob: string | null;
    verificationCount: number;
    lastVerificationDate: string | null;
};

/** One verification in a results table (list, search, patient history). */
export type VerificationRow = {
    id: string;
    recordNumber: string;
    formType: string;
    status: string;
    eligibilityStatus: string | null;
    practice: string;
    patient: {
        id: string;
        name: string;
        dob: string | null;
        practicePatientId: string | null;
    };
    insuranceCompany: string | null;
    verificationDate: string | null;
    dateOfService: string | null;
    verifiedBy: string | null;
    canEdit: boolean;
    canPdf: boolean;
};

/** A Laravel paginator as Inertia receives it. */
export type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
};

/** Filters shared by the verification list and the search page. */
export type ResultFilters = {
    practice: string | null;
    status: string | null;
    form: string | null;
    employee: string | null;
    from: string | null;
    to: string | null;
    sort: string;
    direction: string;
};

export type SearchFieldOption = Option & { hint: string; isDate: boolean };
