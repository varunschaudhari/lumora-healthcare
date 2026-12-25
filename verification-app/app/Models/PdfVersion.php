<?php

namespace App\Models;

use App\Enums\FormType;
use App\Enums\PdfReason;
use App\Models\Concerns\BelongsToClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One generated PDF of a verification: an immutable encrypted file and the
 * exact data printed on it. Versions are never changed or deleted, so any
 * PDF that went out can be downloaded again exactly as it was.
 *
 * @property string $id
 * @property string $verification_id
 * @property string $client_id
 * @property int $version_no
 * @property int $record_lock_version
 * @property FormType $form_type
 * @property string $storage_path
 * @property string $sha256
 * @property int $size_bytes
 * @property array<string, mixed> $data_snapshot_enc
 * @property PdfReason $reason
 * @property string $generated_by
 * @property CarbonImmutable $generated_at
 * @property-read VerificationRecord $verification
 * @property-read User $generator
 */
class PdfVersion extends Model
{
    use BelongsToClient, HasUlids;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @var list<string>
     */
    protected $hidden = ['storage_path', 'data_snapshot_enc'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A PDF version cannot be changed.'));
        static::deleting(fn () => throw new LogicException('A PDF version cannot be deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'record_lock_version' => 'integer',
            'form_type' => FormType::class,
            'size_bytes' => 'integer',
            'data_snapshot_enc' => 'encrypted:array',
            'reason' => PdfReason::class,
            'generated_at' => 'datetime',
        ];
    }

    /**
     * The download file name: the record number and version, never patient details.
     */
    public function fileName(string $recordNumber): string
    {
        return $recordNumber.'-v'.$this->version_no.'.pdf';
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
    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }
}
