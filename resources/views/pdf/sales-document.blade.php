<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $heading }}</title>
    <style>
@include('pdf.partials.styles')
@include('pdf.partials.layout-styles')
        .signature { margin-top: {{ $signatureGap }}; border: 1px solid #d1d5db; height: 32mm; padding: 3mm; }
        .proforma-note { margin-top: {{ $blockGap }}; font-weight: bold; text-align: center; }
    </style>
</head>
<body>
@include('pdf.partials.letterhead')
@include('pdf.partials.title-client')

    <div class="subject">{{ __('client_documents.common.subject', ['subject' => $subject]) }}</div>

    <table class="lines">
        <thead>
            <tr>
                @if ($showLineNumbers)
                    <th>N°</th>
                @endif
                <th>{{ __('client_documents.common.col_description') }}</th>
                <th>{{ __('client_documents.common.col_quantity') }}</th>
                <th>{{ __('client_documents.common.col_unit') }}</th>
                <th class="num">{{ __('client_documents.common.col_unit_price') }}</th>
                <th class="num">{{ __('client_documents.common.col_total') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @if ($showLineNumbers)
                        <td>{{ $row['number'] }}</td>
                    @endif
                    <td class="description">{{ $row['description'] }}</td>
                    <td class="num">{{ $row['quantity'] }}</td>
                    <td>{{ $row['unit'] }}</td>
                    <td class="num">{{ $row['unitPrice'] }}</td>
                    <td class="num">{{ $row['total'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

@include('pdf.partials.summary', ['totalLine' => $totalLine, 'termsView' => 'pdf.partials.sales-terms'])

    @if (! $isQuote)
        <div class="proforma-note">{{ __('client_documents.sales.proforma_note') }}</div>
    @elseif ($showSignatureBox)
        <div class="signature">{{ __('client_documents.sales.signature') }}</div>
    @endif
@include('pdf.partials.stamp')
    @if ($footer)
        <div class="layout-footer">{{ $footer }}</div>
    @endif
</body>
</html>
