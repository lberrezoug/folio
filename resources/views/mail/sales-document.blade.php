<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $subject ?? '' }}</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #1f2937; line-height: 1.5;">
    @foreach ($paragraphs as $line)
        {{ $line }}<br>
    @endforeach
</body>
</html>
