<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\InsuranceCompany;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InsuranceCompanySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_add_a_payer_with_aliases(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('settings.insurance-companies.store'), [
            'name' => 'Delta Dental',
            'default_payer_id' => 'DEMO1',
            'aliases_text' => "Delta Dental of ST\n  delta dental of st  \n\nDelta Dental PPO",
        ])->assertRedirect(route('settings.insurance-companies.index'));

        $company = InsuranceCompany::query()->sole();
        $this->assertSame('delta dental', $company->normalized_name);
        // Blank lines and repeats (ignoring case and spaces) are dropped.
        $this->assertEqualsCanonicalizing(['Delta Dental of ST', 'Delta Dental PPO'], $company->aliases()->pluck('alias')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'insurance_company.created', 'subject_id' => $company->id]);
    }

    public function test_the_same_payer_cannot_be_added_twice_under_a_different_spelling(): void
    {
        $admin = User::factory()->admin()->create();
        $existing = InsuranceCompany::factory()->create(['name' => 'Delta Dental, Inc.']);
        $existing->aliases()->create(['alias' => 'DDPA']);

        $this->actingAs($admin)->post(route('settings.insurance-companies.store'), ['name' => 'delta  dental inc'])
            ->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('settings.insurance-companies.store'), ['name' => 'ddpa'])
            ->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('settings.insurance-companies.store'), ['name' => 'Other Plan', 'aliases_text' => 'DDPA'])
            ->assertSessionHasErrors('aliases.0');
    }

    public function test_alias_changes_are_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $company = InsuranceCompany::factory()->create(['name' => 'MetLife']);
        $company->aliases()->create(['alias' => 'MetLife Dental']);

        $this->actingAs($admin)->put(route('settings.insurance-companies.update', $company), [
            'name' => 'MetLife',
            'aliases_text' => "MetLife Dental\nMetropolitan Life",
        ])->assertSessionHasNoErrors();

        $log = AuditLog::query()->where('action', 'insurance_company.updated')->sole();
        $this->assertSame(['MetLife Dental'], $log->changes['aliases']['old']);
        $this->assertSame(['MetLife Dental', 'Metropolitan Life'], $log->changes['aliases']['new']);
    }

    public function test_websites_must_use_https(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('settings.insurance-companies.store'), ['name' => 'Guardian', 'website' => 'http://example.com'])
            ->assertSessionHasErrors('website');
    }
}
