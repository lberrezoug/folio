<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: {{ $margins['top'] }} {{ $margins['right'] }} {{ $margins['bottom'] }} {{ $margins['left'] }}; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1f2937; }
        .fe { overflow: hidden; }
        .band { position: relative; page-break-inside: avoid; }
        .free-table { border-collapse: collapse; width: 100%; }
        .free-table th { padding: 1.5mm 2mm; font-weight: bold; }
        .free-table td { padding: 1.5mm 2mm; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .free-table .description { white-space: pre-line; }
        .draft { position: fixed; top: 110mm; left: 0; right: 0; text-align: center; font-size: 40pt; color: #f3f4f6; transform: rotate(-30deg); z-index: -1; }
    </style>
@if ($extraFonts !== '')
    <style>{!! $extraFonts !!}</style>
@endif
</head>
<body>
@if ($isDraft)
    <div class="draft">{{ __('client_documents.common.draft_watermark') }}</div>
@endif
@foreach ($repeated as $block)
@include('pdf.partials.free-block', ['block' => $block])
@endforeach
@foreach ($first as $block)
@include('pdf.partials.free-block', ['block' => $block])
@endforeach
@if ($table)
    <div id="el-{{ $table['id'] }}" style="{{ $table['style'] }}">
        <table class="free-table" style="{{ $table['borderStyle'] }}">
            <thead>
                <tr>
                    @foreach ($table['columns'] as $column)
                        <th style="{{ $column['style'] }} {{ $table['headerStyle'] }}">{{ $column['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($table['rows'] as $row)
                    <tr>
                        @foreach ($table['columns'] as $column)
                            <td @if ($column['key'] === 'description') class="description" @endif style="{{ $column['style'] }}">{{ $row[$column['key']] ?? '' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@foreach ($bands as $band)
    <div class="band" style="{{ $band['style'] }}">
        @foreach ($band['blocks'] as $block)
@include('pdf.partials.free-block', ['block' => $block])
        @endforeach
    </div>
@endforeach
</body>
</html>
