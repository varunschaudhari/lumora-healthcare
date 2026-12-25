{{--
    The coverage table. Restrictions and notes can be long, so they print on a
    full-width row under their category instead of in a narrow column.
--}}
<h2>{{ $section['title'] }}</h2>
<table class="coverage">
    <thead>
        <tr>
            <th>Category</th>
            <th>Coverage</th>
            <th>Waiting period</th>
            <th>Frequency</th>
            <th>Remaining</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($section['rows'] as $row)
            <tr>
                <td class="category">{{ $row['category'] }}</td>
                <td>@include('pdf.partials.value', ['value' => $row['coverage']])</td>
                <td>@include('pdf.partials.value', ['value' => $row['waiting_period']])</td>
                <td>@include('pdf.partials.value', ['value' => $row['frequency']])</td>
                <td>@include('pdf.partials.value', ['value' => $row['remaining']])</td>
            </tr>
            @if ($row['restrictions'] !== null)
                <tr>
                    <td></td>
                    <td colspan="4" class="restrictions"><b>Restrictions and notes:</b> {!! nl2br(e($row['restrictions']), false) !!}</td>
                </tr>
            @endif
        @endforeach
    </tbody>
</table>
