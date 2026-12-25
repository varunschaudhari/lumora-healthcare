<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An extra label and value a payer or practice needs on a full-form verification.
 *
 * @property int $id
 * @property string $verification_id
 * @property string $client_id
 * @property string $label
 * @property string|null $value
 * @property int $sort_order
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class VerificationCustomField extends Model
{
    use BelongsToClient;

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
            'sort_order' => 'integer',
        ];
    }
}
