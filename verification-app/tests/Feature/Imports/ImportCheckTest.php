<?php

namespace Tests\Feature\Imports;

use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Models\AuditLog;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\VerificationRecord;
use App\Models\VerificationStatusHistory;
use App\Services\Imports\RowParser;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The check finds exactly the problems in a sample sheet, and the good rows
 * import with the right values, employee and dates.
 */
class ImportCheckTest extends ImportTestCase
{
    public function test_column_names_suggest_the_app_fields(): void
    {
        $this->assertSame(
            ['patient_name', 'patient_dob', 'practice_patient_id', 'insurance_company', 'member_id', 'group_number', 'verification_date', 'eligibility_status',
                'individual_deductible', 'remaining_individual_deductible', 'annual_maximum', 'status', 'failure_reason', 'employee', 'remarks'],
            RowParser::suggest(str_getcsv(strtok(self::sampleCsv(), "\n")), 'short'),
        );

        // First and last name columns, odd spacing and punctuation, and an unknown column.
        $this->assertSame(
            ['patient_first_name', 'patient_last_name', 'patient_dob', 'group_number', null, null],
            RowParser::suggest(['First Name', ' Last  name ', 'D.O.B', 'Grp No', 'Favourite colour', 'Preventive %'], 'short'),
        );
        // Coverage columns exist only for the full form.
        $this->assertSame('coverage_preventive', RowParser::suggest(['Preventive %'], 'full')[0]);
    }

    public function test_a_sample_file_with_known_errors_produces_exactly_those_errors(): void
    {
        $import = $this->uploadAndCheck(self::sampleCsv());

        $this->assertSame(ImportStatus::Checked, $import->status);
        $this->assertSame([9, 3, 0, 6], [$import->total_rows, $import->valid_rows, $import->duplicate_rows, $import->error_rows]);

        $errors = ImportRow::query()->where('import_id', $import->id)->where('status', ImportRowStatus::Error->value)->orderBy('row_number')->get()
            ->map(fn (ImportRow $row): array => [$row->row_number, array_column($row->errors ?? [], 'message')])->all();
        $this->assertSame([
            [4, ['Patient date of birth isn’t a date the app can read (use a date such as 12/24/2026).']],
            [5, ['Insurance company isn’t one the app knows; match it to a company in the summary.']],
            [6, ['Member ID is missing.']],
            [7, ['Verification date is in the future.']],
            [8, ['Eligibility status is needed for a completed verification.']],
            [9, ['Individual deductible isn’t an amount the app can read.', 'Eligibility status isn’t a value the app knows.']],
        ], $errors);

        // MySQL stores JSON keys re-sorted, so compare each list on its own.
        $this->assertSame(['Ghost Person' => 1], $import->findings['unknown_employees'] ?? null);
        $this->assertSame(['Unknown Mutual' => 1], $import->findings['unknown_payers'] ?? null);
        $this->assertSame([2, 3, 10], ImportRow::query()->where('import_id', $import->id)->where('status', 'valid')->orderBy('row_number')->pluck('row_number')->all());
    }

    public function test_the_error_report_lists_rows_and_problems_without_patient_details(): void
    {
        $import = $this->uploadAndCheck(self::sampleCsv());

        $csv = $this->get(route('settings.imports.errors', $import))->assertOk()->streamedContent();
        $lines = array_map(str_getcsv(...), explode("\n", trim(substr($csv, 3))));

        $this->assertSame(['Row', 'Field', 'Problem'], $lines[0]);
        $this->assertSame(['4', 'Patient date of birth', 'Patient date of birth isn’t a date the app can read (use a date such as 12/24/2026).'], $lines[1]);
        $this->assertCount(8, $lines);
        foreach (['Riley', 'Placeholder', '13/45/1990', 'Unknown Mutual', 'DEMO-'] as $detail) {
            $this->assertStringNotContainsString($detail, $csv);
        }
    }

    public function test_the_good_rows_import_with_the_right_values(): void
    {
        $import = $this->uploadAndCheck(self::sampleCsv());
        $this->post(route('settings.imports.start', $import))->assertSessionHasNoErrors()->assertRedirect();
        $import->refresh();

        $this->assertSame(ImportStatus::Completed, $import->status);
        $this->assertSame(3, $import->imported_rows);
        $records = VerificationRecord::query()->orderBy('verification_date')->get();
        $this->assertCount(3, $records);

        [$avery, $jordan, $blair] = $records->all();
        $this->assertSame(['import', $import->id, 'completed', 'active'], [$avery->source, $avery->import_id, $avery->status->value, $avery->eligibility_status?->value]);
        $this->assertSame(['Avery', 'Sample', '1985-04-12', 'CH-1'], [$avery->patient->first_name, $avery->patient->last_name, $avery->patient->dob, $avery->patient->practice_patient_id]);
        $this->assertSame(['50.00', '0.00', '1500.00'], [$avery->individual_deductible, $avery->remaining_individual_deductible, $avery->annual_maximum]);
        $this->assertSame(['DEMO-001', 'Called the payer', $this->payer->id], [$avery->member_id, $avery->remarks, $avery->insurance_company_id]);
        // Credited to the employee named in the sheet (case doesn't matter), by the alias "Delta" too.
        $this->assertSame($this->staff->id, $avery->verified_by);
        $this->assertSame(['failed', 'payer_unavailable', $this->staff->id, $this->payer->id], [$jordan->status->value, $jordan->failure_reason?->value, $jordan->verified_by, $jordan->insurance_company_id]);
        // No eligibility and no reason: Pending. An unknown employee leaves it blank.
        $this->assertSame(['pending', null, 'DEMO 009'], [$blair->status->value, $blair->verified_by, $blair->member_id]);
        $this->assertSame($this->admin->id, $blair->created_by);

        // The status history is dated to the verification day and credited to the employee, not the importer.
        $history = VerificationStatusHistory::query()->where('verification_id', $jordan->id)->sole();
        $this->assertSame([$this->staff->id, '2026-12-21 18:00:00'], [$history->changed_by, $history->changed_at->utc()->format('Y-m-d H:i:s')]);

        $this->assertSame(1, AuditLog::query()->where('action', 'import.completed')->count());
        $this->assertSame(3, AuditLog::query()->where('action', 'verification.created')->count());
    }

    public function test_an_unknown_insurance_company_can_be_matched_and_is_remembered(): void
    {
        $import = $this->uploadAndCheck(self::sampleCsv());

        $this->put(route('settings.imports.payers', $import), [
            'payers' => [['name' => 'Unknown Mutual', 'insurance_company_id' => $this->payer->id]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $import->refresh();

        // Checked again: Casey's row is now ready.
        $this->assertSame([4, 5], [$import->valid_rows, $import->error_rows]);
        $this->assertSame(ImportRowStatus::Valid, ImportRow::query()->where('import_id', $import->id)->where('row_number', 5)->sole()->status);
        $this->assertTrue($this->payer->aliases()->where('alias', 'Unknown Mutual')->exists());
    }

    public function test_the_page_shows_each_step(): void
    {
        $this->upload(self::sampleCsv())->assertRedirect();
        $import = Import::query()->sole();

        $this->get(route('settings.imports.show', $import))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/imports/show')
                ->where('import.status', 'uploaded')
                ->has('import.headers', 15)
                ->where('import.mapping.0', 'patient_name')
                ->where('mappingProblems', []));

        // A mapping without the required columns is refused with the reasons.
        $this->put(route('settings.imports.mapping', $import), ['mapping' => array_fill(0, 15, null)])
            ->assertSessionHasErrors('mapping');

        $this->put(route('settings.imports.mapping', $import), ['mapping' => $import->column_mapping]);
        $this->get(route('settings.imports.show', $import))
            ->assertInertia(fn (Assert $page) => $page
                ->where('import.status', 'checked')
                ->where('import.counts.errors', 6)
                ->has('errors', 6)
                ->where('errors.0.row', 4));
    }
}
