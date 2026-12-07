<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Registre des traitements</title>
    <style>
@include('pdf.partials.styles')
        .activity { margin-top: 6mm; page-break-inside: avoid; }
        .activity h2 { font-size: 11pt; margin: 0 0 2mm 0; }
        .activity th { width: 45mm; text-align: left; vertical-align: top; padding: 1.5mm 2mm; background: #f3f4f6; }
        .activity td { vertical-align: top; padding: 1.5mm 2mm; border-bottom: 1px solid #e5e7eb; }
    </style>
</head>
<body>
@include('pdf.partials.letterhead')

    <h1>REGISTRE DES TRAITEMENTS</h1>
    <p>Données à caractère personnel — loi 18-07 modifiée. Responsable du traitement : {{ $controller }}. État au {{ $date }}.</p>

    @foreach ($activities as $activity)
        <div class="activity">
            <h2>{{ $loop->iteration }}. {{ $activity['name'] }}</h2>
            <table>
                @foreach ($activity['rows'] as $label => $value)
                    <tr><th>{{ $label }}</th><td>{{ $value }}</td></tr>
                @endforeach
            </table>
        </div>
    @endforeach
</body>
</html>
