{{-- Technical Workshop cover: side band in the main color. Heights carried by the cells. --}}
<table style="font-family: body;"><tr>
<td style="width: 62mm; height: 297mm; background-color: {{ $brand->primary }}; vertical-align: top; padding: 22mm 10mm 0 10mm;">
  <table><tr><td style="height: 232mm; vertical-align: top;">
@if ($brand->logoOnDark)
    <img src="{{ $brand->logoOnDark }}" style="height: 16mm;">
@else
    <table style="width: 22mm;"><tr><td style="font-family: display; font-size: 26pt; color: #ffffff; border: 1.5pt solid #ffffff; text-align: center; padding: 3mm 0;">{{ $brand->monogram }}</td></tr></table>
@endif
  </td></tr>
  <tr><td style="font-family: mono; font-size: 7.5pt; color: #ffffff; line-height: 1.8; letter-spacing: 0.5pt; text-transform: uppercase;">{{ $brand->holderName }}@if (filled($brand->activity))<br>{{ $brand->activity }}@endif</td></tr></table>
</td>
<td style="vertical-align: top; padding: 104mm 18mm 0 16mm;">
  <div style="font-family: mono; font-size: 8.5pt; letter-spacing: 2pt; text-transform: uppercase; color: {{ $brand->accent }};">{{ $kicker }}</div>
  <div style="font-family: display; font-size: 29pt; line-height: 1.1; color: #1B1F24; letter-spacing: -0.8pt; padding-top: 6mm;">{{ $title }}</div>
  <table>
    <tr><td colspan="2" style="height: 16mm;"></td></tr>
    <tr><td style="font-family: mono; font-size: 7.5pt; color: #5d6670; text-transform: uppercase; letter-spacing: 0.6pt; width: 28mm; padding: 5pt 0; border-top: 0.5pt solid #1B1F24; vertical-align: top;">Client</td><td style="font-size: 9pt; padding: 5pt 0; border-top: 0.5pt solid #1B1F24; color: #1B1F24;">{{ $clientLine }}</td></tr>
    <tr><td style="font-family: mono; font-size: 7.5pt; color: #5d6670; text-transform: uppercase; letter-spacing: 0.6pt; width: 28mm; padding: 5pt 0; border-top: 0.5pt solid #1B1F24; vertical-align: top;">Référence</td><td style="font-size: 9pt; padding: 5pt 0; border-top: 0.5pt solid #1B1F24; color: #1B1F24;">{{ $referenceLine }}</td></tr>
  </table>
</td>
</tr></table>
