<?php

namespace App\Services\Imports;

use App\Enums\ImportField;

/**
 * One parsed spreadsheet row: the data for SaveVerification, the problems
 * found (field and message, never the value), and what the summary lists.
 */
final class ParsedRow
{
    /** @var array<string, mixed> */
    public array $data = [];

    /** @var list<array{field: string, message: string}> */
    public array $errors = [];

    public ?string $employeeId = null;

    public ?string $unknownEmployee = null;

    public ?string $unknownPayer = null;

    public ?string $patientKey = null;

    public function error(ImportField $field, string $problem): void
    {
        $this->errors[] = ['field' => $field->value, 'message' => $field->label().' '.$problem.'.'];
    }

    public function hasError(ImportField $field): bool
    {
        foreach ($this->errors as $error) {
            if ($error['field'] === $field->value) {
                return true;
            }
        }

        return false;
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
