<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_change_their_name_but_not_their_email(): void
    {
        $user = User::factory()->create(['name' => 'Before', 'email' => 'me@example.com']);

        $this->actingAs($user)->patch(route('account.profile.update'), ['name' => 'After', 'email' => 'other@example.com'])
            ->assertRedirect(route('account.profile.edit'));

        $user->refresh();
        $this->assertSame('After', $user->name);
        $this->assertSame('me@example.com', $user->email);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.profile_updated', 'subject_id' => $user->id]);
    }

    public function test_the_security_page_asks_for_the_password_again(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('account.security.edit'))->assertRedirect(route('password.confirm'));

        $this->actingAs($user)->withConfirmedPassword()->get(route('account.security.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('account/security')->where('twoFactorEnabled', true));
    }

    public function test_changing_password_needs_the_current_one_and_is_audited(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('account.password.update'), [
            'current_password' => 'wrong-password',
            'password' => 'a-new-long-password',
            'password_confirmation' => 'a-new-long-password',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($user)->put(route('account.password.update'), [
            'current_password' => 'password',
            'password' => 'a-new-long-password',
            'password_confirmation' => 'a-new-long-password',
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue(Hash::check('a-new-long-password', $user->password));
        $this->assertNotNull($user->password_changed_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_changed', 'subject_id' => $user->id]);
    }

    public function test_the_account_cannot_be_deleted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->delete('/account/profile')->assertStatus(405);
        $this->assertModelExists($user);
    }
}
