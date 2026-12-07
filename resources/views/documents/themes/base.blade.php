{{-- Rules shared by the themes. mPDF: no flex or grid, heights carried by the cells. --}}
p { margin: 0 0 8pt 0; }
ul, ol { margin: 0 0 8pt 0; padding-left: 14pt; }
li { margin-bottom: 3pt; }
.num { text-align: right; }
table { width: 100%; border-collapse: collapse; }
h1 { page-break-after: avoid; }
h2, h3, h4 { page-break-after: avoid; margin: 10pt 0 4pt 0; }
table.grid { margin: 8pt 0 12pt 0; page-break-inside: avoid; }
table.grid td, table.steps td, table.kpis td, table.sign td { vertical-align: top; }
table.kpis, table.steps, table.sign, table.total, .box { page-break-inside: avoid; }
table.kpis td.gap, table.steps td.gap, table.sign td.gap { width: 4mm; background-color: #ffffff; border: none; padding: 0; }
table.hf td { font-size: 8pt; }
.body table { margin: 6pt 0 10pt 0; }
.body th { text-align: left; font-size: 8.5pt; padding: 5pt 6pt; border-bottom: 0.8pt solid #1c2430; }
.body td { padding: 5pt 6pt; border-bottom: 0.5pt solid #d9d9d9; vertical-align: top; font-size: 9pt; }
.champ-manuel { background-color: #FFE08A; color: #5c3d00; }
