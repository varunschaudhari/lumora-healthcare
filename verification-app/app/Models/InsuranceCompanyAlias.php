<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Another name for an insurance company, as it appears in old spreadsheets.
 *
 * @property string $id
 * @property string $insurance_company_id
 * @property string $alias
 * @property string $normalized_alias
 */
#[Fillable(['alias'])]
class InsuranceCompanyAlias extends Model
{
    use HasUlids;

    protected static function booted(): void
    {
        static::saving(function (InsuranceCompanyAlias $alias): void {
            $alias->normalized_alias = InsuranceCompany::normalize($alias->alias);
        });
    }

    /**
     * @return BelongsTo<InsuranceCompany, $this>
     */
    public function insuranceCompany(): BelongsTo
    {
        return $this->belongsTo(InsuranceCompany::class);
    }
}
