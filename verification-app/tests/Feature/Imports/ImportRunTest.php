<?php

namespace Tests\Feature\Imports;

use App\Enums\ImportStatus;
use App\Jobs\RunImportBatch;
use App\Models\AuditLog;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\Patient;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Imports\ImportFiles;
use App\Services\Imports\ImportProcessor;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/**
 * Uploading, resuming and cleaning up: the same file uploaded twice is
 * caught, an interrupted import resumes without duplicate records, raw data
 * goes after 30 days, and only admins can import.
 */
class ImportRunTest extends ImportTestCase
{
    public function test_re_uploading_the_same_file_is_detected(): void
    {
        $this->upload(self::sampleCsv())->assertSessionHasNoErrors()->assertRedirect();

        $this->upload(self::sampleCsv(), 'renamed-copy.csv')
            ->assertSessionHasErrors(['file', 'upload_anyway']);
        $this->assertSame(1, Import::query()->count());
        $this->assertStringContainsString('This exact file was uploaded on Dec 24, 2026 by Admin Person', (string) session('errors')->first('file'));

        // Uploading it anyway is allowed, and recorded.
        $this->upload(self::sampleCsv(), 'renamed-copy.csv', extra: ['upload_anyway' => true])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, Import::query()->count());
        $log = AuditLog::query()->where('action', 'import.uploaded')->latest('id')->first();
        $this->assertTrue($log?->meta['repeat_of_earlier_file'] ?? false);
        // The file name is kept only in the encrypted part of the log.
        $this->assertArrayNotHasKey('original_filename', $log->meta ?? []);
        $this->assertSame('renamed-copy.csv', $log->changes['original_filename']['new'] ?? null);
    }

    public function test_an_interrupted_import_resumes_without_duplicate_records(): void
    {
        config(['lumora.imports.batch_size' => 2]);
        $import = $this->uploadAndCheck(implode("\n", [
            'Patient,DOB,Insurance,Member ID,Verification Date,Eligibility',
            'Alex Sample,01/01/1980,Delta,DEMO-1,12/01/2026,Active',
            'Blair Example,02/02/1981,Delta,DEMO-2,12/02/2026,Active',
            'Cameron Demo,03/03/1982,Delta,DEMO-3,12/03/2026,Active',
            'Drew Placeholder,04/04/1983,Delta,DEMO-4,12/04/2026,Active',
            'Alex Sample,01/01/1980,Delta,DEMO-1,12/05/2026,Active',
            'Emery Sample,05/05/1984,Delta,DEMO-5,12/06/2026,Active',
        ])."\n");

        // Start, but keep the queued batches in our hands.
        Queue::fake();
        $this->post(route('settings.imports.start', $import))->assertSessionHasNoErrors()->assertRedirect();
        Queue::assertPushed(RunImportBatch::class);
        $processor = app(ImportProcessor::class);

        // Batch 1 imports rows 2 and 3.
        $this->assertTrue($processor->importBatch($import));
        $this->assertSame(2, VerificationRecord::query()->count());

        // Batch 2 crashes after its first verification: the whole batch rolls back.
        $crash = true;
        $created = 0;
        VerificationRecord::creating(function () use (&$crash, &$created): void {
            if ($crash && ++$created === 2) {
                throw new RuntimeException('Simulated crash');
            }
        });
        try {
            $processor->importBatch($import);
            $this->fail('The simulated crash should have stopped the batch.');
        } catch (RuntimeException) {
        }
        $crash = false;
        $this->assertSame(2, VerificationRecord::query()->count());
        $this->assertSame(ImportStatus::Importing, $import->refresh()->status);

        // Resume, and even run the batches more than needed.
        $this->post(route('settings.imports.resume', $import))->assertSessionHasNoErrors()->assertRedirect();
        while ($processor->importBatch($import)) {
            // keep going until finished
        }
        $this->assertFalse($processor->importBatch($import));
        (new RunImportBatch($import->id))->handle($processor);

        $import->refresh();
        $this->assertSame(ImportStatus::Completed, $import->status);
        $this->assertSame(6, $import->imported_rows);
        $this->assertSame(6, VerificationRecord::query()->count());
        $this->assertSame(6, ImportRow::query()->where('import_id', $import->id)->distinct()->count('verification_id'));
        // Alex appears twice in the sheet: one patient, two verifications.
        $this->assertSame(5, Patient::query()->count());
        $this->assertSame(6, VerificationRecord::query()->distinct()->count('record_number'));
        $this->assertSame(1, AuditLog::query()->where('action', 'import.resumed')->count());
    }

    public function test_raw_data_is_deleted_30_days_after_an_import_finishes(): void
    {
        $import = $this->uploadAndCheck(self::sampleCsv());
        $this->post(route('settings.imports.start', $import));
        $import->refresh();
        $path = (string) $import->storage_path;
        Storage::disk(ImportFiles::DISK)->assertExists($path);

        $this->travel(29)->days();
        $this->artisan('imports:purge-raw')->assertSuccessful();
        $this->assertNotNull(DB::table('import_rows')->where('import_id', $import->id)->value('raw_data_enc'));

        $this->travel(2)->days();
        $this->artisan('imports:purge-raw')->assertSuccessful();

        $import->refresh();
        $this->assertNotNull($import->raw_purged_at);
        $this->assertNull($import->storage_path);
        Storage::disk(ImportFiles::DISK)->assertMissing($path);
        $this->assertSame(0, DB::table('import_rows')->where('import_id', $import->id)->whereNotNull('raw_data_enc')->count());
        // The counts and the error list stay.
        $this->assertSame([3, 6], [$import->imported_rows, $import->error_rows]);
        $this->assertSame(6, ImportRow::query()->where('import_id', $import->id)->whereNotNull('errors')->count());
    }

    public function test_an_xlsx_workbook_with_several_sheets_dates_and_percentages(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Notes');
        $writer->addRow(Row::fromValues(['This sheet is not the data']));
        $writer->addNewSheetAndMakeItCurrent()->setName('Verifications');
        $writer->addRow(Row::fromValues(['Last Name', 'First Name', 'Birth Date', 'Carrier', 'Subscriber ID', 'Date Verified', 'Eligibility', 'Preventive %', 'Basic %', 'Family Deductible']));
        $writer->addRow(Row::fromValues(['Example', 'Jordan', new DateTimeImmutable('1990-07-08'), 'Delta', 'DEMO-301', new DateTimeImmutable('2026-12-18'), 'Active', 1, 0.8, 150]));
        $writer->close();

        $this->actingAs($this->admin)->post(route('settings.imports.store'), [
            'client_id' => $this->practice->id,
            'form_type' => 'full',
            'file' => new UploadedFile($path, 'history.xlsx', null, null, true),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $import = Import::query()->sole();
        $this->assertSame(['Notes', 'Verifications'], $import->sheets);
        $this->assertNull($import->headers);

        $this->put(route('settings.imports.sheet', $import), ['sheet' => 'Verifications'])->assertSessionHasNoErrors()->assertRedirect();
        $import->refresh();
        $this->assertSame(['patient_last_name', 'patient_first_name', 'patient_dob', 'insurance_company', 'member_id', 'verification_date', 'eligibility_status', 'coverage_preventive', 'coverage_basic', 'family_deductible'], $import->column_mapping);

        $this->put(route('settings.imports.mapping', $import), ['mapping' => $import->column_mapping])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('settings.imports.start', $import))->assertSessionHasNoErrors()->assertRedirect();

        $record = VerificationRecord::query()->sole();
        $this->assertSame(['full', '2026-12-18', '1990-07-08'], [$record->form_type->value, $record->verification_date?->format('Y-m-d'), $record->patient->dob]);
        $this->assertSame('150.00', $record->fullDetails?->family_deductible);
        $coverage = $record->benefits()->pluck('coverage_percent', 'category')->all();
        $this->assertSame('100.00', $coverage['preventive']);
        $this->assertSame('80.00', $coverage['basic']);
    }

    public function test_only_admins_can_import(): void
    {
        $this->actingAs($this->staff);
        $this->get(route('settings.imports.index'))->assertForbidden();
        $this->post(route('settings.imports.store'), ['client_id' => $this->practice->id, 'form_type' => 'short', 'file' => self::file(self::sampleCsv())])->assertForbidden();
        $this->assertSame(0, Import::query()->count());

        $this->actingAs(User::factory()->admin()->create())->get(route('settings.imports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/imports/index'));
    }

    public function test_an_unreadable_file_is_refused(): void
    {
        $this->upload("\x00\x01 not a spreadsheet", 'broken.xlsx')->assertSessionHasErrors('file');
        $this->upload("Name,DOB\n", 'empty.csv')->assertSessionHasNoErrors()->assertRedirect();
        $this->upload('', 'nothing.csv')->assertSessionHasErrors('file');
    }
}
