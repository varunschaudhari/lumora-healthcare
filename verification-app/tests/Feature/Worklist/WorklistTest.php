<?php

namespace Tests\Feature\Worklist;

use App\Enums\FailureReason;
use App\Enums\VerificationStatus;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Settings\AppSettings;
use App\Services\Worklist\DueDates;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Verifications\VerificationTestCase;

/**
 * The worklist (Phase 8): due dates in working days before the date of
 * service, who has each piece of work, and failed verifications coming back
 * for a retry. The clock is Thursday 24 December 2026, 3 p.m. Central;
 * working days start as Monday to Saturday, due 2 working days before.
 */
class WorklistTest extends VerificationTestCase
{
    private User $colleague;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->colleague = User::factory()->create(['name' => 'Casey Colleague']);
        $this->colleague->clients()->attach($this->practice->id);
        $this->admin = User::factory()->admin()->create();
    }

    /**
     * An open verification in the test practice, set up directly.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function work(array $attributes = []): VerificationRecord
    {
        return VerificationRecord::factory()->create([
            'client_id' => $this->practice->id,
            'insurance_company_id' => $this->payer->id,
            'status' => VerificationStatus::Pending,
            'assigned_to' => $this->employee->id,
            'due_on' => '2026-12-28',
            ...$attributes,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function page(User $user, array $query = []): array
    {
        $props = [];
        $this->actingAs($user)->get(route('worklist', $query))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $page->component('worklist/index');
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    public function test_due_dates_count_working_days_before_the_date_of_service(): void
    {
        $dates = app(DueDates::class);
        $thursday = now();

        // Two working days (Monday to Saturday) before the appointment.
        $this->assertSame('2027-01-13', $dates->dueOn('2027-01-15', $thursday));
        // Sunday is skipped: Monday's appointment is due the Friday before.
        $this->assertSame('2027-01-01', $dates->dueOn('2027-01-04', $thursday));
        // An appointment on a Sunday counts back from Saturday.
        $this->assertSame('2027-01-01', $dates->dueOn('2027-01-03', $thursday));
        // An appointment that's already close is simply due now, or overdue.
        $this->assertSame('2026-12-22', $dates->dueOn('2026-12-24', $thursday));
        // Without a date of service: the next working day after it was created.
        $this->assertSame('2026-12-25', $dates->dueOn(null, $thursday));
        $this->assertSame('2026-12-28', $dates->dueOn(null, now()->addDays(2)));
        $this->assertSame('2026-12-25', $dates->nextWorkingDay()->toDateString());

        app(AppSettings::class)->setWorkingDays([1, 2, 3, 4, 5], $this->admin);
        app(AppSettings::class)->setDueLeadDays(0, $this->admin);
        $dates->refresh();
        $this->assertSame('2027-01-04', $dates->dueOn('2027-01-04', $thursday));
        $this->assertSame('2026-12-28', $dates->dueOn(null, now()->addDay()));
    }

    public function test_a_new_verification_is_assigned_to_whoever_starts_it_and_is_due_before_the_appointment(): void
    {
        $pending = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'date_of_service' => '2027-01-15']));

        $this->assertSame($this->employee->id, $pending->assigned_to);
        $this->assertNotNull($pending->assigned_at);
        $this->assertSame('2027-01-13', $pending->due_on?->format('Y-m-d'));
        $this->assertSame(1, $pending->attempt);
        $this->assertNull($pending->retry_on);

        // Finished work has no due date.
        $this->saveEdit($pending, $this->shortPayload(['lock_version' => $pending->lock_version]))->assertSessionHasNoErrors();
        $this->assertNull($pending->fresh()->due_on);
    }

    public function test_the_worklist_shows_your_work_by_urgency_and_never_another_practice(): void
    {
        $later = $this->work(['due_on' => '2027-01-13', 'date_of_service' => '2027-01-15']);
        $today = $this->work(['due_on' => '2026-12-24']);
        $overdue = $this->work(['due_on' => '2026-12-18']);
        $next = $this->work(['due_on' => '2026-12-25']);
        $this->work(['assigned_to' => $this->colleague->id]);
        $unassigned = $this->work(['assigned_to' => null]);
        VerificationRecord::factory()->completed()->create(['client_id' => $this->practice->id, 'assigned_to' => $this->employee->id]);

        $elsewhere = Client::factory()->create();
        $outsider = User::factory()->create();
        $outsider->clients()->attach($elsewhere->id);
        $this->work(['client_id' => $elsewhere->id, 'assigned_to' => $outsider->id]);
        $this->work(['client_id' => $elsewhere->id, 'assigned_to' => null]);

        $mine = $this->page($this->employee);
        $this->assertSame(
            [$overdue->record_number, $today->record_number, $next->record_number, $later->record_number],
            array_column($mine['records']['data'], 'recordNumber'),
        );
        $this->assertSame(['overdue', 'today', 'next', 'later'], array_column($mine['records']['data'], 'bucket'));
        $this->assertSame(['mine', 'unassigned', 'waiting'], $mine['tabs']);
        $this->assertSame(1, $mine['summary']['overdue']);
        $this->assertSame(1, $mine['summary']['today']);
        $this->assertSame(1, $mine['summary']['next']);
        $this->assertSame(4, $mine['summary']['mine']);
        $this->assertSame(1, $mine['summary']['unassigned']);
        $this->assertSame([], $mine['staff']);

        $open = $this->page($this->employee, ['tab' => 'unassigned']);
        $this->assertSame([$unassigned->record_number], array_column($open['records']['data'], 'recordNumber'));
        $this->assertTrue($open['records']['data'][0]['can']['claim']);

        // Employees don't get the Everyone tab; admins see all open work, and the staff to assign.
        $this->actingAs($this->employee)->get(route('worklist', ['tab' => 'everyone']))->assertSessionHasErrors('tab');
        $everyone = $this->page($this->admin, ['tab' => 'everyone']);
        $this->assertCount(8, $everyone['records']['data']);
        $this->assertNotEmpty($everyone['staff']);
        $colleagues = $this->page($this->admin, ['tab' => 'everyone', 'employee' => $this->colleague->id]);
        $this->assertCount(1, $colleagues['records']['data']);
    }

    public function test_claiming_is_first_come_first_served(): void
    {
        $record = $this->work(['assigned_to' => null]);

        $this->actingAs($this->employee)->post(route('verifications.claim', $record))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($this->employee->id, $record->fresh()->assigned_to);

        $this->actingAs($this->colleague)->post(route('verifications.claim', $record))
            ->assertSessionHasErrors(['assignee' => "{$this->employee->name} has this verification now. Reload to see the latest."]);
        $this->assertSame($this->employee->id, $record->fresh()->assigned_to);

        $audit = AuditLog::query()->where('action', 'verification.assigned')->sole();
        $this->assertSame('claim', $audit->meta['how']);
        $this->assertSame($this->employee->id, $audit->user_id);
        $this->assertSame($record->id, $audit->subject_id);
    }

    public function test_people_cant_touch_work_from_practices_they_cant_see(): void
    {
        $elsewhere = Client::factory()->create();
        $record = $this->work(['client_id' => $elsewhere->id, 'assigned_to' => null]);

        $this->actingAs($this->employee)->post(route('verifications.claim', $record))->assertNotFound();
        $this->actingAs($this->employee)->post(route('verifications.release', $record))->assertNotFound();
        $this->assertNull($record->fresh()->assigned_to);
    }

    public function test_handing_back_and_assigning(): void
    {
        $record = $this->work();

        // Only the person who has it (or an admin) can hand it back.
        $this->actingAs($this->colleague)->post(route('verifications.release', $record))->assertForbidden();
        $this->actingAs($this->employee)->post(route('verifications.release', $record))->assertSessionHasNoErrors();
        $this->assertNull($record->fresh()->assigned_to);

        // Only admins assign, and only to active staff who can see the practice.
        $this->actingAs($this->employee)->put(route('verifications.assign', $record), ['assignee' => $this->colleague->id])->assertForbidden();
        $this->actingAs($this->admin)->put(route('verifications.assign', $record), ['assignee' => $this->colleague->id])->assertSessionHasNoErrors();
        $this->assertSame($this->colleague->id, $record->fresh()->assigned_to);

        $stranger = User::factory()->create();
        $this->actingAs($this->admin)->put(route('verifications.assign', $record->fresh()), ['assignee' => $stranger->id])
            ->assertSessionHasErrors('assignee');
        $gone = User::factory()->create(['is_active' => false]);
        $gone->clients()->attach($this->practice->id);
        $this->actingAs($this->admin)->put(route('verifications.assign', $record->fresh()), ['assignee' => $gone->id])
            ->assertSessionHasErrors('assignee');
        $this->assertSame($this->colleague->id, $record->fresh()->assigned_to);

        $this->actingAs($this->admin)->put(route('verifications.assign', $record->fresh()), ['assignee' => null])->assertSessionHasNoErrors();
        $this->assertNull($record->fresh()->assigned_to);
        $this->assertSame(['release', 'assign', 'assign'], AuditLog::query()->where('action', 'verification.assigned')->orderBy('id')->get()->map(fn (AuditLog $log) => $log->meta['how'])->all());

        // Finished work can't be assigned at all.
        $done = VerificationRecord::factory()->completed()->create(['client_id' => $this->practice->id]);
        $this->actingAs($this->employee)->post(route('verifications.claim', $done))->assertForbidden();
        $this->actingAs($this->admin)->put(route('verifications.assign', $done), ['assignee' => $this->employee->id])->assertForbidden();
    }

    public function test_assigning_doesnt_interrupt_someone_editing_the_record(): void
    {
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending']));
        $version = $record->lock_version;

        $this->actingAs($this->admin)->put(route('verifications.assign', $record), ['assignee' => $this->colleague->id])->assertSessionHasNoErrors();

        $this->assertSame($version, $record->fresh()->lock_version);
        $this->saveEdit($record, $this->shortPayload(['status' => 'pending', 'lock_version' => $version, 'remarks' => 'Still on hold']))
            ->assertSessionHasNoErrors();
    }

    public function test_a_failed_verification_with_a_retry_date_comes_back_until_it_is_retried(): void
    {
        $failed = $this->createThroughForm($this->shortPayload([
            'status' => 'failed', 'failure_reason' => 'payer_unavailable', 'retry_on' => '2026-12-28',
            'eligibility_status' => null, 'date_of_service' => '2027-01-15',
        ]));
        $this->assertSame('2026-12-28', $failed->retry_on?->format('Y-m-d'));
        $this->assertNull($failed->due_on);

        $mine = $this->page($this->employee);
        $this->assertSame([$failed->record_number], array_column($mine['records']['data'], 'recordNumber'));
        $this->assertSame('2026-12-28', $mine['records']['data'][0]['due']);
        $this->assertSame('Insurance company unavailable', $mine['records']['data'][0]['failureReason']);

        // Retry starts a new verification for the same appointment: the next attempt.
        $this->actingAs($this->employee)->get(route('verifications.create', ['from' => $failed->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('verification.date_of_service', '2027-01-15')
                ->where('verification.previous_verification_id', $failed->id)
                ->where('previous.isRetry', true)
                ->where('previous.attempt', 2));

        $retry = $this->createThroughForm($this->shortPayload([
            'patient_id' => $failed->patient_id, 'previous_verification_id' => $failed->id, 'status' => 'pending',
        ]));
        $this->assertSame(2, $retry->attempt);
        $this->assertSame($failed->id, $retry->previous_verification_id);

        // The failed attempt is followed up, so it leaves the worklist; the retry is on it.
        $after = $this->page($this->employee);
        $this->assertSame([$retry->record_number], array_column($after['records']['data'], 'recordNumber'));
        $this->assertSame(VerificationStatus::Failed, $failed->fresh()->status);
        $this->assertSame(FailureReason::PayerUnavailable, $failed->fresh()->failure_reason);

        // Re-verifying a completed verification starts again at attempt 1.
        $done = $this->createThroughForm($this->shortPayload(['patient_first_name' => 'Rowan', 'patient_last_name' => 'Otherpatient', 'practice_patient_id' => 'CH-2002']));
        $again = $this->createThroughForm($this->shortPayload([
            'patient_id' => $done->patient_id, 'patient_first_name' => 'Rowan', 'patient_last_name' => 'Otherpatient',
            'practice_patient_id' => 'CH-2002', 'previous_verification_id' => $done->id,
        ]));
        $this->assertSame(1, $again->attempt);
    }

    public function test_failures_without_a_retry_date_wait_for_the_practice(): void
    {
        $waiting = $this->work(['status' => VerificationStatus::Failed, 'failure_reason' => FailureReason::MemberIdMismatch, 'due_on' => null]);
        $this->work(['status' => VerificationStatus::Failed, 'failure_reason' => FailureReason::PayerUnavailable, 'due_on' => null, 'retry_on' => '2026-12-28']);
        // More than 30 days old: no longer listed.
        $this->work(['status' => VerificationStatus::Failed, 'failure_reason' => FailureReason::Other, 'due_on' => null, 'verification_date' => '2026-11-20']);

        $mine = $this->page($this->employee);
        $this->assertNotContains($waiting->record_number, array_column($mine['records']['data'], 'recordNumber'));
        $this->assertSame(1, $mine['summary']['waiting']);

        $tab = $this->page($this->employee, ['tab' => 'waiting']);
        $this->assertSame([$waiting->record_number], array_column($tab['records']['data'], 'recordNumber'));
        $this->assertSame('Member ID mismatch', $tab['records']['data'][0]['failureReason']);
    }

    public function test_a_retry_date_is_kept_only_while_the_verification_is_failed(): void
    {
        $failed = $this->createThroughForm($this->shortPayload([
            'status' => 'failed', 'failure_reason' => 'payer_unavailable', 'retry_on' => '2026-12-28', 'eligibility_status' => null,
        ]));

        $this->saveEdit($failed, $this->shortPayload(['lock_version' => $failed->lock_version, 'retry_on' => '2026-12-28']))
            ->assertSessionHasNoErrors();

        $completed = $failed->fresh();
        $this->assertSame(VerificationStatus::Completed, $completed->status);
        $this->assertNull($completed->retry_on);

        $this->saveNew($this->shortPayload(['status' => 'failed', 'failure_reason' => 'other', 'failure_comment' => 'Line busy', 'retry_on' => 'next week', 'eligibility_status' => null]))
            ->assertSessionHasErrors('retry_on');
    }

    public function test_the_form_suggests_the_next_working_day_for_a_retry(): void
    {
        $this->actingAs($this->employee)->get(route('verifications.create'))
            ->assertInertia(fn (Assert $page) => $page->where('nextWorkingDay', '2026-12-25')->where('verification.retry_on', null));
    }

    public function test_the_record_page_shows_who_has_it_and_when_its_due(): void
    {
        $record = $this->work(['due_on' => '2026-12-24']);

        $this->actingAs($this->employee)->get(route('verifications.show', $record))
            ->assertInertia(fn (Assert $page) => $page
                ->where('meta.worklist.assignee.id', $this->employee->id)
                ->where('meta.worklist.due', '2026-12-24')
                ->where('meta.worklist.followUp', null)
                ->where('can.claim', false)
                ->where('can.release', true)
                ->where('can.assign', false)
                ->where('staff', [])
                ->where('today', '2026-12-24')
                ->where('nextWorkingDay', '2026-12-25'));

        $this->actingAs($this->admin)->get(route('verifications.show', $record))
            ->assertInertia(fn (Assert $page) => $page->where('can.assign', true)->has('staff', 3));
    }

    public function test_changing_working_days_or_the_lead_time_moves_open_due_dates(): void
    {
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'date_of_service' => '2027-01-04']));
        $done = $this->createThroughForm($this->shortPayload(['patient_first_name' => 'Rowan', 'practice_patient_id' => 'CH-2002', 'create_new_patient' => true]));
        $this->assertSame('2027-01-01', $record->due_on?->format('Y-m-d'));

        $this->actingAs($this->admin)->put(route('settings.reports.update'), ['working_days' => [1, 2, 3, 4, 5], 'due_lead_days' => 2])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', 'Settings saved. 1 open verification has a new due date.');
        // Monday's appointment, Monday to Friday: due the Thursday before.
        $this->assertSame('2026-12-31', $record->fresh()->due_on?->format('Y-m-d'));
        $this->assertNull($done->fresh()->due_on);

        $this->actingAs($this->admin)->put(route('settings.reports.update'), ['working_days' => [1, 2, 3, 4, 5], 'due_lead_days' => 0])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-04', $record->fresh()->due_on?->format('Y-m-d'));
        $this->assertSame(1, AuditLog::query()->where('action', 'setting.changed')->where('meta->key', AppSettings::DUE_LEAD_DAYS)->count());

        $this->actingAs($this->admin)->put(route('settings.reports.update'), ['working_days' => [1], 'due_lead_days' => 11])->assertSessionHasErrors('due_lead_days');
        $this->actingAs($this->admin)->get(route('settings.reports.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('dueLeadDays', 0)->where('maxDueLeadDays', 10));
    }

    public function test_the_dashboard_shows_your_worklist_at_a_glance(): void
    {
        $this->work(['due_on' => '2026-12-18']);
        $this->work(['due_on' => '2026-12-24']);
        $this->work(['assigned_to' => null]);

        $this->actingAs($this->employee)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('worklist.overdue', 1)
                ->where('worklist.today', 1)
                ->where('worklist.unassigned', 1)
                ->where('worklist.nextDay', '2026-12-25'));
    }
}
