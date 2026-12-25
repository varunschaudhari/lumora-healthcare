<?php

namespace Tests\Feature\Verifications;

use App\Models\AuditLog;
use App\Models\VerificationDocument;
use App\Services\Verifications\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * Attachments are stored encrypted, checked by content type, downloadable
 * only by staff who can see the practice, and every action is audited.
 */
class DocumentTest extends VerificationTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(DocumentStorage::DISK);
    }

    private function pdf(string $name = 'eligibility.pdf'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($path, self::PDF);

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_an_attachment_is_stored_encrypted_and_downloads_unchanged(): void
    {
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));

        $this->actingAs($this->employee)->post(route('verifications.documents.store', $record), ['file' => $this->pdf()])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $document = VerificationDocument::query()->sole();
        $this->assertSame('eligibility.pdf', $document->original_name);
        $this->assertSame('application/pdf', $document->mime_type);
        $this->assertSame(hash('sha256', self::PDF), $document->sha256);
        $this->assertNotNull($document->storage_path);
        $this->assertStringStartsWith($record->client_id.'/', $document->storage_path);
        $this->assertStringNotContainsString('eligibility', $document->storage_path);

        $stored = Storage::disk(DocumentStorage::DISK)->get($document->storage_path);
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('%PDF', $stored);
        $this->assertSame(self::PDF, Crypt::decryptString($stored));

        $response = $this->get(route('verifications.documents.show', [$record, $document]))->assertOk();
        $this->assertSame(self::PDF, $response->getContent());
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));

        $this->assertSame(1, AuditLog::query()->where('action', 'document.uploaded')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'document.downloaded')->count());
        $this->assertArrayNotHasKey('original_name', AuditLog::query()->where('action', 'document.uploaded')->sole()->meta ?? []);
    }

    public function test_only_allowed_file_types_are_accepted_by_their_content(): void
    {
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));

        $disguised = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($disguised, "<?php echo 'not a pdf';");

        $this->actingAs($this->employee);
        $this->post(route('verifications.documents.store', $record), ['file' => new UploadedFile($disguised, 'card.pdf', null, null, true)])
            ->assertSessionHasErrors('file');
        $this->post(route('verifications.documents.store', $record), ['file' => UploadedFile::fake()->create('notes.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')])
            ->assertSessionHasErrors('file');
        $this->post(route('verifications.documents.store', $record), ['file' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')])
            ->assertSessionHasErrors('file');
        $this->post(route('verifications.documents.store', $record), ['file' => UploadedFile::fake()->image('portal.png')])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, VerificationDocument::query()->count());
    }

    public function test_removing_an_attachment_deletes_the_file_and_keeps_a_record(): void
    {
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));
        $this->actingAs($this->employee)->post(route('verifications.documents.store', $record), ['file' => $this->pdf()]);
        $document = VerificationDocument::query()->sole();
        $path = (string) $document->storage_path;

        $this->delete(route('verifications.documents.destroy', [$record, $document]))->assertRedirect();

        Storage::disk(DocumentStorage::DISK)->assertMissing($path);
        $document = $document->fresh();
        $this->assertNotNull($document);
        $this->assertNotNull($document->removed_at);
        $this->assertSame($this->employee->id, $document->removed_by);
        $this->assertNull($document->storage_path);

        $this->get(route('verifications.documents.show', [$record, $document]))->assertNotFound();
        $this->assertSame(1, AuditLog::query()->where('action', 'document.removed')->count());
    }

    public function test_attaching_to_a_completed_record_follows_the_edit_rule(): void
    {
        $record = $this->createThroughForm($this->shortPayload());

        $this->actingAs($this->employee)->post(route('verifications.documents.store', $record), ['file' => $this->pdf()])
            ->assertForbidden();

        $this->employee->clients()->updateExistingPivot($this->practice->id, ['can_edit_completed' => true]);
        $this->actingAs($this->employee)->post(route('verifications.documents.store', $record), ['file' => $this->pdf()])
            ->assertSessionHasNoErrors();
    }

    public function test_staff_who_cant_edit_can_still_download(): void
    {
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));
        $this->actingAs($this->employee)->post(route('verifications.documents.store', $record), ['file' => $this->pdf()]);
        $document = VerificationDocument::query()->sole();
        // The record is then completed, so this employee can no longer change it.
        $this->saveEdit($record, $this->shortPayload(['lock_version' => 1]));

        $this->get(route('verifications.documents.show', [$record, $document]))->assertOk();
        $this->delete(route('verifications.documents.destroy', [$record, $document]))->assertForbidden();
    }
}
