<?php

namespace Tests\Feature\Access;

use App\Models\Client;
use App\Models\Concerns\BelongsToClient;
use App\Models\User;
use App\Services\Access\ClientAccess;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Employees see only the practices assigned to them; admins see all. A
 * practice you can't see is "not found".
 */
class PracticeAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_employees_see_only_their_assigned_practices(): void
    {
        [$mine, $other] = Client::factory()->count(2)->create();
        $employee = User::factory()->create();
        $employee->clients()->attach($mine->id);

        $this->actingAs($employee)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('practices', 1)
                ->where('practices.0.id', $mine->id)
                ->where('counts.practices', 1)
                ->where('counts.activeEmployees', null)
                ->where('securityNotices', null));
    }

    public function test_another_practice_returns_not_found(): void
    {
        [$mine, $other] = Client::factory()->count(2)->create();
        $employee = User::factory()->create();
        $employee->clients()->attach($mine->id);

        $this->actingAs($employee)->get(route('dashboard', ['practice' => $other->id]))->assertNotFound();
        $this->actingAs($employee)->get(route('dashboard', ['practice' => 'not-a-real-id']))->assertNotFound();
        $this->actingAs($employee)->get(route('dashboard', ['practice' => $mine->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('selectedPractice.id', $mine->id));
    }

    public function test_admins_see_every_practice(): void
    {
        Client::factory()->count(3)->create();
        $inactive = Client::factory()->inactive()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->has('practices', 3)->where('counts.activeEmployees', 1));
        $this->actingAs($admin)->get(route('dashboard', ['practice' => $inactive->id]))->assertOk();
    }

    public function test_edit_completed_permission_is_per_practice(): void
    {
        [$a, $b] = Client::factory()->count(2)->create();
        $employee = User::factory()->create();
        $employee->clients()->attach($a->id, ['can_edit_completed' => true]);
        $employee->clients()->attach($b->id, ['can_edit_completed' => false]);
        $access = app(ClientAccess::class);

        $this->assertTrue($access->canEditCompleted($employee, $a));
        $this->assertFalse($access->canEditCompleted($employee, $b));
        $this->assertTrue($access->canEditCompleted(User::factory()->admin()->create(), $b));
    }

    public function test_practice_owned_records_are_filtered_by_assignment(): void
    {
        // A stand-in for the Phase 2 tables that will use BelongsToClient.
        Schema::create('test_practice_records', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('client_id');
            $table->timestamps();
        });
        $model = new class extends Model
        {
            use BelongsToClient, HasUlids;

            protected $table = 'test_practice_records';

            protected $guarded = [];
        };

        [$mine, $other] = Client::factory()->count(2)->create();
        $model::query()->create(['client_id' => $mine->id]);
        $model::query()->create(['client_id' => $other->id]);
        $employee = User::factory()->create();
        $employee->clients()->attach($mine->id);

        Auth::login($employee);
        $this->assertSame([$mine->id], $model::query()->pluck('client_id')->all());

        Auth::login(User::factory()->admin()->create());
        $this->assertSame(2, $model::query()->count());

        // No signed-in user outside a web request (e.g. a queued job): not filtered.
        Auth::logout();
        $this->assertSame(2, $model::query()->count());
    }
}
