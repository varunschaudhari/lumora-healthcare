<?php

namespace Tests\Feature\Search;

use App\Models\Client;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\User;
use App\Services\Crypto\BlindIndex;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Verifications\VerificationTestCase;

/**
 * With 10,000 fake verifications (2,500 patients across three practices),
 * every kind of search, and a filtered and sorted list, answers in under a
 * second. The rows are inserted directly, in bulk, so the set-up is quick.
 */
class SearchPerformanceTest extends VerificationTestCase
{
    private const RECORDS = 10_000;

    private const PATIENTS = 2_500;

    private const LIMIT_SECONDS = 1.0;

    /** @var array<string, string> a known patient's values, for the searches */
    private array $known = [];

    protected function setUp(): void
    {
        parent::setUp();

        $second = Client::factory()->create();
        $third = Client::factory()->create();
        // The employee sees two of the three practices, so the practice scope is part of every query.
        $this->employee->clients()->attach($second->id);
        $this->seedRecords([$this->practice->id, $second->id, $third->id]);
    }

    public function test_10000_records_are_searched_in_under_a_second(): void
    {
        $this->actingAs($this->employee);
        // The first request loads the framework's classes; it isn't what's being measured.
        $this->get(route('search', ['field' => 'patient_name', 'q' => 'Warmup']))->assertOk();

        $searches = [
            'patient name' => ['field' => 'patient_name', 'q' => 'Ma'],
            'first and last name' => ['field' => 'patient_name', 'q' => 'Avery Sample'],
            'patient ID' => ['field' => 'patient_id', 'q' => $this->known['patient_id']],
            'date of birth' => ['field' => 'date_of_birth', 'q' => $this->known['dob']],
            'subscriber name' => ['field' => 'subscriber_name', 'q' => 'Jor'],
            'member ID' => ['field' => 'member_id', 'q' => $this->known['member_id']],
            'insurance company' => ['field' => 'insurance_company', 'q' => 'Payer 1'],
            'group name' => ['field' => 'group_name', 'q' => 'Employer Group 3'],
            'group number' => ['field' => 'group_number', 'q' => 'GRP-01'],
            'verification ID' => ['field' => 'record_number', 'q' => $this->known['record_number']],
            'verification date' => ['field' => 'verification_date', 'q' => $this->known['verification_date']],
            'date of service' => ['field' => 'date_of_service', 'q' => $this->known['date_of_service']],
            'name, filtered and sorted' => ['field' => 'patient_name', 'q' => 'S', 'status' => 'completed', 'from' => '2026-01-01', 'sort' => 'patient', 'direction' => 'asc'],
        ];

        foreach ($searches as $label => $query) {
            $started = microtime(true);
            $response = $this->get(route('search', $query));
            $seconds = microtime(true) - $started;

            $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('searchError', null)->where('results.total', fn (int $total): bool => $total > 0));
            $this->assertLessThan(self::LIMIT_SECONDS, $seconds, sprintf('Searching by %s took %.2f s.', $label, $seconds));
        }

        $started = microtime(true);
        $this->get(route('verifications.index', ['employee' => $this->employee->id, 'sort' => 'patient', 'direction' => 'asc', 'page' => 3]))->assertOk();
        $seconds = microtime(true) - $started;
        $this->assertLessThan(self::LIMIT_SECONDS, $seconds, sprintf('The filtered list took %.2f s.', $seconds));

        $started = microtime(true);
        $this->get(route('patients.show', $this->known['patient']))->assertOk();
        $seconds = microtime(true) - $started;
        $this->assertLessThan(self::LIMIT_SECONDS, $seconds, sprintf('Patient history took %.2f s.', $seconds));
    }

    /**
     * 2,500 patients with a subscriber each, and four verifications per
     * patient, spread over three practices, 20 insurance companies and two
     * years. All names and numbers are made up.
     *
     * @param  list<string>  $practiceIds
     */
    private function seedRecords(array $practiceIds): void
    {
        $firstNames = ['Avery', 'Jordan', 'Riley', 'Morgan', 'Casey', 'Quinn', 'Taylor', 'Mason', 'Maya', 'Sam', 'Alex', 'Drew'];
        $lastNames = ['Sample', 'Example', 'Placeholder', 'Demo', 'Testcase', 'Mockford', 'Fakesley', 'Specimen', 'Dummyton', 'Proto'];
        $payers = InsuranceCompany::factory()->count(20)->sequence(fn ($s) => ['name' => 'Payer '.($s->index + 1).' (Demo)'])->create()->pluck('id')->all();
        $staff = [$this->employee->id, User::factory()->create()->id];
        $now = now()->toDateTimeString();
        $statuses = ['completed', 'completed', 'pending', 'failed'];

        $patients = [];
        $subscribers = [];
        $records = [];
        $written = 0;

        for ($p = 0; $p < self::PATIENTS; $p++) {
            $clientId = $practiceIds[$p % 3];
            $first = $firstNames[$p % count($firstNames)];
            $last = $lastNames[intdiv($p, count($firstNames)) % count($lastNames)];
            $dob = sprintf('%04d-%02d-%02d', 1940 + $p % 70, 1 + $p % 12, 1 + $p % 28);
            $patientId = (string) Str::ulid();
            $subscriberId = (string) Str::ulid();
            $dobEnc = Crypt::encryptString($dob);
            $memberId = sprintf('MBR%07d', $p);
            $memberEnc = Crypt::encryptString($memberId);
            $memberIndex = BlindIndex::hash('member_id', $memberId);

            $patients[] = [
                'id' => $patientId, 'client_id' => $clientId, 'practice_patient_id' => sprintf('PT-%05d', $p),
                'first_name' => $first, 'last_name' => $last, 'dob_enc' => $dobEnc, 'dob_bidx' => Patient::dobIndex($dob),
                'created_at' => $now, 'updated_at' => $now,
            ];
            $subscribers[] = [
                'id' => $subscriberId, 'client_id' => $clientId, 'first_name' => $first, 'last_name' => $last,
                'dob_enc' => $dobEnc, 'dob_bidx' => Patient::dobIndex($dob), 'created_at' => $now, 'updated_at' => $now,
            ];

            for ($v = 0; $v < self::RECORDS / self::PATIENTS; $v++) {
                $n = $written + count($records);
                $status = $statuses[$n % 4];
                $verified = now()->subDays($n % 700)->toDateString();
                $records[] = [
                    'id' => (string) Str::ulid(), 'record_number' => sprintf('VER-%d-%06d', $n % 2 === 0 ? 2025 : 2026, $n + 1),
                    'client_id' => $clientId, 'form_type' => $n % 5 === 0 ? 'full' : 'short',
                    'patient_id' => $patientId, 'subscriber_id' => $subscriberId, 'relationship_to_subscriber' => 'self',
                    'date_of_service' => now()->subDays($n % 700)->addDays(10)->toDateString(),
                    'insurance_company_id' => $payers[$n % 20], 'plan_name' => 'Demo PPO',
                    'member_id_enc' => $memberEnc, 'member_id_bidx' => $memberIndex,
                    'group_name' => 'Employer Group '.($n % 50), 'group_number' => sprintf('GRP-%04d', $n % 500),
                    'verification_date' => $verified, 'status' => $status,
                    'eligibility_status' => $status === 'completed' ? 'active' : null,
                    'failure_reason' => $status === 'failed' ? 'payer_unavailable' : null,
                    'completed_at' => $status === 'completed' ? $now : null,
                    'verified_by' => $staff[$n % 2], 'created_by' => $staff[$n % 2], 'updated_by' => $staff[$n % 2],
                    'lock_version' => 1, 'source' => 'manual', 'created_at' => $now, 'updated_at' => $now,
                ];
            }

            // A patient of a practice the employee can see, to search for by exact values.
            if ($p === 1200) {
                $last = $records[array_key_last($records)];
                $this->known = [
                    'patient' => $patientId,
                    'patient_id' => sprintf('PT-%05d', $p),
                    'dob' => $dob,
                    'member_id' => $memberId,
                    'record_number' => $last['record_number'],
                    'verification_date' => $last['verification_date'],
                    'date_of_service' => $last['date_of_service'],
                ];
            }

            // Written in chunks, so 10,000 rows are never all held in memory.
            if (count($records) >= 1000) {
                DB::table('patients')->insert($patients);
                DB::table('subscribers')->insert($subscribers);
                foreach (array_chunk($records, 500) as $chunk) {
                    DB::table('verification_records')->insert($chunk);
                }
                $written += count($records);
                [$patients, $subscribers, $records] = [[], [], []];
            }
        }

        foreach (['patients' => $patients, 'subscribers' => $subscribers, 'verification_records' => $records] as $table => $rows) {
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }

        $this->assertSame(self::RECORDS, DB::table('verification_records')->count());
    }
}
