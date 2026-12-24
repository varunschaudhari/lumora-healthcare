<?php

namespace App\Models;

use Database\Factories\InsuranceCompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An insurance company (payer). Shared reference data: no patient information.
 *
 * @property string $id
 * @property string $name
 * @property string $normalized_name
 * @property string|null $default_payer_id
 * @property string|null $phone
 * @property string|null $website
 * @property string|null $claims_address
 * @property string|null $notes
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'default_payer_id', 'phone', 'website', 'claims_address', 'notes', 'is_active'])]
class InsuranceCompany extends Model
{
    /** @use HasFactory<InsuranceCompanyFactory> */
    use HasFactory, HasUlids;

    protected static function booted(): void
    {
        static::saving(function (InsuranceCompany $company): void {
            $company->normalized_name = self::normalize($company->name);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<InsuranceCompanyAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(InsuranceCompanyAlias::class)->orderBy('alias');
    }

    /**
     * "Delta  Dental, Inc." and "delta dental inc" normalise to the same text.
     */
    public static function normalize(string $name): string
    {
        $text = Str::of($name)->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->squish();

        return Str::limit((string) $text, 150, '');
    }
}
