<?php

namespace App\Models;

use App\Enums\MissingToothClause;
use App\Models\Concerns\BelongsToClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The full form's extra fields for one verification. Text is entered exactly
 * as the payer stated it.
 *
 * @property string $verification_id
 * @property string $client_id
 * @property string|null $family_deductible
 * @property string|null $remaining_family_deductible
 * @property MissingToothClause|null $missing_tooth_clause
 * @property string|null $missing_tooth_notes
 * @property string|null $replacement_limitations
 * @property string|null $downgrade_provisions
 * @property string|null $alternate_benefits
 * @property string|null $age_limitations
 * @property string|null $exclusions
 * @property string|null $coordination_of_benefits
 * @property string|null $out_of_network_benefits
 * @property string|null $claim_submission_address
 * @property string|null $payer_contact_details
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class VerificationFullDetail extends Model
{
    use BelongsToClient;

    public const TEXT_FIELDS = [
        'missing_tooth_notes', 'replacement_limitations', 'downgrade_provisions', 'alternate_benefits',
        'age_limitations', 'exclusions', 'coordination_of_benefits', 'out_of_network_benefits',
        'claim_submission_address', 'payer_contact_details',
    ];

    public const AMOUNT_FIELDS = ['family_deductible', 'remaining_family_deductible'];

    protected $primaryKey = 'verification_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'family_deductible' => 'decimal:2',
            'remaining_family_deductible' => 'decimal:2',
            'missing_tooth_clause' => MissingToothClause::class,
        ];
    }
}
