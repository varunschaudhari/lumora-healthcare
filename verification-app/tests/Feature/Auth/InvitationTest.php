<?php

namespace Tests\Feature\Auth;

use App\Models\Client;
use App\Models\User;
use App\Notifications\EmployeeInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Admins invite staff; the invitation link sets a password once, within 48 hours.
 */
class InvitationTest extends TestCase
{
    use RefreshDatabase;

    private function invite(User $admin, array $overrides = []): User
    {
        $this->actingAs($admin)->post(route('employees.store'), $overrides + [
            'name' => 'Sam Example',
            'email' => 'Sam.Example@Example.com',
            'role' => 'employee',
            'practices' => [],
        ])->assertSessionHasNoErrors();

        // The invitation link is used by the invited person, who isn't signed in.
        Auth::guard('web')->logout();

        return User::query()->where('email', 'sam.example@example.com')->sole();
    }

    private function sentToken(User $user): string
    {
        $token = null;
        Notification::assertSentTo($user, EmployeeInvitation::class, function (EmployeeInvitation $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        return $token;
    }

    public function test_an_admin_can_invite_an_employee_with_practice_access(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $practice = Client::factory()->create();

        $user = $this->invite($admin, [
            'practices' => [['client_id' => $practice->id, 'can_edit_completed' => true]],
        ]);

        $this->assertTrue($user->hasPendingInvitation());
        $this->assertFalse($user->isAdmin());
        $this->assertSame($admin->id, $user->invited_by);
        $this->assertDatabaseHas('client_user', ['user_id' => $user->id, 'client_id' => $practice->id, 'can_edit_completed' => true, 'assigned_by' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.invited', 'subject_id' => $user->id, 'user_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.practice_assigned', 'subject_id' => $user->id, 'client_id' => $practice->id]);
        Notification::assertSentTo($user, EmployeeInvitation::class);
    }

    public function test_employees_cannot_invite_anyone(): void
    {
        $employee = User::factory()->create();

        $this->actingAs($employee)->post(route('employees.store'), [
            'name' => 'X', 'email' => 'x@example.com', 'role' => 'admin',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_an_email_address_can_only_have_one_account(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($admin)->post(route('employees.store'), [
            'name' => 'Dup', 'email' => 'TAKEN@example.com', 'role' => 'employee',
        ])->assertSessionHasErrors('email');
    }

    public function test_the_invitation_link_sets_a_password_once(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $user = $this->invite($admin);
        $token = $this->sentToken($user);

        $this->get(route('invitation.show', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/accept-invitation')->where('valid', true));

        $this->post(route('invitation.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'my-long-new-password',
            'password_confirmation' => 'my-long-new-password',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertFalse($user->hasPendingInvitation());
        $this->assertTrue(Hash::check('my-long-new-password', $user->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.invitation_accepted', 'subject_id' => $user->id]);

        // The same link can't be used again.
        $this->post(route('invitation.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'another-long-password',
            'password_confirmation' => 'another-long-password',
        ])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('my-long-new-password', $user->fresh()->password));
    }

    public function test_passwords_must_be_at_least_12_characters(): void
    {
        Notification::fake();
        $user = $this->invite(User::factory()->admin()->create());

        $this->post(route('invitation.store'), [
            'token' => $this->sentToken($user),
            'email' => $user->email,
            'password' => 'short-pass',
            'password_confirmation' => 'short-pass',
        ])->assertSessionHasErrors('password');
    }

    public function test_invitation_links_expire_after_48_hours(): void
    {
        Notification::fake();
        $user = $this->invite(User::factory()->admin()->create());
        $token = $this->sentToken($user);

        $this->travel(49)->hours();

        $this->get(route('invitation.show', ['token' => $token, 'email' => $user->email]))
            ->assertInertia(fn (Assert $page) => $page->where('valid', false)->where('email', null));
        $this->post(route('invitation.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'my-long-new-password',
            'password_confirmation' => 'my-long-new-password',
        ])->assertSessionHasErrors('email');
    }

    public function test_a_resent_invitation_replaces_the_old_link(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $user = $this->invite($admin);
        $oldToken = $this->sentToken($user);

        Notification::fake();
        $this->actingAs($admin)->post(route('employees.resend-invitation', $user))->assertSessionHasNoErrors();
        Auth::guard('web')->logout();
        $newToken = $this->sentToken($user);

        $this->assertNotSame($oldToken, $newToken);
        $this->get(route('invitation.show', ['token' => $oldToken, 'email' => $user->email]))
            ->assertInertia(fn (Assert $page) => $page->where('valid', false));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.invitation_resent', 'subject_id' => $user->id]);
    }

    public function test_a_password_reset_link_cannot_be_used_as_an_invitation(): void
    {
        Notification::fake();
        $user = $this->invite(User::factory()->admin()->create());
        $resetToken = app('auth.password')->broker('users')->createToken($user);

        $this->get(route('invitation.show', ['token' => $resetToken, 'email' => $user->email]))
            ->assertInertia(fn (Assert $page) => $page->where('valid', false));
    }
}
