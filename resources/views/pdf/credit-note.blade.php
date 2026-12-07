<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $heading }}</title>
    <style>
@include('pdf.partials.styles')
@include('pdf.partials.layout-styles')
    </style>
</head>
<body>
@include('pdf.partials.letterhead')

@include('pdf.partials.title-client', ['subtitle' => $scope])

    <div class="subject">{{ __('client_documents.credit_note.reason', ['reason' => $reason]) }}</div>

    <table class="lines">
        <thead>
            <tr>
                <th>{{ __('client_documents.common.col_description') }}</th>
                <th class="num">{{ __('client_documents.common.col_total') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="description">{{ $description }}</td>
                <td class="num">{{ $lineTotal }}</td>
            </tr>
        </tbody>
    </table>

@include('pdf.partials.summary', ['totalLine' => $totalLine])
@include('pdf.partials.stamp')
    @if ($footer)
        <div class="layout-footer">{{ $footer }}</div>
    @endif
</body>
</html>
