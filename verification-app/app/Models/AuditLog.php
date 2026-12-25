<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One entry in the append-only audit log. Written through App\Services\Audit\AuditLogger.
 *
 * @property int $id
 * @property Carbon $occurred_at
 * @property string|null $user_id
 * @property string|null $client_id
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, array{old: mixed, new: mixed}>|null $changes
 * @property string|null $reason Why the change was made, when one was required. Encrypted.
 * @property array<string, mixed>|null $meta
 * @property string|null $ip_address
 * @property string|null $user_agent
 */
#[Fillable(['occurred_at', 'user_id', 'client_id', 'action', 'subject_type', 'subject_id', 'changes', 'reason', 'meta', 'ip_address', 'user_agent'])]
class AuditLog extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        // Append-only: an audit entry can never be changed or removed by the app.
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'changes' => 'encrypted:array',
            'reason' => 'encrypted',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
