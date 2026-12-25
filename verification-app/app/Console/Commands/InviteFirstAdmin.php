<?php

namespace App\Console\Commands;

use App\Actions\Users\InviteEmployee;
use App\Enums\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Creates the first admin on a new server, where nobody can sign in yet to
 * invite them. They get the usual emailed invitation link (48 hours) and set
 * up MFA at their first sign-in. Every later account is invited in the app.
 */
class InviteFirstAdmin extends Command
{
    protected $signature = 'users:invite-admin
        {email : The admin\'s work email address}
        {name : Their full name}
        {--force : Invite even though an active admin exists (for example, when the only admin is locked out)}';

    protected $description = 'Invite the first admin on a new server';

    public function handle(InviteEmployee $invite, AuditLogger $audit): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $name = trim((string) $this->argument('name'));

        $validator = Validator::make(['email' => $email, 'name' => $name], [
            'email' => ['required', 'email:strict', 'max:190', 'unique:users,email'],
            'name' => ['required', 'string', 'max:120'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $adminExists = User::query()->where('role_id', Role::Admin)->where('is_active', true)->exists();
        if ($adminExists && ! $this->option('force')) {
            $this->error('An active admin already exists. Invite more admins from Staff in the app, or use --force if every admin is locked out.');

            return self::FAILURE;
        }
        if ($adminExists && ! $this->confirm('An active admin already exists. Invite another admin from the command line?')) {
            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($email, $name, $audit): User {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                // Unusable until they accept the invitation and choose their own.
                'password' => Str::password(64),
                'role_id' => Role::Admin,
                'is_active' => true,
            ]);

            $audit->record('user.invited', $user, meta: ['role' => Role::Admin->key(), 'source' => 'console']);

            return $user;
        });

        $invite->sendInvitation($user);

        $this->info("Invitation sent to {$email}. The link works for 48 hours.");

        return self::SUCCESS;
    }
}
