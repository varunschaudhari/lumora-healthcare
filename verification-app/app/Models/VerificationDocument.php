<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file attached to a verification, stored encrypted under a random name.
 * Removing it deletes the file and keeps this row as a record of it.
 *
 * @property string $id
 * @property string $verification_id
 * @property string $client_id
 * @property string $original_name
 * @property string|null $storage_path
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property string|null $uploaded_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $removed_at
 * @property string|null $removed_by
 * @property-read VerificationRecord $verification
 * @property-read User|null $uploader
 */
class VerificationDocument extends Model
{
    use BelongsToClient, HasUlids;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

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
            'size_bytes' => 'integer',
            'removed_at' => 'datetime',
        ];
    }

    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    /**
     * @return BelongsTo<VerificationRecord, $this>
     */
    public function verification(): BelongsTo
    {
        return $this->belongsTo(VerificationRecord::class, 'verification_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
