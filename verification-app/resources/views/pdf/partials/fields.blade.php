{{--
    A section of labelled values: short ones two to a row, then the wide
    (long free text) ones full width, as blocks that can run onto the next page.
--}}
@php
    $short = array_values(array_filter($section['fields'], fn (array $field): bool => ! $field['wide']));
    $wide = array_values(array_filter($section['fields'], fn (array $field): bool => $field['wide']));
@endphp
<h2>{{ $section['title'] }}</h2>
@if ($short !== [])
    <table class="grid">
        @foreach (array_chunk($short, 2) as $pair)
            <tr>
                @foreach ($pair as $field)
                    <td class="label">{{ $field['label'] }}</td>
                    <td class="value">@include('pdf.partials.value', ['value' => $field['value']])</td>
                @endforeach
                @if (count($pair) === 1)
                    <td class="label"></td>
                    <td class="value"></td>
                @endif
            </tr>
        @endforeach
    </table>
@endif
@foreach ($wide as $field)
    <div class="field">
        <div class="label">{{ $field['label'] }}</div>
        <div class="value">@include('pdf.partials.value', ['value' => $field['value']])</div>
    </div>
@endforeach
