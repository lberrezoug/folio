<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ __('client_documents.time_sheet.title', ['month' => $month]) }}</title>
    <style>
@include('pdf.partials.styles')
        .total td { font-weight: bold; }
    </style>
</head>
<body>
@include('pdf.partials.letterhead')

    <h1>{{ mb_strtoupper(__('client_documents.time_sheet.title', ['month' => $month])) }}</h1>
    <p>{{ __('client_documents.common.client', ['name' => $client]) }}@if ($reference !== '') — {{ __('client_documents.time_sheet.reference', ['reference' => $reference]) }}@endif</p>

    <table class="lines">
        <thead>
            <tr><th>{{ __('client_documents.time_sheet.col_date') }}</th><th>{{ __('client_documents.time_sheet.col_activity') }}</th><th class="num">{{ __('client_documents.time_sheet.col_days') }}</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr><td>{{ $row['date'] }}</td><td>{{ $row['activity'] }}</td><td class="num">{{ $row['days'] }}</td></tr>
            @endforeach
            <tr class="total"><td colspan="2">{{ __('client_documents.time_sheet.total') }}</td><td class="num">{{ $totalDays }}</td></tr>
        </tbody>
    </table>

    <p>{{ __('client_documents.time_sheet.validated_by', ['name' => $validatedBy ?? '']) }}@if ($validatedOn){{ __('client_documents.time_sheet.validated_on', ['date' => $validatedOn]) }}@endif</p>
</body>
</html>
