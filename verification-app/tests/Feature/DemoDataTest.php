<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InsuranceCompany;
use App\Models\User;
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
    }

    public function test_demo_data_refuses_to_load_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        (new DemoSeeder)->run();
    }
}
