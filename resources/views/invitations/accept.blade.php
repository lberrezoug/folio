<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Invitation — Folio</title>
    @include('invitations.partials.style')
</head>
<body>
<main>
    <h1>Bienvenue sur Folio</h1>
    <p>{{ $name }}, vous êtes invité(e) comme <strong>{{ $roleLabel }}</strong> avec l'adresse <strong>{{ $email }}</strong>.</p>
    <p>Choisissez votre mot de passe. Il doit contenir au moins 12 caractères, avec des majuscules, des minuscules et des chiffres. La double authentification sera configurée à votre première connexion.</p>

    <form method="POST" action="{{ $action }}">
        @csrf
        <label for="password">Mot de passe</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="12" autofocus>
        @error('password')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror

        <label for="password_confirmation">Confirmez le mot de passe</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="12">

        <button type="submit">Créer mon compte</button>
    </form>
</main>
</body>
</html>
