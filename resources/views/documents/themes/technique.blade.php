@include('documents.themes.base')
{{-- Technical Workshop theme: sans-serif, black rules, monospaced labels. --}}
body { font-family: body; font-size: 9.5pt; line-height: 1.5; color: #1B1F24; }
.sec { margin: 16pt 0 0 0; border-top: 1.2pt solid #1B1F24; padding-top: 4pt; }
.secn { font-family: mono; font-size: 8.5pt; color: {{ $brand->accent }}; letter-spacing: 1pt; }
h1 { font-family: display; font-size: 19pt; color: #1B1F24; margin: 2pt 0 8pt 0; letter-spacing: -0.3pt; }
h2, h3, h4 { font-family: display; color: #1B1F24; font-size: 12pt; }
.small { font-size: 8pt; color: #5d6670; }
table.grid th { font-family: mono; font-weight: normal; font-size: 7.5pt; letter-spacing: 0.6pt; text-transform: uppercase; color: #5d6670; text-align: left; padding: 5pt 6pt; border-top: 1.2pt solid #1B1F24; border-bottom: 0.5pt solid #1B1F24; }
table.grid td { padding: 6pt 6pt; border-bottom: 0.5pt solid #d5dadf; font-size: 9pt; }
td.ph { font-weight: bold; }
.phn { font-family: mono; font-weight: normal; color: {{ $brand->accent }}; }
table.kpis { margin: 10pt 0; }
table.kpis td { padding: 9pt 11pt; border: 0.5pt solid #1B1F24; }
.kpi { font-family: display; font-size: 22pt; color: {{ $brand->accent }}; letter-spacing: -0.5pt; }
.kpil { font-family: mono; font-size: 7.5pt; color: #5d6670; text-transform: uppercase; letter-spacing: 0.5pt; }
.box { background-color: {{ $brand->soft }}; padding: 10pt 12pt; margin: 10pt 0; }
.boxt { font-family: mono; font-size: 7.5pt; letter-spacing: 1pt; text-transform: uppercase; color: {{ $brand->accent }}; margin-bottom: 3pt; }
table.total td { padding: 8pt 6pt; font-family: display; font-size: 12pt; background-color: #1B1F24; color: #ffffff; }
table.steps { margin: 6pt 0 14pt 0; }
table.steps td { padding: 9pt 11pt; border-left: 2pt solid {{ $brand->accent }}; background-color: {{ $brand->soft }}; font-size: 9pt; }
.stepd { font-family: mono; font-size: 8pt; color: {{ $brand->accent }}; text-transform: uppercase; letter-spacing: 0.6pt; }
table.sign { margin-top: 14pt; }
table.sign td { padding: 10pt 12pt; border: 0.5pt solid #1B1F24; font-size: 9pt; }
table.hf td { color: #5d6670; font-family: mono; font-size: 7pt; letter-spacing: 0.4pt; }
