<?php

namespace Tests\Feature\Imports;

use App\Enums\ImportKind;
use App\Enums\ImportRowStatus;
use App\Enums\VerificationStatus;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\Patient;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Imports\ImportProcessor;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Importing a practice's appointment schedule (Phase 9): each appointment
 * becomes a Pending verification, unassigned on the worklist and due before
 * the appointment. Today is Thursday 24 December 2026 (US Central); working
 * days are Monday to Saturday, due 2 working days before.
 */
class ScheduleImportTest extends ImportTestCase
{
    /**
     * Six appointments: three good (one without insurance), one without a
     * birth date, one in the past, one with an insurance company the app
     * doesn't know.
     */
    private static function scheduleCsv(): string
    {
        return implode("\n", [
            'Patient,Birth Date,Chart #,Appt Date,Carrier,Subscriber ID,Group #,Notes',
            '"Sample, Avery",04/12/1985,CH-1,12/30/2026,Delta Dental (Demo),DEMO-001,G1,New patient',
            'Jordan Example,1990-07-08,CH-2,01/04/2027,Delta,DEMO-002,G1,',
            'Riley Placeholder,,CH-3,12/31/2026,Delta,DEMO-003,G1,',
            'Casey Demo,02/02/2002,CH-4,12/20/2026,Delta,DEMO-004,G1,',
            'Quinn Sample,03/03/2003,CH-5,12/30/2026,,,,',
            'Morgan Demo,04/04/2004,CH-6,12/30/2026,Unknown Mutual,DEMO-006,,',
        ])."\n";
    }

    private function uploadSchedule(string $contents, ?User $as = null, ?Client $practice = null, bool $again = false): TestResponse
    {
        return $this->actingAs($as ?? $this->staff)->post(route('schedules.store'), [
            'client_id' => ($practice ?? $this->practice)->id,
            'form_type' => 'short',
            'file' => self::file($contents, 'schedule.csv'),
            'upload_anyway' => $again,
        ]);
    }

    private function checkedSchedule(string $contents, ?User $as = null): Import
    {
        $this->uploadSchedule($contents, $as)->assertSessionHasNoErrors()->assertRedirect();
        // The clock is frozen, so pick the schedule by kind rather than by time.
        $import = Import::query()->where('kind', ImportKind::Schedule->value)->latest()->firstOrFail();
        $this->put(route('schedules.mapping', $import), ['mapping' => $import->column_mapping])->assertSessionHasNoErrors();

        return $import->refresh();
    }

    public function test_staff_import_a_schedule_and_each_appointment_becomes_a_pending_verification(): void
    {
        $import = $this->checkedSchedule(self::scheduleCsv());

        $this->assertSame(ImportKind::Schedule, $import->kind);
        $this->assertSame(
            ['patient_name', 'patient_dob', 'practice_patient_id', 'date_of_service', 'insurance_company', 'member_id', 'group_number', 'remarks'],
            $import->column_mapping,
        );
        $this->assertSame(3, $import->valid_rows);
        $this->assertSame(3, $import->error_rows);
        $errors = ImportRow::query()->where('import_id', $import->id)->where('status', 'error')->orderBy('row_number')->get()
            ->map(fn (ImportRow $row) => [$row->row_number, array_column($row->errors ?? [], 'message')])->all();
        $this->assertSame([
            [4, ['Patient date of birth is missing.']],
            [5, ['Date of service is in the past.']],
            [7, ['Insurance company isn’t one the app knows; match it to a company in the summary.']],
        ], array_map(fn ($e) => [$e[0], array_map(fn ($m) => rtrim($m, '.').'.', $e[1])], $errors));

        $this->post(route('schedules.start', $import))->assertSessionHasNoErrors();
        $import->refresh();
        $this->assertSame(3, $import->imported_rows);

        $records = VerificationRecord::query()->where('import_id', $import->id)->with('patient')->get()->keyBy(fn ($r) => $r->patient->first_name);
        $avery = $records['Avery'];
        $this->assertSame(VerificationStatus::Pending, $avery->status);
        $this->assertSame('2026-12-30', $avery->date_of_service?->format('Y-m-d'));
        // Two working days before the appointment.
        $this->assertSame('2026-12-28', $avery->due_on?->format('Y-m-d'));
        $this->assertNull($avery->assigned_to);
        $this->assertNull($avery->verified_by);
        $this->assertNull($avery->verification_date);
        $this->assertSame('import', $avery->source);
        $this->assertSame($this->payer->id, $avery->insurance_company_id);
        $this->assertSame('DEMO-001', $avery->member_id);
        $this->assertSame('New patient', $avery->remarks);
        $this->assertSame($this->staff->id, $avery->created_by);

        // Insurance can be filled in later.
        $quinn = $records['Quinn'];
        $this->assertNull($quinn->insurance_company_id);
        $this->assertNull($quinn->member_id);

        // They wait on the worklist, unassigned.
        $this->actingAs($this->staff)->get(route('worklist', ['tab' => 'unassigned']))
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 3)->where('summary.unassigned', 3));

        $this->assertSame(1, AuditLog::query()->where('action', 'import.completed')->where('meta->already_requested', 0)->count());
    }

    public function test_an_appointment_that_already_has_a_verification_isnt_requested_again(): void
    {
        $patient = Patient::factory()->create([
            'client_id' => $this->practice->id, 'first_name' => 'Avery', 'last_name' => 'Sample', 'dob' => '1985-04-12', 'practice_patient_id' => 'CH-1',
        ]);
        VerificationRecord::factory()->create(['client_id' => $this->practice->id, 'patient_id' => $patient->id, 'date_of_service' => '2026-12-30']);

        $csv = implode("\n", [
            'Patient,Birth Date,Chart #,Appt Date',
            '"Sample, Avery",04/12/1985,CH-1,12/30/2026',
            '"Sample, Avery",04/12/1985,CH-1,01/08/2027',
            'Jordan Example,1990-07-08,CH-2,01/04/2027',
            'Jordan Example,1990-07-08,CH-2,01/04/2027',
        ])."\n";
        $import = $this->checkedSchedule($csv);

        // Avery may be the existing patient: never assumed, always decided.
        $this->assertSame(1, app(ImportProcessor::class)->unresolvedKeys($import));
        $this->put(route('schedules.duplicates', $import), ['action' => 'link_exact'])->assertSessionHasNoErrors();
        $this->post(route('schedules.start', $import))->assertSessionHasNoErrors();

        $import->refresh();
        // Avery's 30 December appointment and Jordan's repeated row are left out.
        $this->assertSame(2, $import->imported_rows);
        $this->assertSame(2, ImportRow::query()->where('import_id', $import->id)->where('status', ImportRowStatus::AlreadyRequested->value)->count());
        $this->assertSame(2, VerificationRecord::query()->where('patient_id', $patient->id)->count());
        $this->assertSame(1, VerificationRecord::query()->whereHas('patient', fn ($q) => $q->where('first_name', 'Jordan'))->count());

        $this->get(route('schedules.show', $import))
            ->assertInertia(fn (Assert $page) => $page->component('schedules/show')->where('import.counts.alreadyRequested', 2)->where('import.kind', 'schedule'));
    }

    public function test_a_schedule_only_takes_patient_insurance_and_appointment_columns(): void
    {
        $this->uploadSchedule("Patient,Birth Date,Status,Verified By,Verification Date\nAvery Sample,04/12/1985,Completed,Employee One,12/20/2026\n")
            ->assertSessionHasNoErrors();
        $import = Import::query()->latest()->firstOrFail();

        // Outcome columns aren't offered or suggested.
        $this->assertSame(['patient_name', 'patient_dob', null, null, null], $import->column_mapping);
        $this->get(route('schedules.show', $import))->assertInertia(fn (Assert $page) => $page
            ->where('fields', fn ($fields) => ! collect($fields)->pluck('value')->intersect(['status', 'employee', 'verification_date', 'eligibility_status'])->count())
            ->where('mappingProblems', ['Choose the column with the date of service.']));

        $this->put(route('schedules.mapping', $import), ['mapping' => ['patient_name', 'patient_dob', 'status', null, null]])
            ->assertSessionHasErrors('mapping.2');
    }

    public function test_staff_only_import_schedules_for_their_own_practices(): void
    {
        $elsewhere = Client::factory()->create();
        $this->uploadSchedule(self::scheduleCsv(), practice: $elsewhere)->assertSessionHasErrors('client_id');
        $this->assertSame(0, Import::query()->count());

        $outsider = User::factory()->create();
        $outsider->clients()->attach($elsewhere->id);
        $import = $this->checkedSchedule(self::scheduleCsv());

        $this->actingAs($outsider)->get(route('schedules.show', $import))->assertNotFound();
        $this->actingAs($outsider)->post(route('schedules.start', $import))->assertNotFound();
        $this->actingAs($outsider)->get(route('schedules.index'))
            ->assertInertia(fn (Assert $page) => $page->component('schedules/index')->has('imports.data', 0));
        $this->actingAs($this->staff)->get(route('schedules.index'))
            ->assertInertia(fn (Assert $page) => $page->has('imports.data', 1)->where('imports.data.0.kind', 'schedule'));

        // Admins import schedules for any practice.
        $this->uploadSchedule(self::scheduleCsv(), $this->admin, $elsewhere, again: true)->assertSessionHasNoErrors();
    }

    public function test_history_and_schedule_imports_stay_apart(): void
    {
        $this->upload(self::sampleCsv())->assertSessionHasNoErrors();
        $history = Import::query()->latest()->firstOrFail();
        $this->assertSame(ImportKind::History, $history->kind);

        // A history import isn't a schedule, even for an admin; staff can't reach history imports at all.
        $this->actingAs($this->admin)->get(route('schedules.show', $history))->assertNotFound();
        $this->actingAs($this->staff)->get(route('settings.imports.show', $history))->assertForbidden();

        $schedule = $this->checkedSchedule(self::scheduleCsv());
        $this->actingAs($this->admin)->get(route('settings.imports.show', $schedule))->assertNotFound();
        $this->actingAs($this->admin)->get(route('settings.imports.index'))
            ->assertInertia(fn (Assert $page) => $page->has('imports.data', 1)->where('imports.data.0.kind', 'history'));
    }
}
