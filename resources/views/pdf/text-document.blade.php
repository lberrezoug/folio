<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $heading }}</title>
    <style>
@include('pdf.partials.styles')
        .body p { margin: 0 0 3mm; text-align: justify; }
        .body ul, .body ol { margin: 0 0 3mm 6mm; }
    </style>
</head>
<body>
@include('pdf.partials.letterhead')

    <table class="title">
        <tr>
            <td class="heading">{{ $heading }}</td>
            <td class="dates">
                @if ($issuedOn)
                    <div>{{ __('client_documents.common.date', ['date' => $issuedOn]) }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="subject">{{ $title }}</div>

    {{-- Text document (formal notice, mission documents): body rendered by Twig, then sanitized (TemplateSource::sanitizeHtml) by the caller. --}}
    <div class="body">{{ $body }}</div>
</body>
</html>
