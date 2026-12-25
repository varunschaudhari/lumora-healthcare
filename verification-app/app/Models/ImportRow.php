<?php

namespace App\Models;

use App\Enums\ImportResolution;
use App\Enums\ImportRowStatus;
use App\Models\Concerns\BelongsToClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One spreadsheet row of an import: its raw cells (encrypted, deleted after
 * 30 days), what the check found, and what it became.
 *
 * @property int $id
 * @property string $import_id
 * @property string $client_id
 * @property int $row_number
 * @property ImportRowStatus $status
 * @property list<string|null>|null $raw_data_enc
 * @property list<array{field: string, message: string}>|null $errors
 * @property string|null $patient_key
 * @property list<string>|null $candidate_patient_ids
 * @property ImportResolution|null $resolution
 * @property string|null $resolved_patient_id
 * @property string|null $verification_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Import $import
 */
class ImportRow extends Model
{
    use BelongsToClient;

    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @var list<string>
     */
    protected $hidden = ['raw_data_enc'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'status' => ImportRowStatus::class,
            'raw_data_enc' => 'encrypted:array',
            'errors' => 'array',
            'candidate_patient_ids' => 'array',
            'resolution' => ImportResolution::class,
        ];
    }

    /**
     * @return BelongsTo<Import, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }
}
