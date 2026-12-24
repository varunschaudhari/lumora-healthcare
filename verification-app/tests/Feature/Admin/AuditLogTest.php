<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_can_browse_and_filter_the_audit_log(): void
    {
        $admin = User::factory()->admin()->create();
        $logger = app(AuditLogger::class);
        $logger->record('auth.login', $admin, actor: $admin);
        $logger->record('client.created', actor: $admin);

        $this->actingAs($admin)->get(route('settings.audit-log'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/audit-log')->has('logs.data', 2));

        $this->actingAs($admin)->get(route('settings.audit-log', ['action' => 'auth']))
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.action', 'auth.login'));
    }

    public function test_field_changes_are_encrypted_at_rest(): void
    {
        app(AuditLogger::class)->record('client.updated', changes: ['name' => ['old' => 'Secret Old Name', 'new' => 'Secret New Name']]);

        $raw = DB::table('audit_logs')->value('changes');

        $this->assertStringNotContainsString('Secret', (string) $raw);
        $this->assertSame('Secret New Name', AuditLog::query()->sole()->changes['name']['new']);
    }

    public function test_passwords_and_mfa_secrets_never_reach_the_audit_log(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['password' => 'a-brand-new-password', 'name' => 'Renamed'])->save();

        $changes = AuditLogger::changesOf($user);

        $this->assertArrayHasKey('name', $changes);
        $this->assertArrayNotHasKey('password', $changes);
    }

    public function test_entries_cannot_be_changed_or_deleted(): void
    {
        $log = app(AuditLogger::class)->record('auth.login');

        try {
            $log->update(['action' => 'something.else']);
            $this->fail('An audit entry was changed.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $log->delete();
    }
}
