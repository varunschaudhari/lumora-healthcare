<?php

namespace Tests\Feature\Verifications;

use App\Models\AuditLog;
use App\Models\Patient;
use App\Services\Crypto\BlindIndex;
use Illuminate\Support\Facades\DB;

/**
 * Dates of birth and member IDs are encrypted in the database, with keyed
 * hashes for exact search. Every create, edit, status change and view is in
 * the audit log, with patient details only in its encrypted fields.
 */
class EncryptionAndAuditTest extends VerificationTestCase
{
    public function test_dates_of_birth_and_member_ids_are_encrypted_at_rest(): void
    {
        $record = $this->createThroughForm($this->shortPayload());

        $patientRow = (array) DB::table('patients')->where('id', $record->patient_id)->first();
        $subscriberRow = (array) DB::table('subscribers')->where('id', $record->subscriber_id)->first();
        $recordRow = (array) DB::table('verification_records')->where('id', $record->id)->first();

        $this->assertStringNotContainsString('1985-04-12', implode('|', array_map('strval', $patientRow)));
        $this->assertStringNotContainsString('1983-09-30', implode('|', array_map('strval', $subscriberRow)));
        // The whole member ID: a short piece like "XZT" can turn up by chance in
        // encrypted text, which uses the same letters; a space or dash never can.
        $this->assertStringNotContainsString('XZT 123-456', implode('|', array_map('strval', $recordRow)));

        $this->assertSame(BlindIndex::hash('dob', '1985-04-12'), $patientRow['dob_bidx']);
        // Member IDs match however they were typed.
        $this->assertSame(BlindIndex::hash('member_id', 'xzt123456'), $recordRow['member_id_bidx']);
        $this->assertSame(BlindIndex::hash('member_id', 'XZT-123 456'), $recordRow['member_id_bidx']);

        $this->assertSame(1, Patient::query()->where('dob_bidx', Patient::dobIndex('1985-04-12'))->count());
    }

    public function test_create_edit_status_change_and_view_are_audited_without_patient_details_in_plain_text(): void
    {
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));
        $this->saveEdit($record, $this->shortPayload(['lock_version' => 1]))->assertSessionHasNoErrors();
        $this->actingAs($this->employee)->get(route('verifications.show', $record))->assertOk();

        $actions = AuditLog::query()->orderBy('id')->pluck('action')->all();
        $this->assertSame([
            'patient.created', 'verification.created', 'verification.updated', 'verification.status_changed', 'verification.viewed',
        ], $actions);

        $created = AuditLog::query()->where('action', 'verification.created')->sole();
        $this->assertSame(['old' => null, 'new' => 'XZT 123-456'], $created->changes['member_id'] ?? null);
        $this->assertSame($this->practice->id, $created->client_id);
        $this->assertSame($record->id, $created->subject_id);

        $updated = AuditLog::query()->where('action', 'verification.updated')->sole();
        $this->assertSame(['old' => 'pending', 'new' => 'completed'], $updated->changes['status'] ?? null);
        $this->assertSame(['old' => null, 'new' => 'active'], $updated->changes['eligibility_status'] ?? null);

        $statusChange = AuditLog::query()->where('action', 'verification.status_changed')->sole();
        $this->assertSame('pending', $statusChange->meta['from'] ?? null);
        $this->assertSame('completed', $statusChange->meta['to'] ?? null);

        // Raw rows: patient details appear only inside the encrypted columns.
        foreach (DB::table('audit_logs')->get() as $row) {
            $plain = implode('|', [(string) $row->action, (string) $row->meta, (string) $row->subject_type]);
            foreach (['Avery', 'Testpatient', '1985-04-12', 'XZT 123-456', 'XZT123456'] as $detail) {
                $this->assertStringNotContainsString($detail, $plain);
            }
            // The encrypted column is checked for values as they'd appear unencrypted
            // (quoted, or with spaces and dashes), which encrypted text can never contain.
            foreach (['"Avery"', '"Testpatient"', '1985-04-12', 'XZT 123-456'] as $detail) {
                $this->assertStringNotContainsString($detail, (string) $row->changes);
            }
        }
    }
}
