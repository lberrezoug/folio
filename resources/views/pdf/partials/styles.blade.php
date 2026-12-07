        @page { margin: 18mm 16mm 20mm 16mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1f2937; line-height: 1.35; }
        table { border-collapse: collapse; width: 100%; }
        .muted { color: #4b5563; }
        .header td { vertical-align: top; }
        .logo { max-height: 22mm; max-width: 55mm; }
        .identity-name { font-size: 12pt; font-weight: bold; color: {{ $color }}; }
        .title { margin-top: 8mm; border-top: 2px solid {{ $color }}; border-bottom: 2px solid {{ $color }}; padding: 2mm 0; }
        .title td { vertical-align: middle; }
        .heading { font-size: 13pt; font-weight: bold; color: {{ $color }}; }
        .dates { text-align: right; }
        .client { margin-top: 6mm; margin-left: 40%; padding: 3mm; border: 1px solid #d1d5db; }
        .client-name { font-weight: bold; }
        .subject { margin-top: 6mm; font-weight: bold; }
        .lines { margin-top: 4mm; }
        .lines th { background: {{ $color }}; color: #ffffff; font-weight: bold; padding: 2mm; text-align: left; }
        .lines td { padding: 2mm; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .lines .num { text-align: right; white-space: nowrap; }
        .lines .description { white-space: pre-line; }
        .total { margin-top: 4mm; text-align: right; font-size: 11pt; font-weight: bold; }
        .mentions { margin-top: 3mm; }
        .terms { margin-top: 6mm; }
        /* A page break falls between two blocks, never inside one. */
        .summary, .mentions, .terms, .signature { page-break-inside: avoid; }
        .draft { position: fixed; top: 110mm; left: 0; right: 0; text-align: center; font-size: 40pt; color: #f3f4f6; transform: rotate(-30deg); z-index: -1; }
