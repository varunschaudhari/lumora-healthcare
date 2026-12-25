<?php

namespace App\Models;

use App\Enums\FailureReason;
use App\Enums\VerificationStatus;
use App\Models\Concerns\BelongsToClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One status change of a verification. Written in the same transaction as
 * the change and never updated: it is what the "failed attempts" figure uses.
 *
 * @property int $id
 * @property string $verification_id
 * @property string $client_id
 * @property VerificationStatus|null $from_status
 * @property VerificationStatus $to_status
 * @property FailureReason|null $failure_reason
 * @property string|null $comment
 * @property string|null $changed_by
 * @property CarbonImmutable $changed_at
 * @property-read User|null $changer
 */
class VerificationStatusHistory extends Model
{
    use BelongsToClient;

    protected $table = 'verification_status_history';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Status history cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Status history cannot be deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => VerificationStatus::class,
            'to_status' => VerificationStatus::class,
            'failure_reason' => FailureReason::class,
            'changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
