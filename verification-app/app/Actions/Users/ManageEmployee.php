<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin changes to a staff account: details, role and practices,
 * deactivation and MFA resets. Every change is audited. Two guard rails stop
 * Lumora locking itself out: admins can't change their own role or
 * deactivate themselves, and the last active admin can't be removed.
 */
final class ManageEmployee
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SyncEmployeePractices $syncPractices,
        private readonly InviteEmployee $invite,
    ) {}

    /**
     * @param  array{name: string, role: string, practices?: array<int, array{client_id: string, can_edit_completed?: bool}>}  $data
     */
    public function update(User $admin, User $employee, array $data): void
    {
        $newRole = Role::fromKey($data['role']);

        if ($newRole !== $employee->role_id) {
            if ($employee->is($admin)) {
                throw ValidationException::withMessages(['role' => __('You can’t change your own role.')]);
            }

            if ($employee->isAdmin() && $this->isLastActiveAdmin($employee)) {
                throw ValidationException::withMessages(['role' => __('This is the only active admin. Make someone else an admin first.')]);
            }
        }

        DB::transaction(function () use ($admin, $employee, $data, $newRole): void {
            $employee->fill(['name' => $data['name'], 'role_id' => $newRole]);
            $roleChanged = $employee->isDirty('role_id');
            $employee->save();

            $changes = AuditLogger::changesOf($employee);
            if ($changes !== []) {
                $this->audit->record('user.updated', $employee, changes: $changes, actor: $admin);
            }

            ($this->syncPractices)($employee, $newRole === Role::Employee ? ($data['practices'] ?? []) : [], $admin);

            // A new role takes effect at their next sign-in.
            if ($roleChanged) {
                $this->endSessions($employee);
            }
        });
    }

    public function deactivate(User $admin, User $employee): void
    {
        if ($employee->is($admin)) {
            throw ValidationException::withMessages(['employee' => __('You can’t deactivate your own account.')]);
        }

        if ($employee->isAdmin() && $this->isLastActiveAdmin($employee)) {
            throw ValidationException::withMessages(['employee' => __('This is the only active admin and can’t be deactivated.')]);
        }

        DB::transaction(function () use ($admin, $employee): void {
            $employee->forceFill([
                'is_active' => false,
                'deactivated_at' => now(),
                'deactivated_by' => $admin->id,
            ])->save();

            $this->endSessions($employee);
            $this->audit->record('user.deactivated', $employee, actor: $admin);
        });
    }

    public function reactivate(User $admin, User $employee): void
    {
        $employee->forceFill([
            'is_active' => true,
            'deactivated_at' => null,
            'deactivated_by' => null,
        ])->save();

        $this->audit->record('user.reactivated', $employee, actor: $admin);
    }

    /**
     * For a lost or replaced phone: their MFA is cleared, they are signed
     * out, and they must set up an authenticator again at next sign-in.
     */
    public function resetMfa(User $admin, User $employee): void
    {
        DB::transaction(function () use ($admin, $employee): void {
            $employee->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();

            $this->endSessions($employee);
            $this->audit->record('auth.mfa_reset', $employee, actor: $admin);
        });
    }

    public function resendInvitation(User $admin, User $employee): void
    {
        if (! $employee->hasPendingInvitation()) {
            throw ValidationException::withMessages(['employee' => __('This person has already accepted their invitation.')]);
        }

        $this->invite->sendInvitation($employee);
        $this->audit->record('user.invitation_resent', $employee, actor: $admin);
    }

    /**
     * Signs the person out everywhere at once.
     */
    private function endSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->getKey())->delete();
    }

    private function isLastActiveAdmin(User $user): bool
    {
        return ! User::query()
            ->where('role_id', Role::Admin)
            ->where('is_active', true)
            ->whereKeyNot($user->getKey())
            ->exists();
    }
}
