<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ThrottleAccountRecovery;
use App\Http\Responses\PasswordResetLinkRequested;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\VerificationRecord;
use App\Services\Pdf\PdfRenderer;
use App\Services\Pdf\VerificationPdfData;
use App\Services\Verifications\DocumentStorage;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Smalot\PdfParser\Parser;
use Tests\Feature\Verifications\VerificationTestCase;

/**
 * OWASP-style attacks on the main flows: script and SQL injection, extra
 * fields slipped into a form, path tricks in file names, guessing at
 * password recovery, and error pages that give away details.
 */
class MainFlowsSecurityTest extends VerificationTestCase
{
    private const SCRIPT = '</script><script>alert("x")</script>';

    public function test_script_in_saved_text_is_never_sent_as_markup(): void
    {
        $record = $this->createThroughForm($this->shortPayload([
            'remarks' => self::SCRIPT,
            'plan_name' => '"><img src=x onerror=alert(1)>',
        ]));

        $html = (string) $this->actingAs($this->employee)->get(route('verifications.show', $record))->assertOk()->getContent();

        // The page data is JSON inside the HTML, with < and > escaped.
        $this->assertStringNotContainsString('<script>alert(', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('\u003C\/script\u003E\u003Cscript\u003Ealert', $html);
    }

    public function test_markup_in_saved_text_prints_as_text_in_pdfs(): void
    {
        $record = $this->createThroughForm($this->shortPayload(['remarks' => '<b>not bold</b> <img src="/etc/passwd">']));
        $this->actingAs($this->employee);

        $pdf = app(PdfRenderer::class)->render(VerificationPdfData::for(VerificationRecord::query()->findOrFail($record->id)), 1, now(), 'Tester');
        $text = (new Parser)->parseContent($pdf)->getText();

        $this->assertStringContainsString('<b>not bold</b>', $text);
        $this->assertStringContainsString('<img src="/etc/passwd">', $text);
    }

    public function test_sql_in_searches_and_filters_is_just_text(): void
    {
        $this->createThroughForm($this->shortPayload());
        $this->actingAs($this->employee);

        foreach (["' OR '1'='1", "%') OR 1=1 -- ", "x'); DROP TABLE patients; --"] as $attempt) {
            foreach (['patient_name', 'group_name', 'patient_id', 'insurance_company'] as $field) {
                $this->get(route('search', ['field' => $field, 'q' => $attempt]))->assertOk()
                    ->assertInertia(fn ($page) => $page->where('results.total', 0));
            }
            $this->get(route('verifications.index', ['q' => $attempt]))->assertOk();
        }
        $this->get(route('verifications.index', ['sort' => 'id; DROP TABLE patients', 'direction' => 'desc']))->assertSessionHasErrors('sort');

        $this->assertSame(1, VerificationRecord::query()->count());
    }

    public function test_extra_fields_in_a_form_are_ignored_or_refused(): void
    {
        $other = User::factory()->create();

        // A lock version belongs to an edit: refused on a new verification.
        $this->saveNew($this->shortPayload(['lock_version' => 99]))->assertSessionHasErrors('lock_version');

        // Fields only the app sets are ignored.
        $record = $this->createThroughForm($this->shortPayload([
            'record_number' => 'VER-1999-999999',
            'verified_by' => $other->id,
            'created_by' => $other->id,
            'source' => 'import',
            'import_id' => '01JTESTTESTTESTTESTTESTTES',
        ]));

        $this->assertNotSame('VER-1999-999999', $record->record_number);
        $this->assertSame([$this->employee->id, $this->employee->id, 1, 'manual', null], [$record->verified_by, $record->created_by, $record->lock_version, $record->source, $record->import_id]);
    }

    public function test_file_names_cant_reach_outside_the_storage_folder(): void
    {
        Storage::fake(DocumentStorage::DISK);
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));

        $this->actingAs($this->employee)->post(route('verifications.documents.store', $record), [
            'file' => UploadedFile::fake()->create('../../../.env.pdf', 5, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $document = VerificationDocument::query()->sole();
        $this->assertSame('.env.pdf', $document->original_name);
        $this->assertStringStartsWith($record->client_id.'/', (string) $document->storage_path);
        $this->assertStringNotContainsString('..', (string) $document->storage_path);
    }

    public function test_password_recovery_gives_the_same_answer_whether_or_not_an_account_exists(): void
    {
        $this->post(route('password.email'), ['email' => $this->employee->email])
            ->assertSessionHasNoErrors()->assertSessionHas('status', PasswordResetLinkRequested::MESSAGE);
        $this->post(route('password.email'), ['email' => 'nobody-here@example.com'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', PasswordResetLinkRequested::MESSAGE);
        // Asking again at once (throttled by Fortify per email) gives the same answer too.
        $this->post(route('password.email'), ['email' => $this->employee->email])
            ->assertSessionHasNoErrors()->assertSessionHas('status', PasswordResetLinkRequested::MESSAGE);
    }

    public function test_password_recovery_is_limited_per_visitor(): void
    {
        for ($i = 0; $i < ThrottleAccountRecovery::ATTEMPTS - 3; $i++) {
            $this->post(route('password.email'), ['email' => "someone{$i}@example.com"])->assertSessionHasNoErrors();
        }
        // The three in the test above don't count here: each test starts afresh.
        for ($i = 0; $i < 3; $i++) {
            $this->post(route('password.email'), ['email' => "more{$i}@example.com"])->assertSessionHasNoErrors();
        }

        $this->post(route('password.email'), ['email' => 'another@example.com'])
            ->assertSessionHasErrors(['email' => 'Too many attempts. Wait 60 seconds and try again.']);
    }

    public function test_the_inertia_devtools_are_off(): void
    {
        $this->assertFalse((bool) config('inertia.devtools.enabled'));
        // Not even registered, for anyone.
        $this->actingAs(User::factory()->admin()->create())->get('/_inertia/devtools/entries')->assertNotFound();
    }

    public function test_error_pages_give_nothing_away_with_debug_off(): void
    {
        config(['app.debug' => false]);
        $html = (string) $this->app[ExceptionHandler::class]
            ->render(request(), new RuntimeException('Secret detail: DEMO-PATIENT 1985-04-12'))
            ->getContent();

        $this->assertStringNotContainsString('Secret detail', $html);
        $this->assertStringNotContainsString('RuntimeException', $html);
    }
}
