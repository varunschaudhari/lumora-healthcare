<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\User;
use App\Models\VerificationRecord;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_is_obviously_fake_and_can_be_loaded_twice(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(4, Client::query()->count());
        $this->assertSame(0, Client::query()->where('name', 'not like', '%(Demo)')->count());
        $this->assertSame(6, InsuranceCompany::query()->count());
        $this->assertSame(4, User::query()->count());
        $this->assertSame(0, User::query()->where('email', 'not like', '%@example.com')->count());

        // Verifications for made-up patients, in every status, not duplicated by a second run.
        // Six showing every status, and 120 earlier ones for the dashboard and reports.
        $this->assertSame(128, VerificationRecord::query()->count());
        // The worklist has something in every tab: unassigned requests and a retry.
        $this->assertSame(2, VerificationRecord::query()->where('status', 'pending')->whereNull('assigned_to')->whereNotNull('due_on')->count());
        $this->assertSame(1, VerificationRecord::query()->whereNotNull('retry_on')->count());
        $this->assertSame(
            ['completed', 'draft', 'failed', 'pending'],
            VerificationRecord::query()->distinct()->orderBy('status')->pluck('status')->map(fn ($status) => $status->value)->all(),
        );
        $this->assertSame(0, Patient::query()->whereNotIn('last_name', ['Sample', 'Example', 'Placeholder', 'Demo'])->count());
        $this->assertSame(0, VerificationRecord::query()->get()->filter(fn (VerificationRecord $r) => $r->member_id !== null && ! str_starts_with($r->member_id, 'DEMO'))->count());
    }

    public function test_demo_data_refuses_to_load_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        (new DemoSeeder)->run();
    }
}
