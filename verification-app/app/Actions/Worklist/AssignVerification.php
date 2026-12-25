<?php

namespace App\Actions\Worklist;

use App\Enums\VerificationStatus;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Access\ClientAccess;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who is working on a verification. Staff claim unassigned work in their
 * practices or hand it back; admins assign it to anyone who can see that
 * practice. Each change is one conditional update, so two people claiming
 * at the same moment can't both get it. Every change is audited.
 *
 * Assigning doesn't touch the record's content or lock version, so it never
 * interrupts someone editing the form.
 */
final class AssignVerification
{
    private const OPEN = [VerificationStatus::Draft, VerificationStatus::Pending, VerificationStatus::Failed];

    public function __construct(
        private readonly ClientAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    public function claim(User $actor, VerificationRecord $record): void
    {
        $this->change($actor, $record, $actor, 'claim', function ($query): void {
            $query->whereNull('assigned_to');
        });
    }

    public function release(User $actor, VerificationRecord $record): void
    {
        $this->change($actor, $record, null, 'release', function ($query) use ($record): void {
            $query->where('assigned_to', $record->assigned_to);
        });
    }

    /**
     * An admin gives the work to someone (or to nobody).
     */
    public function assign(User $admin, VerificationRecord $record, ?User $to): void
    {
        if ($to !== null && (! $to->is_active || ! $this->access->canAccess($to, $record->client_id))) {
            throw ValidationException::withMessages([
                'assignee' => "{$to->name} can't work on this practice's verifications. Assign them the practice under Employees first.",
            ]);
        }

        $this->change($admin, $record, $to, 'assign', function ($query) use ($record): void {
            // Only if nobody moved it in the meantime.
            $record->assigned_to === null ? $query->whereNull('assigned_to') : $query->where('assigned_to', $record->assigned_to);
        });
    }

    /**
     * @param  callable(Builder): void  $unchanged  narrows the update to the state the actor saw
     */
    private function change(User $actor, VerificationRecord $record, ?User $to, string $how, callable $unchanged): void
    {
        DB::transaction(function () use ($actor, $record, $to, $how, $unchanged): void {
            $from = $record->assigned_to;
            $query = DB::table('verification_records')
                ->where('id', $record->id)
                ->whereIn('status', array_map(fn (VerificationStatus $status): string => $status->value, self::OPEN));
            $unchanged($query);

            $updated = $query->update([
                'assigned_to' => $to?->getKey(),
                'assigned_at' => $to !== null ? now() : null,
            ]);

            if ($updated === 0) {
                $fresh = VerificationRecord::query()->with('assignee:id,name')->find($record->id);

                throw ValidationException::withMessages([
                    'assignee' => match (true) {
                        $fresh === null || ! $fresh->isOpenWork() => 'This verification is finished, so it can’t be assigned.',
                        $fresh->assignee !== null => "{$fresh->assignee->name} has this verification now. Reload to see the latest.",
                        default => 'Someone changed who has this verification. Reload to see the latest.',
                    },
                ]);
            }

            $record->assigned_to = $to?->getKey();

            $this->audit->record('verification.assigned', $record, $record->client_id, [
                'assigned_to' => ['old' => $from, 'new' => $to?->getKey()],
            ], ['record_number' => $record->record_number, 'how' => $how], $actor);
        });
    }
}
