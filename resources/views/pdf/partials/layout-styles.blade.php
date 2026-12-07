@if ($logoSize === 'small')
        .logo { max-height: 14mm; max-width: 38mm; }
@elseif ($logoSize === 'large')
        .logo { max-height: 30mm; max-width: 70mm; }
@endif
@if ($wordsBeside)
        .summary { margin-top: 4mm; }
        .summary td { vertical-align: top; }
        .summary .words { width: 52%; padding-right: 4mm; }
        .summary .words .mentions { margin-top: 0; }
        .summary .total { white-space: nowrap; margin-top: 0; }
@endif
@if ($wordsBeside && $paymentFirst)
        .summary .words .terms { margin: 0 0 3mm 0; }
@endif
@if ($layoutStyle === 'modern')
        .header { border-top: 5mm solid {{ $color }}; }
        .header td { padding-top: 4mm; }
        .title { border: 0; }
        .heading { font-size: 19pt; }
        .client { border: 0; border-left: 3px solid {{ $color }}; }
        .total { background: {{ $color }}; color: #ffffff; padding: 2mm; }
        /* Beside the words, the cell is as tall as them: the color stays around the amount. */
        .summary .total { background: none; padding: 0; }
        .summary .amount { background: {{ $color }}; padding: 2mm; }
@elseif ($layoutStyle === 'minimal')
        .identity-name, .heading { color: #111827; }
        .title { border-top: 0; border-bottom: 1px solid #111827; }
        .client { border: 0; padding-left: 0; }
        .lines th { background: #ffffff; color: #111827; border-bottom: 1px solid #111827; }
@elseif ($layoutStyle === 'detailed')
@php($headerPull = ['narrow' => 4, 'wide' => 16][$margins] ?? 10)
        {{-- The header sits in the top margin of the first page (8 mm from the edge), the logo and the identity block are centred on each other. --}}
        .header { margin-top: -{{ $headerPull }}mm; }
        .header td { text-align: {{ $logoPosition === 'right' ? 'left' : 'right' }}; border-bottom: 1px solid #d1d5db; padding-bottom: 3mm; }
        .header .identity { width: 50%; }
        .header .logo-cell { text-align: {{ $logoPosition === 'right' ? 'right' : 'left' }}; }
        .identity-name { color: #111827; }
        .title { border: 0; margin-top: 2mm; }
        .title .rule { width: 12%; }
        .title .rule div { border-top: 1px solid #9ca3af; height: 0; }
        .title .heading { text-align: center; color: #111827; }
        .subtitle { text-align: center; }
        .parties { margin-top: 4mm; }
        .parties .party { width: 55%; }
        .parties .dates { padding: {{ $clientPosition === 'right' ? '0 4mm 0 0' : '0 0 0 4mm' }}; }
        .parties .client { margin: 0; border: 0; padding: 0; }
        .client-name { color: {{ $color }}; }
        .lines th, .lines td { border: 1px solid #d1d5db; }
        .lines th { background: #f3f4f6; color: #111827; }
        .summary .total { border-top: 1px solid #d1d5db; border-bottom: 1px solid #d1d5db; padding: 2mm 0; }
@endif
{{-- Explicit choices come after the style rules so that they win. --}}
@if ($logoVertical === 'middle')
        .header td { vertical-align: middle; }
@endif
@if ($identitySize !== 'normal')
        .header .identity { font-size: {{ $identitySize === 'small' ? '90' : '80' }}%; }
        .header .identity-name { font-size: {{ $identitySize === 'small' ? '10.5' : '9.5' }}pt; }
@endif
@if ($identitySpacing !== 'normal')
        .header .identity div { line-height: {{ $identitySpacing === 'compact' ? '1.25' : '1.05' }}; }
@endif
@if ($logoPosition === 'center')
        .header td { text-align: center; }
@endif
@if ($detailsAlign !== 'auto')
        .header .identity { text-align: {{ $detailsAlign }}; }
@endif
@if ($titleAlign !== 'auto')
        .title .heading { text-align: {{ $titleAlign }}; }
@endif
@if ($clientPosition === 'left')
        .client { margin-left: 0; margin-right: 40%; }
@elseif ($clientPosition === 'right')
        .client { margin-left: 40%; margin-right: 0; }
@endif
@if ($layoutStyle === 'detailed' && $clientPosition !== 'auto')
        .parties .client { margin: 0; }
@endif
@if ($datesAlign !== 'auto')
        .dates { text-align: {{ $datesAlign }}; }
@endif
@if ($datesTable)
        .title .meta, .parties .meta { width: auto; margin-left: {{ $datesAlign === 'left' ? '0' : 'auto' }}; margin-right: {{ $datesAlign === 'center' ? 'auto' : '0' }}; }
        .meta th { text-align: left; font-weight: normal; color: #4b5563; padding: 0 3mm 0 0; }
        .meta td { text-align: right; padding: 0; white-space: nowrap; }
@endif
@if ($footer)
        .layout-footer { position: fixed; bottom: -12mm; left: 0; right: 0; text-align: center; font-size: 8pt; color: #4b5563; }
@endif
{{-- The line under the title of a credit note reads as text, not as a second title. --}}
        .heading div { font-size: {{ ['small' => '8.5', 'normal' => '9.5', 'large' => '10.5'][$textSize] }}pt; font-weight: normal; }
{{-- Page options: only a choice other than the default adds rules. --}}
@if ($textSize !== 'normal')
@php($small = $textSize === 'small')
        body { font-size: {{ $small ? '8.5' : '10.5' }}pt; }
        .identity-name { font-size: {{ $small ? '10.7' : '13.3' }}pt; }
        .heading { font-size: {{ $layoutStyle === 'modern' ? ($small ? '17' : '21') : ($small ? '11.6' : '14.4') }}pt; }
        .total { font-size: {{ $small ? '9.8' : '12.2' }}pt; }
        .layout-footer { font-size: {{ $small ? '7' : '9' }}pt; }
@endif
@if ($margins === 'narrow')
        @page { margin: 12mm 10mm 17mm 10mm; }
@elseif ($margins === 'wide')
        @page { margin: 24mm 22mm 24mm 22mm; }
@endif
@if ($spacing !== 'normal')
@php($compact = $spacing === 'compact')
        body { line-height: {{ $compact ? '1.2' : '1.5' }}; }
@if ($layoutStyle === 'detailed')
        .title { margin-top: {{ $compact ? '1mm' : '4mm' }}; }
        .parties { margin-top: {{ $compact ? '2mm' : '7mm' }}; }
@else
        .title { margin-top: {{ $compact ? '5mm' : '11mm' }}; }
        .client { margin-top: {{ $blockGap }}; }
@endif
        .subject { margin-top: {{ $blockGap }}; }
        .lines { margin-top: {{ $compact ? '2mm' : '6mm' }}; }
        .lines th, .lines td { padding: {{ $compact ? '1mm' : '3mm' }} 2mm; }
        .total, .summary { margin-top: {{ $compact ? '2mm' : '6mm' }}; }
        .mentions { margin-top: {{ $compact ? '2mm' : '5mm' }}; }
        .terms { margin-top: {{ $blockGap }}; }
@endif
@if ($descriptionWidth !== 'auto')
        .lines .description { width: {{ ['narrow' => 40, 'medium' => 50, 'wide' => 60][$descriptionWidth] }}%; }
@endif
