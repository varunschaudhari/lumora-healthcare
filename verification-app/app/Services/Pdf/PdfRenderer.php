<?php

namespace App\Services\Pdf;

use Carbon\CarbonInterface;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Turns a verification's PDF data (VerificationPdfData) into a US Letter
 * PDF with mPDF: Lumora header with the practice name on every page, and a
 * footer with the record number, version and "Page X of Y". Outside
 * production every page is stamped SAMPLE DATA.
 *
 * mPDF is pure PHP, so this works on shared hosting without a browser or
 * system binaries. Every value is escaped by Blade before mPDF sees it.
 */
final class PdfRenderer
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function render(array $data, int $versionNo, CarbonInterface $generatedAt, string $generatedBy): string
    {
        $view = [
            'data' => $data,
            'versionNo' => $versionNo,
            'generatedAt' => VerificationPdfData::dateTime($generatedAt),
            'generatedBy' => $generatedBy,
            'logo' => resource_path('pdf/lumora-logo.svg'),
        ];

        $mpdf = self::make();

        // Document properties carry no patient details.
        $mpdf->SetTitle($data['record_number'].' v'.$versionNo);
        $mpdf->SetAuthor('Lumora Healthcare');
        $mpdf->SetCreator('Lumora Verification');

        $mpdf->SetHTMLHeader(view('pdf.partials.header', $view)->render());
        $mpdf->SetHTMLFooter(view('pdf.partials.footer', $view)->render());
        $mpdf->WriteHTML(view('pdf.verification', $view)->render());

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * An mPDF document set up the app's way: US Letter, the app's font
     * without ligatures, a working folder outside the code, and the SAMPLE
     * DATA stamp outside production. Used for verification and report PDFs.
     */
    public static function make(string $orientation = 'P'): Mpdf
    {
        // Without OpenType layout the font doesn't join "fi" or "ff" into one
        // ligature character, so copied text and screen readers get plain letters.
        /** @var array<string, array<string, mixed>> $fonts */
        $fonts = (new FontVariables)->getDefaults()['fontdata'];
        $fonts['dejavusanscondensed']['useOTL'] = 0;

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'Letter',
            'orientation' => $orientation,
            'margin_left' => 16,
            'margin_right' => 16,
            'margin_top' => 30,
            'margin_bottom' => 22,
            'margin_header' => 10,
            'margin_footer' => 9,
            'fontdata' => $fonts,
            'default_font' => 'dejavusanscondensed',
            'default_font_size' => 9,
            'tempDir' => (string) config('lumora.pdf.temp_dir'),
        ]);

        if ((bool) config('lumora.pdf.sample_stamp')) {
            $mpdf->SetWatermarkText('SAMPLE DATA', 0.1);
            $mpdf->showWatermarkText = true;
        }

        return $mpdf;
    }
}
