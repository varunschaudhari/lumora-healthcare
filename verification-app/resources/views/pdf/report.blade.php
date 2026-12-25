{{-- A report as a US Letter (landscape) table. Counts only, never patient details. --}}
<html>
<head>
<style>
    body { font-family: dejavusanscondensed; font-size: 9pt; color: #0F2A2E; }
    .title { font-size: 16pt; font-weight: bold; color: #0C3B3D; }
    .scope { color: #51686B; margin: 2pt 0 10pt 0; }
    table.report { width: 100%; border-collapse: collapse; }
    table.report th { font-size: 8pt; color: #51686B; text-align: right; padding: 4pt 6pt; border-bottom: 0.8pt solid #BFD0CE; }
    table.report th.first, table.report td.first { text-align: left; }
    table.report td { text-align: right; padding: 4pt 6pt; border-bottom: 0.4pt solid #E3EAE9; }
    table.report tr.total td { font-weight: bold; border-top: 0.8pt solid #BFD0CE; }
    .empty { color: #7A8C8E; padding: 12pt 0; }
</style>
</head>
<body>
    <div class="title">{{ $table['title'] }}</div>
    <div class="scope">{{ $table['period'] }}@foreach ($scope as $item) &middot; {{ $item }}@endforeach</div>

    @if ($table['rows'] === [])
        <p class="empty">Nothing to show for these filters.</p>
    @else
        <table class="report">
            <thead>
                <tr>
                    @foreach ($table['columns'] as $i => $column)
                        <th class="{{ $i === 0 ? 'first' : '' }}">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($table['rows'] as $row)
                    <tr class="{{ is_string($row[0]) && str_starts_with($row[0], 'Total ') ? 'total' : '' }}">
                        @foreach ($row as $i => $cell)
                            <td class="{{ $i === 0 ? 'first' : '' }}">
                                @if ($cell === null)
                                    &mdash;
                                @elseif (is_float($cell))
                                    {{ number_format($cell, 1) }}
                                @elseif (is_int($cell))
                                    {{ number_format($cell) }}
                                @else
                                    {{ $cell }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
