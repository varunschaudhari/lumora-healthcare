<?php

namespace App\Models;

use App\Enums\FormType;
use App\Enums\ImportKind;
use App\Enums\ImportStatus;
use App\Models\Concerns\BelongsToClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A spreadsheet import into one practice. Keeps the file's hash, the column
 * mapping and the counts; the file itself and each row's raw values are
 * deleted 30 days after it finishes.
 *
 * @property string $id
 * @property string $client_id
 * @property ImportKind $kind
 * @property string $uploaded_by
 * @property string|null $started_by
 * @property string $original_filename
 * @property string|null $storage_path
 * @property string $file_sha256
 * @property list<string>|null $sheets
 * @property string|null $sheet_name
 * @property FormType $form_type
 * @property ImportStatus $status
 * @property string|null $problem
 * @property list<string>|null $headers
 * @property array<int|string, string|null>|null $column_mapping
 * @property array{unknown_employees?: array<string, int>, unknown_payers?: array<string, int>}|null $findings
 * @property int $total_rows
 * @property int $valid_rows
 * @property int $duplicate_rows
 * @property int $error_rows
 * @property int $imported_rows
 * @property int $skipped_rows
 * @property CarbonImmutable|null $checked_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $raw_purged_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $uploader
 */
class Import extends Model
{
    use BelongsToClient, HasUlids;

    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['kind' => 'history'];

    /**
     * @var list<string>
     */
    protected $hidden = ['storage_path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ImportKind::class,
            'form_type' => FormType::class,
            'status' => ImportStatus::class,
            'sheets' => 'array',
            'headers' => 'array',
            'column_mapping' => 'array',
            'findings' => 'array',
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'duplicate_rows' => 'integer',
            'error_rows' => 'integer',
            'imported_rows' => 'integer',
            'skipped_rows' => 'integer',
            'checked_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'raw_purged_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return HasMany<ImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class)->orderBy('row_number');
    }
}
