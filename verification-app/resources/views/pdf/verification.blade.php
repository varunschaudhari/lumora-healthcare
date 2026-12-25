{{--
    A verification PDF, short or full form. Rendered by App\Services\Pdf\PdfRenderer
    from VerificationPdfData only: it must print nothing that isn't in $data,
    so each stored version can be explained from its saved data.
--}}
<html>
<head>
<style>
    body { font-family: dejavusanscondensed; font-size: 9pt; color: #0F2A2E; line-height: 1.35; }
    .eyebrow { font-size: 8pt; color: #51686B; font-weight: bold; }
    .title { font-size: 17pt; font-weight: bold; color: #0C3B3D; }
    table.summary { width: 100%; border-collapse: collapse; margin-bottom: 4pt; }
    table.summary td { vertical-align: bottom; }
    .chip { font-size: 8.5pt; font-weight: bold; padding: 3pt 7pt; background-color: #E6F0EF; color: #0C3B3D; }
    /* A heading never sits alone at the bottom of a page, and a label stays with its value. */
    h2 { font-size: 10.5pt; color: #0C3B3D; margin: 13pt 0 4pt 0; padding-bottom: 2pt; border-bottom: 0.8pt solid #BFD0CE; page-break-after: avoid; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid td { padding: 3pt 4pt 3pt 0; vertical-align: top; border-bottom: 0.4pt solid #E3EAE9; }
    td.label, div.label { font-size: 7.5pt; font-weight: bold; color: #51686B; }
    td.label { width: 19%; }
    td.value { width: 31%; }
    div.field { padding: 3pt 0 4pt 0; border-bottom: 0.4pt solid #E3EAE9; page-break-inside: avoid; }
    div.label { margin-bottom: 1pt; }
    .muted { color: #7A8C8E; }
    table.coverage { width: 100%; border-collapse: collapse; }
    table.coverage th { font-size: 7.5pt; color: #51686B; text-align: left; padding: 3pt 4pt 3pt 0; border-bottom: 0.8pt solid #BFD0CE; }
    table.coverage td { padding: 3pt 4pt 3pt 0; vertical-align: top; border-bottom: 0.4pt solid #E3EAE9; }
    table.coverage td.category { font-weight: bold; width: 17%; }
    table.coverage td.restrictions { font-size: 8.5pt; padding-top: 0; }
</style>
</head>
<body>
    <table class="summary">
        <tr>
            <td>
                <div class="eyebrow">Dental insurance verification &middot; {{ $data['form'] }}</div>
                <div class="title">{{ $data['record_number'] }}</div>
            </td>
            <td style="text-align: right;">
                <span class="chip">Status: {{ $data['status'] }}</span>
                @if ($data['eligibility'] !== null)
                    &nbsp;<span class="chip">Eligibility: {{ $data['eligibility'] }}</span>
                @endif
            </td>
        </tr>
    </table>

    @foreach ($data['sections'] as $section)
        @if ($section['type'] === 'coverage')
            @include('pdf.partials.coverage', ['section' => $section])
        @else
            @include('pdf.partials.fields', ['section' => $section])
        @endif
    @endforeach
</body>
</html>
