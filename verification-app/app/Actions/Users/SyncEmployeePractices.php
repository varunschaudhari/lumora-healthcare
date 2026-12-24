<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Services\Audit\AuditLogger;

/**
 * Sets which practices an employee can see, and where they may edit
 * completed verifications. Each change is written to the audit log
 * against the practice it concerns.
 */
final class SyncEmployeePractices
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<int, array{client_id: string, can_edit_completed?: bool}>  $assignments
     */
    public function __invoke(User $employee, array $assignments, User $admin): void
    {
        $wanted = [];
        foreach ($assignments as $assignment) {
            $wanted[$assignment['client_id']] = (bool) ($assignment['can_edit_completed'] ?? false);
        }

        $current = $employee->clients()->get()
            ->mapWithKeys(fn ($client) => [$client->id => (bool) $client->pivot->can_edit_completed])
            ->all();

        foreach (array_diff_key($current, $wanted) as $clientId => $_) {
            $employee->clients()->detach($clientId);
            $this->audit->record('user.practice_removed', $employee, clientId: $clientId, actor: $admin);
        }

        foreach ($wanted as $clientId => $canEdit) {
            if (! array_key_exists($clientId, $current)) {
                $employee->clients()->attach($clientId, [
                    'can_edit_completed' => $canEdit,
                    'assigned_by' => $admin->id,
                    'assigned_at' => now(),
                ]);
                $this->audit->record('user.practice_assigned', $employee, clientId: $clientId, meta: ['can_edit_completed' => $canEdit], actor: $admin);

                continue;
            }

            if ($current[$clientId] !== $canEdit) {
                $employee->clients()->updateExistingPivot($clientId, ['can_edit_completed' => $canEdit]);
                $this->audit->record('user.practice_access_changed', $employee, clientId: $clientId, changes: [
                    'can_edit_completed' => ['old' => $current[$clientId], 'new' => $canEdit],
                ], actor: $admin);
            }
        }
    }
}
