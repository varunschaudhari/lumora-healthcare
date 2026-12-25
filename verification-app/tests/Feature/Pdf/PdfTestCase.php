<?php

namespace Tests\Feature\Pdf;

use App\Actions\Pdf\GenerateVerificationPdf;
use App\Models\User;
use App\Models\VerificationRecord;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Smalot\PdfParser\Parser;
use Tests\Feature\Verifications\VerificationTestCase;

/**
 * Shared helpers for the PDF tests: open a verification's PDF the way the
 * browser does (follow the redirect to the version), and read a PDF's text
 * back so it can be compared with the saved record.
 */
abstract class PdfTestCase extends VerificationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(GenerateVerificationPdf::DISK);
    }

    /**
     * Opens the current PDF and returns the version's response.
     */
    protected function openPdf(VerificationRecord $record, string $as = 'preview', ?User $user = null): TestResponse
    {
        $this->actingAs($user ?? $this->employee);
        $redirect = $this->get(route('verifications.pdf.latest', ['verification' => $record, 'as' => $as]));
        $redirect->assertRedirect();

        return $this->get((string) $redirect->headers->get('Location'))->assertOk();
    }

    /**
     * The PDF's text with every run of whitespace (line breaks, the tabs
     * between table cells) turned into one space.
     */
    protected function text(string $pdf): string
    {
        return self::normalise((new Parser)->parseContent($pdf)->getText());
    }

    /**
     * Each page's text, normalised the same way.
     *
     * @return list<string>
     */
    protected function pages(string $pdf): array
    {
        $pages = [];
        foreach ((new Parser)->parseContent($pdf)->getPages() as $page) {
            $pages[] = self::normalise($page->getText());
        }

        return $pages;
    }

    /**
     * Asserts the PDF shows each label immediately followed by its value.
     * Whitespace is ignored: the text reader doesn't always put a space
     * between two table cells on the same line.
     *
     * @param  array<string, string>  $expected  label => value as printed
     */
    protected function assertShows(string $text, array $expected): void
    {
        foreach ($expected as $label => $value) {
            $this->assertShowsLine($text, $label.' '.$value, "The PDF should show {$label}: {$value}");
        }
    }

    protected function assertShowsLine(string $text, string $line, string $message = ''): void
    {
        $this->assertStringContainsString(self::compact($line), self::compact($text), $message !== '' ? $message : "The PDF should show: {$line}");
    }

    private static function compact(string $text): string
    {
        return (string) preg_replace('/\s+/u', '', $text);
    }

    protected static function normalise(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
