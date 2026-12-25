<?php

namespace Tests\Feature\Imports;

use App\Enums\ImportRowStatus;
use App\Models\AuditLog;
use App\Models\ImportRow;
use App\Models\Patient;
use App\Models\VerificationRecord;

/**
 * A row that may be a patient already in the practice is never merged
 * without an admin's decision, and each decision does exactly what it says.
 */
class ImportDuplicatesTest extends ImportTestCase
{
    private Patient $existing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->existing = Patient::factory()->create([
            'client_id' => $this->practice->id,
            'first_name' => 'Avery',
            'last_name' => 'Sample',
            'dob' => '1985-04-12',
            'practice_patient_id' => 'CH-1',
        ]);
    }

    private static function sheet(): string
    {
        return implode("\n", [
            'First Name,Last Name,DOB,Patient ID,Insurance,Member ID,Verification Date,Eligibility',
            // Exactly the existing patient.
            'Avery,Sample,04/12/1985,CH-1,Delta,DEMO-101,12/20/2026,Active',
            // The same person again, later in the sheet.
            'Avery,Sample,04/12/1985,CH-1,Delta,DEMO-101,12/22/2026,Active',
            // Same name, different birth date and no ID: maybe the same person, maybe not.
            'Avery,Sample,09/09/1999,,Delta,DEMO-102,12/21/2026,Active',
            // Someone new.
            'Jordan,Example,1990-07-08,CH-2,Delta,DEMO-103,12/21/2026,Active',
        ])."\n";
    }

    public function test_a_possible_duplicate_is_never_merged_without_a_decision(): void
    {
        $import = $this->uploadAndCheck(self::sheet());

        $this->assertSame([3, 1], [$import->duplicate_rows, $import->valid_rows]);
        $rows = ImportRow::query()->where('import_id', $import->id)->orderBy('row_number')->get();
        $this->assertSame([$this->existing->id], $rows[0]->candidate_patient_ids);
        // The two rows for the same person share one decision.
        $this->assertSame($rows[0]->patient_key, $rows[1]->patient_key);
        $this->assertNotSame($rows[0]->patient_key, $rows[2]->patient_key);

        // Importing is refused until every possible duplicate is decided.
        $this->post(route('settings.imports.start', $import))->assertSessionHasErrors('start');
        $this->assertSame(0, VerificationRecord::query()->count());
        $this->assertSame(1, Patient::query()->count());
    }

    public function test_each_decision_does_exactly_what_it_says(): void
    {
        $import = $this->uploadAndCheck(self::sheet());
        $rows = ImportRow::query()->where('import_id', $import->id)->orderBy('row_number')->get();

        // Linking only to a patient the check offered.
        $stranger = Patient::factory()->create(['client_id' => $this->practice->id]);
        $this->put(route('settings.imports.duplicates', $import), [
            'action' => 'one', 'patient_key' => $rows[0]->patient_key, 'resolution' => 'link_existing', 'patient_id' => $stranger->id,
        ])->assertSessionHasErrors('patient_id');

        $this->put(route('settings.imports.duplicates', $import), [
            'action' => 'one', 'patient_key' => $rows[0]->patient_key, 'resolution' => 'link_existing', 'patient_id' => $this->existing->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->put(route('settings.imports.duplicates', $import), [
            'action' => 'one', 'patient_key' => $rows[2]->patient_key, 'resolution' => 'create_new',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->post(route('settings.imports.start', $import))->assertSessionHasNoErrors()->assertRedirect();

        // Rows 2 and 3 use the existing patient (unchanged); row 4 is a new patient; Jordan is new.
        $byRow = fn (int $number): VerificationRecord => VerificationRecord::query()->findOrFail(ImportRow::query()->where('import_id', $import->id)->where('row_number', $number)->value('verification_id'));
        $this->assertSame($this->existing->id, $byRow(2)->patient_id);
        $this->assertSame($this->existing->id, $byRow(3)->patient_id);
        $this->assertNotSame($this->existing->id, $byRow(4)->patient_id);
        $this->assertSame('1999-09-09', $byRow(4)->patient->dob);
        $this->assertSame(4, VerificationRecord::query()->count());
        $this->assertSame(4, Patient::query()->count()); // existing, stranger, the 1999 Avery, Jordan
        $this->assertSame('1985-04-12', $this->existing->refresh()->dob);
        $this->assertSame(2, AuditLog::query()->where('action', 'import.duplicate_resolved')->count());
    }

    public function test_rows_can_be_left_out(): void
    {
        $import = $this->uploadAndCheck(self::sheet());
        $rows = ImportRow::query()->where('import_id', $import->id)->orderBy('row_number')->get();

        foreach ([$rows[0], $rows[2]] as $row) {
            $this->put(route('settings.imports.duplicates', $import), ['action' => 'one', 'patient_key' => $row->patient_key, 'resolution' => 'skip']);
        }
        $this->post(route('settings.imports.start', $import))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(3, $import->refresh()->skipped_rows);
        $this->assertSame(1, VerificationRecord::query()->count());
        $this->assertSame(ImportRowStatus::Skipped, ImportRow::query()->where('import_id', $import->id)->where('row_number', 2)->sole()->status);
    }

    public function test_exact_matches_can_be_linked_together_and_the_rest_kept_as_new(): void
    {
        $import = $this->uploadAndCheck(self::sheet());

        // Only rows 2 and 3 match the existing patient exactly.
        $this->put(route('settings.imports.duplicates', $import), ['action' => 'link_exact'])->assertSessionHasNoErrors()->assertRedirect();
        $statuses = ImportRow::query()->where('import_id', $import->id)->orderBy('row_number')->pluck('resolution')->map(fn ($r) => $r?->value)->all();
        $this->assertSame(['link_existing', 'link_existing', null, null], $statuses);

        $this->put(route('settings.imports.duplicates', $import), ['action' => 'create_remaining'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('create_new', ImportRow::query()->where('import_id', $import->id)->where('row_number', 4)->sole()->resolution?->value);
        $this->post(route('settings.imports.start', $import))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(4, VerificationRecord::query()->count());
    }

    public function test_the_same_new_person_in_several_rows_becomes_one_patient(): void
    {
        $import = $this->uploadAndCheck(implode("\n", [
            'Patient,DOB,Insurance,Member ID,Verification Date,Eligibility',
            'Riley Placeholder,01/01/2010,Delta,DEMO-201,12/01/2026,Active',
            'Riley Placeholder,01/01/2010,Delta,DEMO-201,12/15/2026,Active',
            'riley placeholder,01/01/2010,Delta,DEMO-201,12/20/2026,Active',
        ])."\n");

        $this->post(route('settings.imports.start', $import))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(3, VerificationRecord::query()->count());
        $this->assertSame(1, VerificationRecord::query()->distinct()->count('patient_id'));
    }
}
