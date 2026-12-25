{{-- Printed at the top of every page. --}}
<table width="100%" style="border-collapse: collapse; border-bottom: 0.8pt solid #0C3B3D; font-family: dejavusanscondensed;">
    <tr>
        <td width="58%" style="vertical-align: middle; padding-bottom: 4pt;">
            <img src="{{ $logo }}" width="9mm" height="9mm" style="vertical-align: middle;" />
            <span style="font-size: 13pt; font-weight: bold; color: #0C3B3D;">&nbsp;Lumora</span>
            <span style="font-size: 10pt; color: #51686B;">Healthcare</span>
        </td>
        <td width="42%" style="text-align: right; vertical-align: middle; padding-bottom: 4pt;">
            <div style="font-size: 9.5pt; font-weight: bold; color: #0F2A2E;">{{ $data['practice'] }}</div>
            <div style="font-size: 8pt; color: #51686B;">{{ $data['record_number'] }} &middot; PDF v{{ $versionNo }}</div>
        </td>
    </tr>
</table>
