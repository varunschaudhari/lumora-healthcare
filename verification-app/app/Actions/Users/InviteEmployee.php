<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\EmployeeInvitation;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * An admin adds a staff member. They get an emailed link, valid for 48 hours,
 * to choose a password; at their first sign-in they must set up MFA.
 */
final class InviteEmployee
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SyncEmployeePractices $syncPractices,
    ) {}

    /**
     * @param  array{name: string, email: string, role: string, practices?: array<int, array{client_id: string, can_edit_completed?: bool}>}  $data
     */
    public function __invoke(User $admin, array $data): User
    {
        $user = DB::transaction(function () use ($admin, $data): User {
            $role = Role::fromKey($data['role']);

            $user = User::create([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                // Unusable until they accept the invitation and choose their own.
                'password' => Str::password(64),
                'role_id' => $role,
                'is_active' => true,
                'invited_by' => $admin->id,
            ]);

            $this->audit->record('user.invited', $user, meta: ['role' => $role->key()], actor: $admin);

            if ($role === Role::Employee) {
                ($this->syncPractices)($user, $data['practices'] ?? [], $admin);
            }

            return $user;
        });

        $this->sendInvitation($user);

        return $user;
    }

    /**
     * (Re)sends the invitation email with a fresh link. Any earlier link stops working.
     */
    public function sendInvitation(User $user): void
    {
        $token = Password::broker('invitations')->createToken($user);

        $user->notify(new EmployeeInvitation($token));
    }
}
