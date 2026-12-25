<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\Pdf\PdfRenderer;
use App\Services\Pdf\VerificationPdfData;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report downloads: CSV for spreadsheets and a US Letter PDF. Both hold
 * counts only, never patient details.
 */
final class ReportExporter
{
    /**
     * @param  array{title: string, period: string, columns: list<string>, rows: list<list<string|int|float|null>>}  $table
     */
    public function csv(array $table, string $fileName): StreamedResponse
    {
        return response()->streamDownload(function () use ($table): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            // A byte-order mark so spreadsheet programs read the file as UTF-8.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $table['columns'], escape: '');
            foreach ($table['rows'] as $row) {
                fputcsv($out, array_map(self::csvCell(...), $row), escape: '');
            }
            fclose($out);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @param  array{title: string, period: string, columns: list<string>, rows: list<list<string|int|float|null>>}  $table
     * @param  list<string>  $scope  the filters that applied, e.g. "Practice: Northside Dental"
     */
    public function pdf(array $table, array $scope, User $generatedBy, string $fileName): Response
    {
        $mpdf = PdfRenderer::make('L');
        $mpdf->SetTitle($table['title'].', '.$table['period']);
        $mpdf->SetAuthor('Lumora Healthcare');
        $mpdf->SetCreator('Lumora Verification');

        $view = [
            'table' => $table,
            'scope' => $scope,
            'generatedBy' => $generatedBy->name,
            'generatedAt' => VerificationPdfData::dateTime(now()),
            'logo' => resource_path('pdf/lumora-logo.svg'),
        ];
        $mpdf->SetHTMLHeader(view('pdf.partials.report-header', $view)->render());
        $mpdf->SetHTMLFooter(view('pdf.partials.report-footer', $view)->render());
        $mpdf->WriteHTML(view('pdf.report', $view)->render());
        $contents = $mpdf->Output('', Destination::STRING_RETURN);

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($contents),
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $fileName),
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * A cell as text a spreadsheet won't run as a formula: text starting with
     * =, +, - or @ gets a leading apostrophe. Numbers are written as they are.
     */
    private static function csvCell(string|int|float|null $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            // Rates and averages always with one decimal place, e.g. 75.0.
            return number_format($value, 1, '.', '');
        }

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
