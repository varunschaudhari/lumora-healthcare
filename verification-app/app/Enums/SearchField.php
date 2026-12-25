<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * What the universal search looks in. Names, patient ID and group fields
 * match from the start of the value; member ID, date of birth and dates
 * match exactly (member ID and date of birth are encrypted, so only an exact
 * match is possible).
 */
enum SearchField: string
{
    use HasOptions;

    case PatientName = 'patient_name';
    case PatientId = 'patient_id';
    case DateOfBirth = 'date_of_birth';
    case SubscriberName = 'subscriber_name';
    case MemberId = 'member_id';
    case InsuranceCompany = 'insurance_company';
    case GroupName = 'group_name';
    case GroupNumber = 'group_number';
    case RecordNumber = 'record_number';
    case VerificationDate = 'verification_date';
    case DateOfService = 'date_of_service';

    public function label(): string
    {
        return match ($this) {
            self::PatientName => 'Patient name',
            self::PatientId => 'Patient ID',
            self::DateOfBirth => 'Date of birth',
            self::SubscriberName => 'Subscriber name',
            self::MemberId => 'Member ID',
            self::InsuranceCompany => 'Insurance company',
            self::GroupName => 'Group name',
            self::GroupNumber => 'Group number',
            self::RecordNumber => 'Verification ID',
            self::VerificationDate => 'Verification date',
            self::DateOfService => 'Date of service',
        };
    }

    /**
     * How the search matches, shown under the search box.
     */
    public function hint(): string
    {
        return match ($this) {
            self::PatientName, self::SubscriberName => 'First name, last name or both. The start of a name is enough, e.g. "Ave Sam".',
            self::PatientId => 'The practice\'s patient ID, or its start.',
            self::DateOfBirth => 'The exact date of birth.',
            self::MemberId => 'The exact member ID. Spaces and dashes don\'t matter.',
            self::InsuranceCompany => 'Any part of the company\'s name or one of its other names.',
            self::GroupName => 'The group name, or its start.',
            self::GroupNumber => 'The group number, or its start.',
            self::RecordNumber => 'A verification ID such as VER-2026-001234, or just its last digits.',
            self::VerificationDate => 'The exact date the verification was done.',
            self::DateOfService => 'The exact date of service.',
        };
    }

    public function isDate(): bool
    {
        return in_array($this, [self::DateOfBirth, self::VerificationDate, self::DateOfService], true);
    }

    /**
     * Options with their hint and whether the term is a date, for the search page.
     *
     * @return list<array{value: string, label: string, hint: string, isDate: bool}>
     */
    public static function searchOptions(): array
    {
        return array_map(fn (self $field): array => [
            'value' => $field->value,
            'label' => $field->label(),
            'hint' => $field->hint(),
            'isDate' => $field->isDate(),
        ], self::cases());
    }
}
