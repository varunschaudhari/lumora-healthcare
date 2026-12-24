<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Client;
use App\Models\InsuranceCompany;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Obviously fake data for local development and staging: four demo
 * practices, common payers, and staff accounts.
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
    }
}
