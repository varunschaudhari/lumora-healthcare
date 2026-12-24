<?php

namespace Tests\Unit;

use App\Models\InsuranceCompany;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Payer names are compared in a normalised form, so the same company
 * can't be added twice under a different spelling.
 */
class InsuranceCompanyNameTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'case and punctuation' => ['Delta Dental, Inc.', 'delta dental inc'],
            'extra spaces' => ['  Delta   Dental  ', 'delta dental'],
            'symbols' => ['MetLife (Dental) & Co', 'metlife dental co'],
            'digits kept' => ['Plan 2000', 'plan 2000'],
        ];
    }

    #[DataProvider('names')]
    public function test_names_are_normalised(string $name, string $expected): void
    {
        $this->assertSame($expected, InsuranceCompany::normalize($name));
    }
}
