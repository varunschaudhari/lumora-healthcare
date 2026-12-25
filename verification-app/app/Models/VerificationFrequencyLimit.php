<?php

namespace App\Models;

use App\Enums\FrequencyProcedure;
use App\Models\Concerns\BelongsToClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One frequency limit on a full-form verification.
 *
 * @property int $id
 * @property string $verification_id
 * @property string $client_id
 * @property FrequencyProcedure $procedure_key
 * @property string|null $procedure_label
 * @property string|null $limit_text
 * @property CarbonImmutable|null $last_service_date
 * @property string|null $notes
 * @property int $sort_order
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class VerificationFrequencyLimit extends Model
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
            'procedure_key' => FrequencyProcedure::class,
            'last_service_date' => 'date',
            'sort_order' => 'integer',
        ];
    }
}
