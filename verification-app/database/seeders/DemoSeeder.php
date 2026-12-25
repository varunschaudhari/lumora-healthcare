<?php

namespace Database\Seeders;

use App\Actions\Verifications\SaveVerification;
use App\Enums\Role;
use App\Models\Client;
use App\Models\InsuranceCompany;
use App\Models\User;
use App\Models\VerificationRecord;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Obviously fake data for local development and staging: four demo
 * practices, common payers, staff accounts and a few verifications for
 * made-up patients (last names Sample, Example, Placeholder and Demo).
 *
 * Every demo account uses the password "demo-password-123" and has no
 * authenticator yet, so the first sign-in walks through MFA setup.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'demo-password-123';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must never be loaded into production.');
        }

        $practices = collect([
            ['name' => 'Northside Dental (Demo)', 'code' => 'NS', 'city' => 'Sample City', 'state' => 'TX'],
            ['name' => 'Lakeview Smiles (Demo)', 'code' => 'LV', 'city' => 'Sample City', 'state' => 'TX'],
            ['name' => 'Pine Ridge Ortho (Demo)', 'code' => 'PR', 'city' => 'Sample Town', 'state' => 'OK'],
            ['name' => 'Harbor Pediatric Dental (Demo)', 'code' => 'HP', 'city' => 'Sample Port', 'state' => 'LA'],
        ])->mapWithKeys(fn (array $data) => [
            $data['code'] => Client::query()->updateOrCreate(['code' => $data['code']], $data + ['timezone' => 'America/Chicago', 'zip' => '00000']),
        ]);

        $payers = [
            'Delta Dental' => ['Delta Dental of ST', 'Delta Dental PPO'],
            'MetLife' => ['MetLife Dental', 'Metropolitan Life'],
            'Cigna Dental' => ['Cigna'],
            'Guardian' => ['Guardian Dental'],
            'Aetna Dental' => ['Aetna'],
            'United Concordia' => ['UCCI'],
        ];
        foreach ($payers as $name => $aliases) {
            $company = InsuranceCompany::query()->firstOrCreate(['normalized_name' => InsuranceCompany::normalize($name)], ['name' => $name]);
            foreach ($aliases as $alias) {
                $company->aliases()->firstOrCreate(['normalized_alias' => InsuranceCompany::normalize($alias)], ['alias' => $alias]);
            }
        }

        $password = Hash::make(self::PASSWORD);
        $staff = [
            ['Demo Admin', 'demo.admin@example.com', Role::Admin, []],
            ['A. Patel (Demo)', 'a.patel@example.com', Role::Employee, ['NS' => true, 'LV' => false]],
            ['J. Moreno (Demo)', 'j.moreno@example.com', Role::Employee, ['PR' => false, 'HP' => false]],
            ['S. Iyer (Demo)', 's.iyer@example.com', Role::Employee, ['NS' => false, 'HP' => true]],
        ];

        $admin = null;
        foreach ($staff as [$name, $email, $role, $assignments]) {
            $user = User::query()->updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => $password,
                'role_id' => $role,
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
            $admin ??= $user;

            $user->clients()->sync(collect($assignments)->mapWithKeys(fn (bool $canEdit, string $code) => [
                $practices[$code]->id => ['can_edit_completed' => $canEdit, 'assigned_by' => $admin->id, 'assigned_at' => now()],
            ])->all());
        }

        $this->seedVerifications($practices->all());
    }

    /**
     * A handful of verifications in every status, saved the same way the
     * forms save them. Skipped when verifications already exist.
     *
     * @param  array<string, Client>  $practices
     */
    private function seedVerifications(array $practices): void
    {
        if (VerificationRecord::query()->exists()) {
            return;
        }

        $save = app(SaveVerification::class);
        $patel = User::query()->where('email', 'a.patel@example.com')->firstOrFail();
        $moreno = User::query()->where('email', 'j.moreno@example.com')->firstOrFail();
        $payer = fn (string $name): string => InsuranceCompany::query()->where('name', $name)->valueOrFail('id');
        $day = fn (int $daysAgo): string => now((string) config('lumora.report_timezone'))->subDays($daysAgo)->toDateString();

        $base = fn (Client $practice, string $first, string $last, string $dob, string $member, string $company, int $daysAgo): array => [
            'client_id' => $practice->id,
            'form_type' => 'short',
            'patient_first_name' => $first,
            'patient_last_name' => $last,
            'patient_dob' => $dob,
            'relationship_to_subscriber' => 'self',
            'insurance_company_id' => $payer($company),
            'plan_name' => 'Demo PPO',
            'member_id' => $member,
            'group_name' => 'Demo Employer Group',
            'group_number' => 'DEMO-GRP-01',
            'verification_date' => $day($daysAgo),
            'create_new_patient' => true,
        ];

        $first = $save->handle($patel, [
            ...$base($practices['NS'], 'Avery', 'Sample', '1984-02-14', 'DEMO000101', 'Delta Dental', 9),
            'status' => 'completed',
            'eligibility_status' => 'active',
            'effective_date' => now()->startOfYear()->toDateString(),
            'individual_deductible' => '50.00',
            'remaining_individual_deductible' => '50.00',
            'annual_maximum' => '1500.00',
            'remaining_annual_maximum' => '1500.00',
            'reference_number' => 'DEMO-REF-1',
            'rep_name' => 'Demo Representative',
        ]);

        // A re-verification of the same patient a week later: a new record.
        $save->handle($patel, [
            ...$base($practices['NS'], 'Avery', 'Sample', '1984-02-14', 'DEMO000101', 'Delta Dental', 2),
            'patient_id' => $first->patient_id,
            'previous_verification_id' => $first->id,
            'status' => 'completed',
            'eligibility_status' => 'active',
            'annual_maximum' => '1500.00',
            'remaining_annual_maximum' => '1320.00',
        ]);

        $save->handle($patel, [
            ...$base($practices['NS'], 'Jordan', 'Example', '1990-07-01', 'DEMO000202', 'MetLife', 5),
            'status' => 'completed',
            'eligibility_status' => 'terminated',
            'effective_date' => '2024-01-01',
            'termination_date' => now()->subMonth()->toDateString(),
            'remarks' => 'Payer confirmed the policy ended last month.',
        ]);

        $save->handle($patel, [
            ...$base($practices['LV'], 'Riley', 'Placeholder', '2011-11-11', 'DEMO000303', 'Cigna Dental', 1),
            'relationship_to_subscriber' => 'child',
            'subscriber_first_name' => 'Morgan',
            'subscriber_last_name' => 'Placeholder',
            'subscriber_dob' => '1980-05-05',
            'status' => 'failed',
            'failure_reason' => 'payer_unavailable',
            'failure_comment' => 'Phone line closed; try again tomorrow.',
        ]);

        $save->handle($moreno, [
            ...$base($practices['PR'], 'Casey', 'Demo', '2009-03-21', 'DEMO000404', 'Guardian', 0),
            'form_type' => 'full',
            'status' => 'pending',
            'family_deductible' => '150.00',
            'missing_tooth_clause' => 'not_stated',
            'benefits' => [
                'preventive' => ['coverage_percent' => '100.00', 'waiting_period' => 'None'],
                'basic' => ['coverage_percent' => '80.00', 'waiting_period' => '6 months'],
                'orthodontics' => ['coverage_text' => 'Not covered'],
            ],
            'frequency_limits' => [
                ['procedure_key' => 'prophylaxis', 'limit_text' => '2 per calendar year'],
                ['procedure_key' => 'bitewings', 'limit_text' => '1 per calendar year'],
            ],
        ]);

        $save->handle($moreno, [
            'client_id' => $practices['HP']->id,
            'form_type' => 'short',
            'status' => 'draft',
            'patient_first_name' => 'Quinn',
            'patient_last_name' => 'Sample',
            'create_new_patient' => true,
        ]);
    }
}
