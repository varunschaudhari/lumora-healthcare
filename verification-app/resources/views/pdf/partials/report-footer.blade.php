{{-- Printed at the bottom of every report page. {PAGENO} and {nbpg} are filled in by mPDF. --}}
<table width="100%" style="border-collapse: collapse; border-top: 0.4pt solid #BFD0CE; font-family: dejavusanscondensed; font-size: 7.5pt; color: #51686B;">
    <tr>
        <td width="80%" style="padding-top: 3pt;">Generated {{ $generatedAt }} by {{ $generatedBy }}. Counts only; no patient details.</td>
        <td width="20%" style="text-align: right; padding-top: 3pt;">Page {PAGENO} of {nbpg}</td>
    </tr>
</table>
