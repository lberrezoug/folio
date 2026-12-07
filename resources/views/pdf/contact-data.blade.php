<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Données personnelles — {{ $fullName }}</title>
    <style>
@include('pdf.partials.styles')
        h2 { font-size: 11pt; margin: 6mm 0 2mm 0; }
        .facts th { width: 45mm; text-align: left; vertical-align: top; padding: 1.5mm 2mm; background: #f3f4f6; }
        .facts td { vertical-align: top; padding: 1.5mm 2mm; border-bottom: 1px solid #e5e7eb; }
    </style>
</head>
<body>
@include('pdf.partials.letterhead')

    <h1>DONNÉES PERSONNELLES DÉTENUES — {{ $fullName }}</h1>
    <p>Réponse à une demande d'accès (loi 18-07 modifiée). État au {{ $date }}.</p>

    <h2>Identité et coordonnées</h2>
    <table class="facts">
        @foreach ($identity as $label => $value)
            <tr><th>{{ $label }}</th><td>{{ $value }}</td></tr>
        @endforeach
    </table>

    <h2>Échanges</h2>
    @if ($interactions === [])
        <p>Aucun échange enregistré.</p>
    @else
        <table class="lines">
            <thead><tr><th>Date</th><th>Type</th><th>Compte rendu</th></tr></thead>
            <tbody>
                @foreach ($interactions as $row)
                    <tr><td>{{ $row['date'] }}</td><td>{{ $row['type'] }}</td><td>
                        {{ $row['resume'] }}
                        @if (! empty($row['compte_rendu']))
                            @foreach (['context', 'need', 'goal', 'constraints', 'next_step'] as $key)
                                @if (! empty($row['compte_rendu'][$key]))
                                    <br><strong>{{ __('interactions.minutes.fields.'.$key) }} :</strong> {{ $row['compte_rendu'][$key] }}
                                @endif
                            @endforeach
                            @if (! empty($row['compte_rendu']['participants']))
                                <br><strong>{{ __('interactions.minutes.fields.participants') }} :</strong> {{ collect($row['compte_rendu']['participants'])->map(fn ($p) => $p['name'].(empty($p['role']) ? '' : ' ('.$p['role'].')'))->implode(', ') }}
                            @endif
                            @if (! empty($row['compte_rendu']['decisions']))
                                <br><strong>{{ __('interactions.minutes.fields.decisions') }} :</strong> {{ collect($row['compte_rendu']['decisions'])->pluck('text')->implode(' ; ') }}
                            @endif
                            @if (! empty($row['compte_rendu']['actions']))
                                <br><strong>{{ __('interactions.minutes.fields.actions') }} :</strong> {{ collect($row['compte_rendu']['actions'])->pluck('what')->implode(' ; ') }}
                            @endif
                        @endif
                    </td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Opportunités</h2>
    @if ($opportunities === [])
        <p>Aucune opportunité.</p>
    @else
        <table class="lines">
            <thead><tr><th>Titre</th><th>Étape</th><th class="num">Montant estimé</th></tr></thead>
            <tbody>
                @foreach ($opportunities as $row)
                    <tr><td>{{ $row['titre'] }}</td><td>{{ $row['etape'] }}</td><td class="num">{{ $row['montant_estime'] ?? '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Documents qui le mentionnent</h2>
    @if ($documents === [])
        <p>Aucun document émis.</p>
    @else
        <table class="lines">
            <thead><tr><th>Type</th><th>Numéro</th><th>Date</th></tr></thead>
            <tbody>
                @foreach ($documents as $row)
                    <tr><td>{{ $row['type'] }}</td><td>{{ $row['numero'] }}</td><td>{{ $row['date'] ?? '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <p class="muted">Les pièces comptables sont conservées 10 ans (obligation légale) et ne peuvent pas être anonymisées.</p>
    @endif
</body>
</html>
