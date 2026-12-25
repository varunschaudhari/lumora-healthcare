<?php

namespace Tests\Feature\Pdf;

use App\Actions\Pdf\GenerateVerificationPdf;
use App\Enums\PdfReason;
use App\Models\AuditLog;
use App\Models\PdfVersion;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A new PDF version is made only when what the PDF shows has changed.
 * Earlier versions never change and stay downloadable.
 */
class PdfVersionTest extends PdfTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // Admins may edit completed verifications (with a reason).
        $this->admin = User::factory()->admin()->create();
    }

    public function test_reopening_an_unchanged_record_serves_the_same_version(): void
    {
        $record = $this->createThroughForm($this->shortPayload());

        $first = (string) $this->openPdf($record)->getContent();
        $second = (string) $this->openPdf($record)->getContent();

        $this->assertSame($first, $second);
        $version = PdfVersion::query()->sole();
        $this->assertSame(1, $version->version_no);
        $this->assertSame(PdfReason::First, $version->reason);
        $this->assertSame(1, $version->record_lock_version);
        $this->assertSame($this->employee->id, $version->generated_by);
        $this->assertSame(1, AuditLog::query()->where('action', 'pdf.generated')->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'pdf.previewed')->count());
    }

    public function test_editing_the_record_makes_version_2_and_version_1_stays_unchanged(): void
    {
        $record = $this->createThroughForm($this->shortPayload());
        $v1Bytes = (string) $this->openPdf($record)->getContent();

        $this->saveEdit($record, $this->shortPayload([
            'plan_name' => 'Corrected PPO (Demo)',
            'lock_version' => 1,
            'edit_reason' => 'Payer corrected the plan name on a call-back',
        ]), $this->admin)->assertSessionHasNoErrors();

        $v2Bytes = (string) $this->openPdf($record)->getContent();
        [$v2, $v1] = PdfVersion::query()->orderByDesc('version_no')->get()->all();

        $this->assertSame(2, $v2->version_no);
        $this->assertSame(PdfReason::Changed, $v2->reason);
        $this->assertSame(2, $v2->record_lock_version);
        $v2Text = $this->text($v2Bytes);
        $this->assertShows($v2Text, ['Plan name' => 'Corrected PPO (Demo)']);
        $this->assertStringContainsString($record->record_number.' · PDF v2', $v2Text);

        // Version 1 downloads byte for byte as it was first made.
        $download = $this->get(route('verifications.pdf.show', [$record, $v1, 'as' => 'download']))->assertOk();
        $this->assertSame($v1Bytes, $download->getContent());
        $this->assertSame(hash('sha256', $v1Bytes), $v1->sha256);
        $v1Text = $this->text($v1Bytes);
        $this->assertShows($v1Text, ['Plan name' => 'PPO Plus (Demo)']);
        $this->assertStringContainsString($record->record_number.' · PDF v1', $v1Text);
        $this->assertStringNotContainsString('Corrected', $v1Text);
    }

    public function test_saving_without_changes_keeps_the_same_version(): void
    {
        $record = $this->createThroughForm($this->shortPayload());
        $this->openPdf($record);

        $this->saveEdit($record, $this->shortPayload([
            'lock_version' => 1,
            'edit_reason' => 'Checked again with the payer, nothing changed',
        ]), $this->admin)->assertSessionHasNoErrors();
        $this->assertSame(2, $record->refresh()->lock_version);

        $this->openPdf($record);

        $this->assertSame(1, PdfVersion::query()->count());
    }

    public function test_a_renamed_practice_or_insurance_company_makes_a_new_version(): void
    {
        $record = $this->createThroughForm($this->shortPayload());
        $this->openPdf($record);

        $this->practice->forceFill(['name' => 'Renamed Dental (Demo)'])->save();
        $text = $this->text((string) $this->openPdf($record)->getContent());
        $this->assertStringContainsString('Renamed Dental (Demo)', $text);

        $this->payer->forceFill(['name' => 'Renamed Payer (Demo)'])->save();
        $text = $this->text((string) $this->openPdf($record)->getContent());
        $this->assertShows($text, ['Insurance company' => 'Renamed Payer (Demo)']);

        $this->assertSame([3, 2, 1], PdfVersion::query()->orderByDesc('version_no')->pluck('version_no')->all());
    }

    public function test_pending_and_draft_verifications_have_no_pdf(): void
    {
        $pending = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));
        $draft = $this->createThroughForm([
            'client_id' => $this->practice->id,
            'form_type' => 'short',
            'status' => 'draft',
            'patient_first_name' => 'Quinn',
            'patient_last_name' => 'Draftpatient',
        ]);

        $this->actingAs($this->employee);
        foreach ([$pending, $draft] as $record) {
            $this->get(route('verifications.pdf.latest', $record))
                ->assertRedirect(route('verifications.show', $record));
        }

        $this->assertSame(0, PdfVersion::query()->count());
        $this->get(route('verifications.show', $pending))
            ->assertInertia(fn (Assert $page) => $page->where('pdf.available', false)->has('pdf.versions', 0));
    }

    public function test_earlier_versions_stay_available_after_the_record_goes_back_to_pending(): void
    {
        $record = $this->createThroughForm($this->shortPayload());
        $v1Bytes = (string) $this->openPdf($record)->getContent();

        $this->saveEdit($record, $this->shortPayload([
            'status' => 'pending',
            'lock_version' => 1,
            'edit_reason' => 'Payer asked us to call back to confirm',
        ]), $this->admin)->assertSessionHasNoErrors();

        $this->actingAs($this->employee);
        $this->get(route('verifications.pdf.latest', $record))->assertRedirect(route('verifications.show', $record));
        $v1 = PdfVersion::query()->sole();
        $this->assertSame($v1Bytes, $this->get(route('verifications.pdf.show', [$record, $v1]))->assertOk()->getContent());
        $this->get(route('verifications.show', $record))
            ->assertInertia(fn (Assert $page) => $page->where('pdf.available', false)->has('pdf.versions', 1));
    }

    public function test_the_pdf_and_its_data_are_stored_encrypted(): void
    {
        $record = $this->createThroughForm($this->shortPayload());
        $bytes = (string) $this->openPdf($record)->getContent();
        $version = PdfVersion::query()->sole();

        $this->assertStringStartsWith('%PDF', $bytes);
        $this->assertStringStartsWith($record->client_id.'/', $version->storage_path);
        $stored = Storage::disk(GenerateVerificationPdf::DISK)->get($version->storage_path);
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('%PDF', $stored);
        $this->assertSame($bytes, Crypt::decryptString($stored));
        $this->assertSame(strlen($bytes), $version->size_bytes);

        $raw = (string) DB::table('pdf_versions')->value('data_snapshot_enc');
        foreach (['Avery', 'Testpatient', 'XZT 123-456', 'Apr 12, 1985'] as $patientDetail) {
            $this->assertStringNotContainsString($patientDetail, $raw);
        }
        $this->assertStringContainsString('XZT 123-456', json_encode($version->data_snapshot_enc, JSON_THROW_ON_ERROR));
    }

    public function test_the_record_page_lists_versions_and_says_whether_the_latest_is_current(): void
    {
        $record = $this->createThroughForm($this->shortPayload());
        $this->actingAs($this->employee)->get(route('verifications.show', $record))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pdf.available', true)
                ->where('pdf.latestIsCurrent', null)
                ->has('pdf.versions', 0));

        $this->openPdf($record);
        $this->get(route('verifications.show', $record))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pdf.latestIsCurrent', true)
                ->has('pdf.versions', 1)
                ->where('pdf.versions.0.versionNo', 1)
                ->where('pdf.versions.0.reason', 'First PDF')
                ->where('pdf.versions.0.generatedBy', $this->employee->name));

        $this->saveEdit($record, $this->shortPayload([
            'rep_name' => 'Another Rep',
            'lock_version' => 1,
            'edit_reason' => 'Added the representative who confirmed',
        ]), $this->admin)->assertSessionHasNoErrors();

        $this->actingAs($this->employee)->get(route('verifications.show', $record))
            ->assertInertia(fn (Assert $page) => $page->where('pdf.latestIsCurrent', false)->has('pdf.versions', 1));
    }
}
