<?php

namespace Tests\Feature\Pdf;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\PdfVersion;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Only staff who can see the practice can open its PDFs: anything else is
 * "not found". Every preview, print and download is audited, without
 * patient details.
 */
class PdfAccessTest extends PdfTestCase
{
    public function test_another_practices_pdf_is_not_found(): void
    {
        $other = Client::factory()->create();
        $admin = User::factory()->admin()->create();
        $foreign = $this->createThroughForm($this->shortPayload(['client_id' => $other->id]), $admin);
        $this->openPdf($foreign, 'preview', $admin);
        $version = PdfVersion::query()->sole();
        $mine = $this->createThroughForm($this->shortPayload());

        $this->actingAs($this->employee);
        $this->get(route('verifications.pdf.latest', $foreign))->assertNotFound();
        $this->get(route('verifications.pdf.show', [$foreign, $version]))->assertNotFound();
        $this->get(route('verifications.pdf.show', [$foreign, $version, 'as' => 'download']))->assertNotFound();
        // Nor through one of the employee's own verifications.
        $this->get(route('verifications.pdf.show', [$mine, $version]))->assertNotFound();

        $this->assertSame(0, AuditLog::query()->where('user_id', $this->employee->id)->where('action', 'like', 'pdf.%')->count());
    }

    public function test_a_version_is_found_only_through_its_own_verification(): void
    {
        $mine = $this->createThroughForm($this->shortPayload());
        $another = $this->createThroughForm($this->shortPayload(['patient_id' => $mine->patient_id]));
        $this->openPdf($mine);
        $version = PdfVersion::query()->sole();

        $this->get(route('verifications.pdf.show', [$another, $version]))->assertNotFound();
        $this->get(route('verifications.pdf.show', [$mine, $version]))->assertOk();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $record = $this->createThroughForm($this->shortPayload());
        $this->openPdf($record);
        $version = PdfVersion::query()->sole();
        Auth::logout();

        $this->get(route('verifications.pdf.latest', $record))->assertRedirect(route('login'));
        $this->get(route('verifications.pdf.show', [$record, $version]))->assertRedirect(route('login'));
    }

    public function test_every_preview_print_and_download_is_audited_without_patient_details(): void
    {
        $record = $this->createThroughForm($this->shortPayload());
        $fileName = $record->record_number.'-v1.pdf';

        $preview = $this->openPdf($record, 'preview');
        $preview->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', (string) $preview->headers->get('Content-Disposition'));
        $this->assertStringContainsString($fileName, (string) $preview->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $preview->headers->get('Cache-Control'));
        // The browser's PDF viewer and the Print button need this site to be able to frame it.
        $preview->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
        $preview->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $print = $this->openPdf($record, 'print');
        $this->assertStringStartsWith('inline;', (string) $print->headers->get('Content-Disposition'));

        $download = $this->openPdf($record, 'download');
        $this->assertStringStartsWith('attachment;', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString($fileName, (string) $download->headers->get('Content-Disposition'));

        // An unknown purpose opens as a preview.
        $this->openPdf($record, 'anything-else');

        foreach (['pdf.generated' => 1, 'pdf.previewed' => 2, 'pdf.printed' => 1, 'pdf.downloaded' => 1] as $action => $count) {
            $this->assertSame($count, AuditLog::query()->where('action', $action)->count(), $action);
        }

        $logs = AuditLog::query()->where('action', 'like', 'pdf.%')->get();
        foreach ($logs as $log) {
            $this->assertSame($record->record_number, $log->meta['record_number'] ?? null);
            $this->assertSame(1, $log->meta['version_no'] ?? null);
            $this->assertSame($record->client_id, $log->client_id);
            $this->assertSame($this->employee->id, $log->user_id);
            $plain = json_encode($log->meta, JSON_THROW_ON_ERROR).json_encode($log->changes, JSON_THROW_ON_ERROR);
            foreach (['Avery', 'Testpatient', 'XZT 123-456', '1985-04-12'] as $patientDetail) {
                $this->assertStringNotContainsString($patientDetail, $plain);
            }
        }

        // Ordinary pages still can't be framed by anyone.
        $this->get(route('verifications.show', $record))->assertHeader('X-Frame-Options', 'DENY');
    }
}
