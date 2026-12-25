<?php

namespace App\Models;

use App\Enums\BenefitCategory;
use App\Models\Concerns\BelongsToClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Coverage for one category on a full-form verification, as the payer stated it.
 *
 * @property int $id
 * @property string $verification_id
 * @property string $client_id
 * @property BenefitCategory $category
 * @property string|null $coverage_percent
 * @property string|null $coverage_text
 * @property string|null $waiting_period
 * @property string|null $frequency_limits
 * @property string|null $remaining_benefits
 * @property string|null $restrictions
 * @property string|null $notes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class VerificationBenefit extends Model
{
    use BelongsToClient;

    public const FIELDS = ['coverage_percent', 'coverage_text', 'waiting_period', 'frequency_limits', 'remaining_benefits', 'restrictions', 'notes'];

    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => BenefitCategory::class,
            'coverage_percent' => 'decimal:2',
        ];
    }
}
