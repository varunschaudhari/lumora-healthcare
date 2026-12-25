<?php

namespace Tests\Feature\Search;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\InsuranceCompany;
use App\Models\User;
use App\Models\VerificationRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Verifications\VerificationTestCase;

/**
 * The universal search: each field finds the right records, never from a
 * practice the user can't see; patients who share a name stay separate;
 * and what was typed is never written to the audit log.
 */
class SearchTest extends VerificationTestCase
{
    private VerificationRecord $target;

    private VerificationRecord $decoy;

    private VerificationRecord $foreign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->payer->forceFill(['name' => 'Sampleton Mutual Dental (Demo)'])->save();
        $otherPayer = InsuranceCompany::factory()->create(['name' => 'Otherwise Benefits (Demo)']);

        // The record each search should find.
        $this->target = $this->createThroughForm($this->shortPayload());

        // Same practice, different values in every searchable field.
        $this->decoy = $this->createThroughForm($this->shortPayload([
            'patient_first_name' => 'Riley',
            'patient_last_name' => 'Othername',
            'practice_patient_id' => 'ZZ-9',
            'patient_dob' => '1990-01-01',
            'subscriber_first_name' => 'Casey',
            'subscriber_last_name' => 'Othername',
            'insurance_company_id' => $otherPayer->id,
            'member_id' => 'OTHER-1',
            'group_name' => 'Different Group',
            'group_number' => 'DG-77',
            'verification_date' => '2026-12-20',
            'date_of_service' => '2027-02-01',
        ]));

        // Another practice, with the target's values in every field.
        $other = Client::factory()->create();
        $this->foreign = $this->createThroughForm(
            $this->shortPayload(['client_id' => $other->id]),
            User::factory()->admin()->create(),
        );
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function searches(): array
    {
        return [
            'first name' => ['patient_name', 'Avery'],
            'start of both names' => ['patient_name', 'ave test'],
            'names in the other order' => ['patient_name', 'Testpatient, Avery'],
            'patient ID' => ['patient_id', 'CH-10'],
            'date of birth, US style' => ['date_of_birth', '04/12/1985'],
            'date of birth, ISO' => ['date_of_birth', '1985-04-12'],
            'subscriber name' => ['subscriber_name', 'Jordan Test'],
            'member ID without spaces or dashes' => ['member_id', 'xzt123456'],
            'member ID as entered' => ['member_id', 'XZT 123-456'],
            'part of the insurance company name' => ['insurance_company', 'pleton mutual'],
            'group name' => ['group_name', 'Sample Emp'],
            'group number' => ['group_number', 'GRP-00'],
            'verification date' => ['verification_date', '12/24/2026'],
            'date of service' => ['date_of_service', '2027-01-15'],
        ];
    }

    #[DataProvider('searches')]
    public function test_each_search_field_finds_the_right_records(string $field, string $term): void
    {
        $this->actingAs($this->employee)->get(route('search', ['field' => $field, 'q' => $term]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('search/index')
                ->where('searchError', null)
                ->has('results.data', 1)
                ->where('results.data.0.id', $this->target->id));
    }

    public function test_the_verification_id_or_its_last_digits_finds_the_record(): void
    {
        $this->actingAs($this->employee);
        $number = $this->target->record_number;

        foreach ([$number, strtolower($number), ltrim(substr($number, -6), '0')] as $term) {
            $this->get(route('search', ['field' => 'record_number', 'q' => $term]))
                ->assertInertia(fn (Assert $page) => $page->has('results.data', 1)->where('results.data.0.id', $this->target->id));
        }

        // The year and the start of the number find both of this practice's records, and not the other practice's.
        $this->get(route('search', ['field' => 'record_number', 'q' => 'VER-2026']))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 2)->where('results.total', 2));
    }

    public function test_an_admin_finds_matches_in_every_practice(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('search', ['field' => 'member_id', 'q' => 'XZT123456']))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 2));
    }

    public function test_same_name_patients_appear_as_separate_rows(): void
    {
        $twin = $this->createThroughForm($this->shortPayload([
            'patient_dob' => '1992-07-08',
            'practice_patient_id' => 'CH-2002',
            'create_new_patient' => true,
        ]));
        $this->assertNotSame($this->target->patient_id, $twin->patient_id);

        $this->actingAs($this->employee)->get(route('search', ['field' => 'patient_name', 'q' => 'Avery Testpatient']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('results.data', 2)
                ->where('results.data', fn ($rows): bool => collect($rows)->pluck('patient.id')->unique()->count() === 2
                    && collect($rows)->pluck('patient.dob')->sort()->values()->all() === ['1985-04-12', '1992-07-08']
                    && collect($rows)->pluck('patient.practicePatientId')->sort()->values()->all() === ['CH-1001', 'CH-2002']));
    }

    public function test_search_terms_are_not_written_to_the_audit_log(): void
    {
        $terms = [
            'patient_name' => 'Testpatient',
            'member_id' => 'XZT 123-456',
            'date_of_birth' => '04/12/1985',
            'subscriber_name' => 'Jordan',
        ];

        $this->actingAs($this->employee);
        foreach ($terms as $field => $term) {
            $this->get(route('search', ['field' => $field, 'q' => $term]))->assertOk();
        }
        $this->get(route('verifications.index', ['q' => 'Testpatient']))->assertOk();

        $searches = AuditLog::query()->where('action', 'search.performed')->get();
        $this->assertCount(5, $searches);
        $this->assertSame(['patient_name', 'member_id', 'date_of_birth', 'subscriber_name', 'quick'], $searches->pluck('meta.field')->all());
        $this->assertSame(1, $searches->first()?->meta['results'] ?? null);

        // Not in the plain-text columns of any audit entry, and not in the search
        // entries' encrypted columns either. (Encrypted text is checked decrypted:
        // a short term can turn up by chance in ciphertext.)
        $raw = json_encode(DB::table('audit_logs')->get(['action', 'subject_type', 'subject_id', 'meta', 'ip_address', 'user_agent']), JSON_THROW_ON_ERROR);
        $decrypted = json_encode($searches->map(fn (AuditLog $log): array => [$log->changes, $log->reason]), JSON_THROW_ON_ERROR);
        foreach (['Testpatient', 'XZT 123-456', 'XZT123456', '04/12/1985', '1985-04-12'] as $term) {
            $this->assertStringNotContainsString($term, $raw);
        }
        foreach (['XZT 123-456', '04/12/1985'] as $term) {
            $this->assertStringNotContainsString($term, $decrypted);
        }
    }

    public function test_a_term_that_cant_be_read_shows_a_message(): void
    {
        $this->actingAs($this->employee);

        $this->get(route('search', ['field' => 'date_of_birth', 'q' => '02/30/1985']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('searchError', 'Enter a date such as 12/24/2026.')->where('results', null));
        $this->get(route('search', ['field' => 'record_number', 'q' => 'ABC']))
            ->assertInertia(fn (Assert $page) => $page->where('searchError', 'Enter a verification ID such as VER-2026-001234, or its last digits.'));

        $this->assertSame(0, AuditLog::query()->where('action', 'search.performed')->count());
    }

    public function test_like_wildcards_are_searched_as_plain_text(): void
    {
        $this->actingAs($this->employee)->get(route('search', ['field' => 'patient_name', 'q' => '%']))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 0));
        $this->get(route('search', ['field' => 'group_number', 'q' => '___']))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 0));
    }

    public function test_filters_narrow_search_results(): void
    {
        $pending = $this->createThroughForm($this->shortPayload([
            'status' => 'pending',
            'eligibility_status' => null,
            'patient_id' => $this->target->patient_id,
            'verification_date' => '2026-11-02',
        ]));
        $colleague = User::factory()->create();
        $colleague->clients()->attach($this->practice->id);
        $byColleague = $this->createThroughForm($this->fullPayload(['patient_id' => $this->target->patient_id]), $colleague);

        $this->actingAs($this->employee);
        $ids = fn (array $filters): array => $this->get(route('search', ['field' => 'patient_name', 'q' => 'Avery', ...$filters]))
            ->viewData('page')['props']['results']['data'];
        $pluck = fn (array $rows): array => collect($rows)->pluck('id')->sort()->values()->all();

        $this->assertSame([$pending->id], $pluck($ids(['status' => 'pending'])));
        $this->assertSame([$byColleague->id], $pluck($ids(['form' => 'full'])));
        $this->assertSame([$byColleague->id], $pluck($ids(['employee' => $colleague->id])));
        $this->assertSame([$pending->id], $pluck($ids(['from' => '2026-11-01', 'to' => '2026-11-30'])));
        $this->assertSame(collect([$this->target->id, $byColleague->id])->sort()->values()->all(), $pluck($ids(['from' => '2026-12-24'])));
        $this->assertSame([], $pluck($ids(['practice' => $this->foreign->client_id])));
    }

    public function test_results_can_be_sorted_and_paged(): void
    {
        $patientId = $this->target->patient_id;
        VerificationRecord::factory()->count(30)->sequence(fn ($sequence) => [
            'client_id' => $this->practice->id,
            'patient_id' => $patientId,
            'verification_date' => now()->subDays($sequence->index + 1)->toDateString(),
        ])->create();

        $this->actingAs($this->employee);
        $page = fn (array $query): array => $this->get(route('search', ['field' => 'patient_name', 'q' => 'Avery', ...$query]))
            ->viewData('page')['props']['results'];

        $first = $page([]);
        $this->assertSame(31, $first['total']);
        $this->assertCount(25, $first['data']);
        $dates = collect($first['data'])->pluck('verificationDate')->all();
        $this->assertSame(collect($dates)->sortDesc()->values()->all(), $dates);

        $second = $page(['page' => 2]);
        $this->assertCount(6, $second['data']);
        $this->assertSame([], array_intersect(collect($first['data'])->pluck('id')->all(), collect($second['data'])->pluck('id')->all()));

        $oldest = $page(['sort' => 'verification_date', 'direction' => 'asc'])['data'][0];
        $this->assertSame(now()->subDays(30)->toDateString(), $oldest['verificationDate']);
    }

    public function test_each_result_offers_the_right_actions(): void
    {
        $this->actingAs($this->employee)->get(route('search', ['field' => 'patient_name', 'q' => 'Riley']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('results.data.0.patient.id', $this->decoy->patient_id)
                ->where('results.data.0.patient.dob', '1990-01-01')
                // Completed: PDF and Print; the employee can't edit Completed records here.
                ->where('results.data.0.canPdf', true)
                ->where('results.data.0.canEdit', false));
    }

    public function test_the_verification_list_has_the_new_filters_and_sorting(): void
    {
        $colleague = User::factory()->create();
        $colleague->clients()->attach($this->practice->id);
        $byColleague = $this->createThroughForm($this->shortPayload([
            'patient_first_name' => 'Aaron',
            'patient_last_name' => 'Aardvark',
            'practice_patient_id' => null,
            'verification_date' => '2026-10-10',
        ]), $colleague);

        $this->actingAs($this->employee);
        $rows = fn (array $query): array => $this->get(route('verifications.index', $query))->viewData('page')['props']['records']['data'];

        $this->assertSame([$byColleague->id], collect($rows(['employee' => $colleague->id]))->pluck('id')->all());
        $this->assertSame([$byColleague->id], collect($rows(['from' => '2026-10-01', 'to' => '2026-10-31']))->pluck('id')->all());
        $this->assertSame('Aaron Aardvark', $rows(['sort' => 'patient', 'direction' => 'asc'])[0]['patient']['name']);
        $this->assertSame($this->decoy->id, $rows(['q' => 'Rile'])[0]['id']);
        $this->assertSame($this->target->id, $rows(['q' => $this->target->record_number])[0]['id']);
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        Auth::logout();

        $this->get(route('search', ['field' => 'patient_name', 'q' => 'Avery']))->assertRedirect(route('login'));
        $this->get(route('patients.show', $this->target->patient_id))->assertRedirect(route('login'));
    }
}
