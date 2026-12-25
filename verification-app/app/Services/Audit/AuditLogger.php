<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Writes the audit log. Field changes and reasons are stored encrypted;
 * `meta` must never hold patient information.
 */
final class AuditLogger
{
    /**
     * Fields that are never written to the audit log, even encrypted.
     */
    private const SECRET_FIELDS = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /**
     * Fields that change on every save and add nothing to the history.
     */
    private const NOISE_FIELDS = ['updated_at', 'created_at'];

    /**
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     * @param  array<string, mixed>  $meta
     */
    public function record(
        string $action,
        ?Model $subject = null,
        ?string $clientId = null,
        array $changes = [],
        array $meta = [],
        ?User $actor = null,
        ?string $reason = null,
    ): AuditLog {
        $request = app()->bound('request') ? request() : null;
        $actor ??= Auth::user();

        return AuditLog::create([
            'occurred_at' => now(),
            'user_id' => $actor?->getKey(),
            'client_id' => $clientId,
            'action' => $action,
            'subject_type' => $subject !== null ? Str::snake(class_basename($subject)) : null,
            'subject_id' => $subject?->getKey(),
            'changes' => $changes === [] ? null : $changes,
            'reason' => $reason,
            'meta' => $meta === [] ? null : $meta,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit($request->userAgent(), 250, '') : null,
        ]);
    }

    /**
     * The fields changed by the model's last save, as { field: { old, new } }.
     * Call right after save().
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function changesOf(Model $model): array
    {
        $changes = [];
        // After save() the "original" values are already the new ones; getPrevious() has the old ones.
        $previous = $model->getPrevious();

        foreach (array_keys($model->getChanges()) as $field) {
            if (in_array($field, self::SECRET_FIELDS, true) || in_array($field, self::NOISE_FIELDS, true)) {
                continue;
            }

            $changes[$field] = [
                'old' => self::plain($previous[$field] ?? null),
                'new' => self::plain($model->getAttribute($field)),
            ];
        }

        return $changes;
    }

    /**
     * Turns enums and dates into plain values for the log.
     */
    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format(DATE_ATOM),
            default => $value,
        };
    }
}
