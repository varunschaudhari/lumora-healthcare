<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PracticeSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function valid(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Riverbend Dental (Demo)',
            'code' => 'rb',
            'state' => 'tx',
            'zip' => '77001',
            'timezone' => 'America/Chicago',
        ];
    }

    public function test_an_admin_can_add_a_practice_and_it_is_audited(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('settings.practices.store'), $this->valid())
            ->assertRedirect(route('settings.practices.index'));

        $client = Client::query()->where('code', 'RB')->sole();
        $this->assertSame('TX', $client->state);
        $this->assertDatabaseHas('audit_logs', ['action' => 'client.created', 'client_id' => $client->id, 'user_id' => $admin->id]);
    }

    public function test_practice_codes_are_unique_and_validated(): void
    {
        $admin = User::factory()->admin()->create();
        Client::factory()->create(['code' => 'RB']);

        $this->actingAs($admin)->post(route('settings.practices.store'), $this->valid(['code' => 'rb']))->assertSessionHasErrors('code');
        $this->actingAs($admin)->post(route('settings.practices.store'), $this->valid(['code' => '1X']))->assertSessionHasErrors('code');
        $this->actingAs($admin)->post(route('settings.practices.store'), $this->valid(['code' => 'ZZ', 'zip' => '123']))->assertSessionHasErrors('zip');
        $this->actingAs($admin)->post(route('settings.practices.store'), $this->valid(['code' => 'ZZ', 'timezone' => 'Europe/London']))->assertSessionHasErrors('timezone');
    }

    public function test_edits_record_what_changed(): void
    {
        $admin = User::factory()->admin()->create();
        $client = Client::factory()->create(['name' => 'Old (Demo)', 'code' => 'OD']);

        $this->actingAs($admin)->put(route('settings.practices.update', $client), $this->valid(['name' => 'New (Demo)', 'code' => 'OD']))
            ->assertSessionHasNoErrors();

        $log = AuditLog::query()->where('action', 'client.updated')->sole();
        $this->assertSame(['old' => 'Old (Demo)', 'new' => 'New (Demo)'], $log->changes['name']);
    }

    public function test_practices_are_deactivated_not_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $client = Client::factory()->create();

        $this->actingAs($admin)->post(route('settings.practices.deactivate', $client));
        $this->assertFalse($client->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'client.deactivated', 'client_id' => $client->id]);

        $this->actingAs($admin)->post(route('settings.practices.reactivate', $client));
        $this->assertTrue($client->fresh()->is_active);

        $this->actingAs($admin)->delete('/settings/practices/'.$client->id)->assertStatus(405);
    }
}
