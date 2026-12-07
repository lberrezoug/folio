{{-- Cabinet cover: solid background (set by the engine), title at the bottom of the page. --}}
<div style="padding: 24mm 22mm; font-family: body;">
@if ($brand->logoOnDark)
<div><img src="{{ $brand->logoOnDark }}" style="height: 16mm;"></div>
@else
<div style="font-family: display; font-weight: bold; font-size: 30pt; color: #ffffff;">{{ $brand->monogram }}<span style="color: {{ $brand->accent }};">.</span></div>
@endif
<div style="height: 100mm;"></div>
<div style="font-size: 9pt; letter-spacing: 3pt; text-transform: uppercase; color: {{ $brand->soft }};">{{ $kicker }}</div>
<div style="height: 5mm;"></div>
<div style="font-family: display; font-weight: bold; font-size: 32pt; line-height: 1.12; color: #ffffff;">{{ $title }}</div>
<div style="border-top: 1pt solid {{ $brand->accent }}; width: 30mm; margin: 9mm 0;"></div>
<div style="font-size: 10pt; color: #dfe4ec; line-height: 1.6;">{{ $clientLine }}<br>{{ $referenceLine }}</div>
<div style="height: 16mm;"></div>
<div style="font-size: 8.5pt; color: #dfe4ec;">{{ $brand->holderName }}@if (filled($brand->activity)) — {{ $brand->activity }}@endif</div>
</div>
