<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $heading }}</title>
    <style>
@include('pdf.partials.styles')
        .terms p { margin: 0 0 3mm; text-align: justify; }
    </style>
</head>
<body>
@include('pdf.partials.letterhead')
    <table class="title">
        <tr>
            <td class="heading">{{ $heading }}</td>
        </tr>
    </table>

    {{-- Body rendered by Twig then sanitized (TemplateSource::sanitizeHtml) in TermsPdf. --}}
    <div class="terms">{{ $body }}</div>
</body>
</html>
