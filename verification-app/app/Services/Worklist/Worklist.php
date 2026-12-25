<?php

namespace App\Services\Worklist;

use App\Enums\VerificationStatus;
use App\Models\User;
use App\Models\VerificationRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The work still to do, for the worklist page and the dashboard:
 *
 * - open work: drafts and pending verifications, plus failed ones with a
 *   retry date that haven't been retried yet (a newer verification linked to
 *   a failed one, through Retry or Re-verify, follows it up);
 * - waiting: failed ones without a retry date from the last 30 days, waiting
 *   for the practice's corrected details. Older ones drop off, so history and
 *   imported sheets don't fill the list for ever.
 *
 * Everything goes through the practice-access scope, so people only ever
 * see work from their own practices. Open work is due on `due_on`, a retry
 * on `retry_on`.
 */
final class Worklist
{
    public const TABS = ['mine', 'unassigned', 'everyone', 'waiting'];

    public const PER_PAGE = 50;

    /** How far back "Waiting for practice" looks, in days. */
    public const WAITING_DAYS = 30;

    public function __construct(private readonly DueDates $dates) {}

    /**
     * @return Builder<VerificationRecord>
     */
    public function open(): Builder
    {
        return VerificationRecord::query()->where(function (Builder $query): void {
            $query->whereIn('status', [VerificationStatus::Draft->value, VerificationStatus::Pending->value])
                ->orWhere(fn (Builder $q) => $q
                    ->where('status', VerificationStatus::Failed->value)
                    ->whereNotNull('retry_on')
                    ->whereNotExists(self::followUp(...)));
        });
    }

    /**
     * @return Builder<VerificationRecord>
     */
    public function waiting(): Builder
    {
        $since = $this->dates->today()->subDays(self::WAITING_DAYS)->toDateString();

        return VerificationRecord::query()
            ->where('status', VerificationStatus::Failed->value)
            ->whereNull('retry_on')
            ->whereRaw('COALESCE(verification_date, DATE(created_at)) >= ?', [$since])
            ->whereNotExists(self::followUp(...));
    }

    /**
     * One tab of the worklist, most urgent first.
     *
     * @return Builder<VerificationRecord>
     */
    public function tab(User $user, string $tab, ?string $practice = null, ?string $employee = null): Builder
    {
        $query = match ($tab) {
            'waiting' => $this->waiting()->orderBy('updated_at'),
            default => $this->open()
                // The due day: due_on for open work, retry_on for a retry.
                ->orderByRaw('COALESCE(due_on, retry_on)')
                ->orderBy('created_at'),
        };

        match ($tab) {
            'mine' => $query->where('assigned_to', $user->getKey()),
            'unassigned' => $query->whereNull('assigned_to'),
            'everyone' => $employee !== null ? $query->where('assigned_to', $employee) : $query,
            default => $query,
        };

        return $query
            ->when($practice !== null, fn (Builder $q) => $q->where('client_id', $practice))
            ->orderBy('id')
            ->with(['client:id,name,code', 'patient', 'insuranceCompany:id,name', 'assignee:id,name']);
    }

    /**
     * The counts at the top of the worklist and on the dashboard.
     *
     * @return array{overdue: int, today: int, next: int, mine: int, unassigned: int, waiting: int, nextDay: string}
     */
    public function summary(User $user): array
    {
        $today = $this->dates->today()->toDateString();
        $next = $this->dates->nextWorkingDay()->toDateString();
        $mine = fn () => $this->open()->where('assigned_to', $user->getKey());

        return [
            'overdue' => $mine()->whereRaw('COALESCE(due_on, retry_on) < ?', [$today])->count(),
            'today' => $mine()->whereRaw('COALESCE(due_on, retry_on) = ?', [$today])->count(),
            'next' => $mine()->whereRaw('COALESCE(due_on, retry_on) = ?', [$next])->count(),
            'mine' => $mine()->count(),
            'unassigned' => $this->open()->whereNull('assigned_to')->count(),
            'waiting' => $this->waiting()->count(),
            'nextDay' => $next,
        ];
    }

    /**
     * One row of the worklist.
     *
     * @return array<string, mixed>
     */
    public function row(VerificationRecord $record, User $user): array
    {
        $isRetry = $record->status === VerificationStatus::Failed;
        $due = $isRetry ? $record->retry_on : $record->due_on;

        return [
            'id' => $record->id,
            'recordNumber' => $record->record_number,
            'status' => $record->status->value,
            'formType' => $record->form_type->value,
            'practice' => $record->client->name,
            'practiceId' => $record->client_id,
            'patient' => [
                'id' => $record->patient->id,
                'name' => $record->patient->full_name,
                'dob' => $record->patient->dob,
            ],
            'insuranceCompany' => $record->insuranceCompany?->name,
            'dateOfService' => $record->date_of_service?->format('Y-m-d'),
            'due' => $due?->format('Y-m-d'),
            'bucket' => $due !== null ? $this->bucket($due->format('Y-m-d')) : null,
            'attempt' => $record->attempt,
            'failureReason' => $record->failure_reason?->label(),
            'assignee' => $record->assignee !== null ? ['id' => $record->assignee->id, 'name' => $record->assignee->name] : null,
            'can' => [
                'claim' => $record->assigned_to === null,
                'release' => $record->assigned_to !== null && ($record->assigned_to === $user->getKey() || $user->isAdmin()),
                'assign' => $user->isAdmin(),
            ],
        ];
    }

    /**
     * Who an admin can assign work to: active staff, with the practices they
     * can see (admins see every practice).
     *
     * @return list<array{id: string, name: string, isAdmin: bool, practiceIds: list<string>}>
     */
    public function assignableStaff(): array
    {
        $staff = [];
        foreach (User::query()->where('is_active', true)->with('clients:id')->orderBy('name')->get() as $user) {
            $practiceIds = [];
            foreach ($user->clients as $client) {
                $practiceIds[] = (string) $client->id;
            }
            $staff[] = ['id' => (string) $user->id, 'name' => $user->name, 'isAdmin' => $user->isAdmin(), 'practiceIds' => $practiceIds];
        }

        return $staff;
    }

    /**
     * overdue, today, next (the next working day) or later.
     */
    public function bucket(string $due): string
    {
        $today = $this->dates->today()->toDateString();

        return match (true) {
            $due < $today => 'overdue',
            $due === $today => 'today',
            $due <= $this->dates->nextWorkingDay()->toDateString() => 'next',
            default => 'later',
        };
    }

    /**
     * A newer verification started from this one (Retry or Re-verify).
     */
    private static function followUp(QueryBuilder $query): void
    {
        $query->selectRaw('1')
            ->from('verification_records', 'follow_up')
            ->whereColumn('follow_up.client_id', 'verification_records.client_id')
            ->whereColumn('follow_up.previous_verification_id', 'verification_records.id');
    }
}
