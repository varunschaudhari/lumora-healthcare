<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\EmployeeInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * On a new server nobody can sign in yet, so the first admin is invited
 * from the command line (users:invite-admin).
 */
class InviteFirstAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_admin_is_invited_by_email(): void
    {
        Notification::fake();

        $this->artisan('users:invite-admin', ['email' => ' Ops.Lead@Example.com ', 'name' => 'Ops Lead'])
            ->expectsOutputToContain('Invitation sent to ops.lead@example.com')
            ->assertSuccessful();

        $admin = User::query()->where('email', 'ops.lead@example.com')->sole();
        $this->assertSame(Role::Admin, $admin->role_id);
        $this->assertTrue($admin->is_active);
        $this->assertNull($admin->invited_by);
        Notification::assertSentTo($admin, EmployeeInvitation::class);

        $entry = AuditLog::query()->where('action', 'user.invited')->sole();
        $this->assertSame($admin->id, $entry->subject_id);
        $this->assertNull($entry->user_id);
    }

    public function test_it_refuses_when_an_admin_exists_unless_forced(): void
    {
        Notification::fake();
        User::factory()->admin()->create();

        $this->artisan('users:invite-admin', ['email' => 'second@example.com', 'name' => 'Second Admin'])
            ->expectsOutputToContain('An active admin already exists')
            ->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);

        $this->artisan('users:invite-admin', ['email' => 'second@example.com', 'name' => 'Second Admin', '--force' => true])
            ->expectsConfirmation('An active admin already exists. Invite another admin from the command line?', 'yes')
            ->assertSuccessful();
        $this->assertDatabaseHas('users', ['email' => 'second@example.com', 'role_id' => Role::Admin->value]);
    }

    public function test_it_checks_the_email_and_name(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'taken@example.com']);

        $this->artisan('users:invite-admin', ['email' => 'not-an-email', 'name' => 'Someone'])->assertFailed();
        $this->artisan('users:invite-admin', ['email' => 'taken@example.com', 'name' => 'Someone'])->assertFailed();
        $this->artisan('users:invite-admin', ['email' => 'new@example.com', 'name' => ' '])->assertFailed();

        $this->assertSame(1, User::query()->count());
        Notification::assertNothingSent();
    }
}
