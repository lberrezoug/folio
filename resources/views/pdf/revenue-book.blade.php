<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Livre des recettes — {{ $period }}</title>
    <style>
@include('pdf.partials.styles')
        .total td { font-weight: bold; }
    </style>
</head>
<body>
@include('pdf.partials.letterhead')

    <h1>LIVRE DES RECETTES — {{ $period }}</h1>
    <p>Recettes encaissées, à la date de paiement.</p>

    <table class="lines">
        <thead>
            <tr><th>Date</th><th>Facture</th><th>Client</th><th>Mode</th><th class="num">Montant (DA)</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['date'] }}</td><td>{{ $row['invoice'] }}</td><td>{{ $row['client'] }}</td>
                    <td>{{ $row['method'] }}</td><td class="num">{{ $row['amount'] }}</td>
                </tr>
            @endforeach
            <tr class="total"><td colspan="4">TOTAL</td><td class="num">{{ $total }}</td></tr>
        </tbody>
    </table>
</body>
</html>
