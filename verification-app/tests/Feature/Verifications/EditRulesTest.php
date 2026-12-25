<?php

namespace Tests\Feature\Verifications;

use App\Enums\VerificationStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\VerificationStatusHistory;
use App\Services\Verifications\VerificationData;

/**
 * Editing: completed records need permission and a reason, two people can't
 * overwrite each other, every status change is in the history, and a saved
 * record never goes back to Draft.
 */
class EditRulesTest extends VerificationTestCase
{
    public function test_without_permission_a_completed_record_cant_be_edited_from_the_screen_or_by_a_direct_request(): void
    {
        $record = $this->createThroughForm($this->shortPayload());
        $before = VerificationData::snapshot($record);

        $this->actingAs($this->employee)->get(route('verifications.edit', $record))->assertForbidden();
        $this->saveEdit($record, $this->shortPayload([
            'plan_name' => 'Changed',
            'lock_version' => 1,
            'edit_reason' => 'Trying anyway',
        ]))->assertForbidden();

        $record = $record->fresh();
        $this->assertNotNull($record);
        $this->assertSame($before, VerificationData::snapshot($record));
        $this->assertSame(1, $record->lock_version);

        $this->actingAs($this->employee)->get(route('verifications.show', $record))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can.edit', false)->where('can.manageDocuments', false));
    }

    public function test_with_permission_a_completed_record_needs_a_reason_which_is_kept(): void
    {
        $this->employee->clients()->updateExistingPivot($this->practice->id, ['can_edit_completed' => true]);
        $record = $this->createThroughForm($this->shortPayload());

        $this->actingAs($this->employee)->get(route('verifications.edit', $record))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('record.requiresReason', true));

        $this->saveEdit($record, $this->shortPayload(['plan_name' => 'Corrected plan', 'lock_version' => 1]))
            ->assertSessionHasErrors(['edit_reason' => 'Give a reason for changing a completed verification.']);
        $this->assertSame('PPO Plus (Demo)', $record->fresh()?->plan_name);

        $this->saveEdit($record, $this->shortPayload([
            'plan_name' => 'Corrected plan',
            'lock_version' => 1,
            'edit_reason' => 'Payer corrected the plan name on a call-back',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Corrected plan', $record->fresh()?->plan_name);

        $log = AuditLog::query()->where('action', 'verification.updated')->sole();
        $this->assertSame('Payer corrected the plan name on a call-back', $log->reason);
        $this->assertSame(['old' => 'PPO Plus (Demo)', 'new' => 'Corrected plan'], $log->changes['plan_name'] ?? null);
        // MySQL stores JSON objects with their keys re-sorted (MariaDB keeps the
        // written order), so compare without depending on key order.
        $meta = $log->meta ?? [];
        ksort($meta);
        $this->assertSame(['form_type' => 'short', 'lock_version' => 2, 'record_number' => $record->record_number], $meta);
    }

    public function test_admins_can_edit_completed_records_with_a_reason(): void
    {
        $record = $this->createThroughForm($this->shortPayload());
        $admin = User::factory()->admin()->create();

        $this->saveEdit($record, $this->shortPayload([
            'remarks' => 'Added later',
            'lock_version' => 1,
            'edit_reason' => 'Practice asked for a note',
        ]), $admin)->assertSessionHasNoErrors();

        $record = $record->fresh();
        $this->assertNotNull($record);
        $this->assertSame('Added later', $record->remarks);
        // The verifying employee stays the one who completed it.
        $this->assertSame($this->employee->id, $record->verified_by);
        $this->assertSame($admin->id, $record->updated_by);
    }

    public function test_records_that_arent_completed_can_be_edited_without_a_reason(): void
    {
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));

        $this->saveEdit($record, $this->shortPayload(['status' => 'pending', 'eligibility_status' => null, 'remarks' => 'Updated', 'lock_version' => 1]))
            ->assertSessionHasNoErrors();

        $this->assertSame('Updated', $record->fresh()?->remarks);
    }

    public function test_the_second_of_two_people_editing_at_once_is_refused_with_a_clear_message(): void
    {
        $colleague = User::factory()->create(['name' => 'Sam Colleague']);
        $colleague->clients()->attach($this->practice->id);
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));

        // Both opened the record at lock_version 1. The colleague saves first.
        $this->saveEdit($record, $this->shortPayload(['status' => 'pending', 'eligibility_status' => null, 'plan_name' => 'Saved first', 'lock_version' => 1]), $colleague)
            ->assertSessionHasNoErrors();

        $response = $this->saveEdit($record, $this->shortPayload(['status' => 'pending', 'eligibility_status' => null, 'plan_name' => 'Saved second', 'lock_version' => 1]));

        $response->assertSessionHasErrors('lock_version');
        $message = session('errors')->first('lock_version');
        $this->assertStringContainsString('Sam Colleague saved this verification', $message);
        $this->assertStringContainsString('Your changes were not saved', $message);

        $record = $record->fresh();
        $this->assertNotNull($record);
        $this->assertSame('Saved first', $record->plan_name);
        $this->assertSame(2, $record->lock_version);
    }

    public function test_every_status_change_is_written_to_the_history(): void
    {
        $this->employee->clients()->updateExistingPivot($this->practice->id, ['can_edit_completed' => true]);
        $record = $this->createThroughForm($this->shortPayload(['status' => 'draft']));

        $this->saveEdit($record, $this->shortPayload(['status' => 'draft', 'lock_version' => 1]))->assertSessionHasNoErrors();
        $this->saveEdit($record, $this->shortPayload(['status' => 'failed', 'eligibility_status' => null, 'failure_reason' => 'payer_unavailable', 'lock_version' => 2]))->assertSessionHasNoErrors();
        $this->saveEdit($record, $this->shortPayload(['status' => 'completed', 'lock_version' => 3]))->assertSessionHasNoErrors();
        $this->saveEdit($record, $this->shortPayload(['status' => 'pending', 'eligibility_status' => null, 'lock_version' => 4, 'edit_reason' => 'Payer asked us to call back']))->assertSessionHasNoErrors();

        $history = VerificationStatusHistory::query()->where('verification_id', $record->id)->orderBy('id')->get();

        $this->assertSame(
            [[null, 'draft'], ['draft', 'failed'], ['failed', 'completed'], ['completed', 'pending']],
            $history->map(fn ($row) => [$row->from_status?->value, $row->to_status->value])->all(),
        );
        $this->assertSame('payer_unavailable', $history[1]->failure_reason?->value);
        $this->assertSame('Payer asked us to call back', $history[3]->comment);
        $this->assertSame(3, AuditLog::query()->where('action', 'verification.status_changed')->count());

        $record = $record->fresh();
        $this->assertNotNull($record);
        $this->assertNull($record->completed_at);
        $this->assertNull($record->failure_reason);
    }

    public function test_the_employee_who_records_the_outcome_is_the_verifier(): void
    {
        $colleague = User::factory()->create();
        $colleague->clients()->attach($this->practice->id);
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));

        $this->saveEdit($record, $this->shortPayload(['lock_version' => 1]), $colleague)->assertSessionHasNoErrors();

        $record = $record->fresh();
        $this->assertNotNull($record);
        $this->assertSame(VerificationStatus::Completed, $record->status);
        $this->assertSame($colleague->id, $record->verified_by);
        $this->assertSame($this->employee->id, $record->created_by);
    }

    public function test_a_saved_record_cant_go_back_to_draft(): void
    {
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));

        $this->saveEdit($record, $this->shortPayload(['status' => 'draft', 'lock_version' => 1]))
            ->assertSessionHasErrors('status');

        $this->assertSame(VerificationStatus::Pending, $record->fresh()?->status);
    }

    public function test_an_edit_must_say_which_version_it_started_from(): void
    {
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));

        $this->saveEdit($record, $this->shortPayload(['status' => 'pending', 'eligibility_status' => null]))
            ->assertSessionHasErrors('lock_version');
    }
}
