<?php

namespace Tests\Feature\Admin;

use App\Actions\Users\ManageEmployee;
use App\Enums\Role;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Admins manage staff accounts. Every change is audited, and Lumora can't
 * lock itself out of its own admin accounts.
 */
class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    private function fakeSession(User $user): void
    {
        DB::table('sessions')->insert([
            'id' => 'session-'.$user->id,
            'user_id' => $user->id,
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);
    }

    public function test_admins_see_the_staff_list(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->count(2)->create();

        $this->actingAs($admin)->get(route('employees.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('employees/index')->has('employees', 3));
    }

    public function test_employees_cannot_open_the_admin_areas(): void
    {
        $employee = User::factory()->create();
        $other = User::factory()->create();
        $practice = Client::factory()->create();

        $this->actingAs($employee)->get(route('employees.index'))->assertForbidden();
        $this->actingAs($employee)->get(route('employees.edit', $other))->assertForbidden();
        $this->actingAs($employee)->put(route('employees.update', $other), ['name' => 'x', 'role' => 'admin'])->assertForbidden();
        $this->actingAs($employee)->get(route('settings.practices.index'))->assertForbidden();
        $this->actingAs($employee)->get(route('settings.practices.edit', $practice))->assertForbidden();
        $this->actingAs($employee)->get(route('settings.insurance-companies.index'))->assertForbidden();
        $this->actingAs($employee)->get(route('settings.audit-log'))->assertForbidden();
        $this->actingAs($employee)->get(route('settings.security'))->assertForbidden();
    }

    public function test_changing_role_and_practice_access_is_audited_and_ends_sessions(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->create(['name' => 'Old Name']);
        [$a, $b] = Client::factory()->count(2)->create();
        $employee->clients()->attach($a->id, ['can_edit_completed' => false]);
        $this->fakeSession($employee);

        // Same role: practice access changes, sessions stay.
        $this->actingAs($admin)->put(route('employees.update', $employee), [
            'name' => 'New Name',
            'role' => 'employee',
            'practices' => [
                ['client_id' => $a->id, 'can_edit_completed' => true],
                ['client_id' => $b->id, 'can_edit_completed' => false],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame('New Name', $employee->fresh()->name);
        $this->assertDatabaseHas('client_user', ['user_id' => $employee->id, 'client_id' => $a->id, 'can_edit_completed' => true]);
        $this->assertDatabaseHas('client_user', ['user_id' => $employee->id, 'client_id' => $b->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.updated', 'subject_id' => $employee->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.practice_access_changed', 'client_id' => $a->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.practice_assigned', 'client_id' => $b->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $employee->id]);

        // New role: signed out everywhere, practice rows cleared (admins see all).
        $this->actingAs($admin)->put(route('employees.update', $employee), [
            'name' => 'New Name',
            'role' => 'admin',
        ])->assertSessionHasNoErrors();

        $this->assertSame(Role::Admin, $employee->fresh()->role_id);
        $this->assertDatabaseMissing('sessions', ['user_id' => $employee->id]);
        $this->assertDatabaseCount('client_user', 0);
    }

    public function test_email_addresses_cannot_be_changed(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->create();

        $this->actingAs($admin)->put(route('employees.update', $employee), [
            'name' => $employee->name, 'role' => 'employee', 'email' => 'new@example.com',
        ])->assertSessionHasErrors('email');
    }

    public function test_deactivating_signs_the_person_out_and_is_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->create();
        $this->fakeSession($employee);

        $this->actingAs($admin)->post(route('employees.deactivate', $employee))->assertSessionHasNoErrors();

        $employee->refresh();
        $this->assertFalse($employee->is_active);
        $this->assertSame($admin->id, $employee->deactivated_by);
        $this->assertDatabaseMissing('sessions', ['user_id' => $employee->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.deactivated', 'subject_id' => $employee->id]);

        $this->actingAs($admin)->post(route('employees.reactivate', $employee));
        $this->assertTrue($employee->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.reactivated', 'subject_id' => $employee->id]);
    }

    public function test_admins_cannot_deactivate_themselves_or_change_their_own_role(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('employees.deactivate', $admin))->assertSessionHasErrors('employee');
        $this->actingAs($admin)->put(route('employees.update', $admin), ['name' => $admin->name, 'role' => 'employee'])->assertSessionHasErrors('role');

        $this->assertTrue($admin->fresh()->is_active);
        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_the_last_active_admin_cannot_be_demoted_or_deactivated(): void
    {
        // Over the web this can't happen (the acting admin is a second active
        // admin), so the guard is tested on the action itself.
        $manage = app(ManageEmployee::class);
        $actor = User::factory()->admin()->deactivated()->create();
        $lastAdmin = User::factory()->admin()->create();

        try {
            $manage->update($actor, $lastAdmin, ['name' => $lastAdmin->name, 'role' => 'employee']);
            $this->fail('The last active admin was demoted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('role', $e->errors());
        }

        try {
            $manage->deactivate($actor, $lastAdmin);
            $this->fail('The last active admin was deactivated.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('employee', $e->errors());
        }

        $this->assertTrue($lastAdmin->fresh()->isAdmin());
        $this->assertTrue($lastAdmin->fresh()->is_active);
    }

    public function test_one_admin_can_demote_another_while_an_admin_remains(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('employees.update', $target), ['name' => $target->name, 'role' => 'employee'])->assertSessionHasNoErrors();

        $this->assertFalse($target->fresh()->isAdmin());
        $this->assertSame(1, User::query()->where('role_id', Role::Admin)->where('is_active', true)->count());
    }

    public function test_resetting_mfa_clears_it_and_signs_the_person_out(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->create();
        $this->fakeSession($employee);

        $this->actingAs($admin)->post(route('employees.reset-mfa', $employee))->assertSessionHasNoErrors();

        $employee->refresh();
        $this->assertFalse($employee->hasConfirmedTwoFactor());
        $this->assertNull($employee->two_factor_secret);
        $this->assertDatabaseMissing('sessions', ['user_id' => $employee->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.mfa_reset', 'subject_id' => $employee->id, 'user_id' => $admin->id]);
    }
}
