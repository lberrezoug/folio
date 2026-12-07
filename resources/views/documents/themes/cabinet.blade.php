@include('documents.themes.base')
{{-- Cabinet theme: editorial, serif titles, rules in the accent color. --}}
body { font-family: body; font-size: 10pt; line-height: 1.5; color: #1c2430; }
.sec { display: none; }
h1 { font-family: display; font-weight: bold; font-size: 21pt; color: {{ $brand->primary }}; margin: 16pt 0 8pt 0; border-bottom: 0.6pt solid {{ $brand->accent }}; padding-bottom: 5pt; }
h2, h3, h4 { font-family: display; font-weight: bold; color: {{ $brand->primary }}; font-size: 13pt; }
.small { font-size: 8.5pt; color: #5b6573; }
table.grid th { background-color: {{ $brand->primary }}; color: #ffffff; font-weight: bold; font-size: 8.5pt; text-align: left; padding: 6pt 7pt; }
table.grid td { padding: 6pt 7pt; border-bottom: 0.5pt solid #d9d3c7; font-size: 9pt; }
td.ph { font-weight: bold; color: {{ $brand->primary }}; }
.phn { color: {{ $brand->accent }}; }
table.kpis { margin: 10pt 0; }
table.kpis td { padding: 10pt 12pt; background-color: {{ $brand->soft }}; }
.kpi { font-family: display; font-size: 24pt; font-weight: bold; color: {{ $brand->accent }}; }
.kpil { font-size: 8.5pt; color: #5b6573; }
.box { background-color: {{ $brand->soft }}; border-left: 3pt solid {{ $brand->accent }}; padding: 10pt 12pt; margin: 10pt 0; }
.boxt { font-size: 7.5pt; font-weight: bold; letter-spacing: 1pt; text-transform: uppercase; color: {{ $brand->accent }}; margin-bottom: 3pt; }
table.total td { padding: 8pt 7pt; font-weight: bold; font-size: 11.5pt; color: {{ $brand->primary }}; border-top: 1.5pt solid {{ $brand->primary }}; }
table.steps { margin: 6pt 0 14pt 0; }
table.steps td { padding: 9pt 11pt; border-top: 2pt solid {{ $brand->primary }}; background-color: {{ $brand->soft }}; font-size: 9pt; }
.stepd { font-family: display; font-weight: bold; font-size: 12pt; color: {{ $brand->accent }}; }
table.sign { margin-top: 14pt; }
table.sign td { padding: 10pt 12pt; border: 0.5pt solid #d9d3c7; font-size: 9pt; }
table.hf td { color: #5b6573; }
