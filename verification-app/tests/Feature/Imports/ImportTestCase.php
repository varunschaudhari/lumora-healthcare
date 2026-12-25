<?php

namespace Tests\Feature\Imports;

use App\Models\Client;
use App\Models\Import;
use App\Models\InsuranceCompany;
use App\Models\User;
use App\Services\Imports\ImportFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Shared set-up for the import tests: a practice, an admin, a staff member
 * named in the sheets, and an insurance company with another name. Every
 * name and number is made up. Today is 24 December 2026 (US Central).
 */
abstract class ImportTestCase extends TestCase
{
    use RefreshDatabase;

    protected Client $practice;

    protected User $admin;

    protected User $staff;

    protected InsuranceCompany $payer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-24 15:00:00', 'America/Chicago'));
        Storage::fake(ImportFiles::DISK);

        $this->practice = Client::factory()->create(['name' => 'Import Practice (Demo)']);
        $this->admin = User::factory()->admin()->create(['name' => 'Admin Person']);
        $this->staff = User::factory()->create(['name' => 'Employee One']);
        $this->staff->clients()->attach($this->practice->id);
        $this->payer = InsuranceCompany::factory()->create(['name' => 'Delta Dental (Demo)']);
        $this->payer->aliases()->create(['alias' => 'Delta', 'normalized_alias' => InsuranceCompany::normalize('Delta')]);
    }

    /**
     * The sample sheet: nine rows, three good and six with known problems.
     */
    protected static function sampleCsv(): string
    {
        return implode("\n", [
            'Patient Name,DOB,Patient ID,Insurance,Member ID,Group #,Verification Date,Eligibility,Deductible,Remaining Deductible,Annual Max,Status,Reason,Verified By,Notes',
            '"Sample, Avery",04/12/1985,CH-1,Delta Dental (Demo),DEMO-001,G1,12/20/2026,Active,$50.00,$0.00,"$1,500.00",,,Employee One,Called the payer',
            'Jordan Example,1990-07-08,CH-2,Delta,DEMO-002,G1,12/21/2026,,,,,Failed,Insurance company unavailable,employee one,',
            'Riley Placeholder,13/45/1990,CH-3,Delta Dental (Demo),DEMO-003,G1,12/21/2026,Active,,,,,,,',
            'Casey Demo,02/02/2002,CH-4,Unknown Mutual,DEMO-004,G1,12/22/2026,Active,,,,,,,',
            'Quinn Sample,03/03/2003,CH-5,Delta Dental (Demo),,G1,12/22/2026,Active,,,,,,,',
            'Morgan Demo,04/04/2004,CH-6,Delta Dental (Demo),DEMO-006,G1,12/30/2026,Active,,,,,,,',
            'Taylor Sample,05/05/2005,CH-7,Delta Dental (Demo),DEMO-007,G1,12/22/2026,,,,,Completed,,,',
            'Drew Example,06/06/2006,CH-8,Delta Dental (Demo),DEMO-008,G1,12/22/2026,Maybe,abc,,,,,,',
            'Blair Demo,07/07/2007,CH-9,Delta Dental (Demo),DEMO 009,G1,12/23/2026,,,,,,,Ghost Person,',
        ])."\n";
    }

    protected static function file(string $contents, string $name = 'verifications.csv'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, null, null, true);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function upload(string $contents, string $name = 'verifications.csv', string $form = 'short', array $extra = []): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('settings.imports.store'), [
            'client_id' => $this->practice->id,
            'form_type' => $form,
            'file' => self::file($contents, $name),
            ...$extra,
        ]);
    }

    /**
     * Uploads, confirms the suggested mapping and checks the rows (jobs run straight away in tests).
     */
    protected function uploadAndCheck(string $contents, string $name = 'verifications.csv', string $form = 'short'): Import
    {
        $this->upload($contents, $name, $form)->assertSessionHasNoErrors()->assertRedirect();
        $import = Import::query()->latest()->firstOrFail();

        $this->put(route('settings.imports.mapping', $import), ['mapping' => $import->column_mapping])->assertSessionHasNoErrors()->assertRedirect();

        return $import->refresh();
    }
}
