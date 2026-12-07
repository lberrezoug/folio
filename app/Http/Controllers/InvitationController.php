<?php

namespace App\Http\Controllers;

use App\Actions\Users\UserAdministration;
use App\Actions\Users\UserAdministrationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/**
 * Accepting an invitation. The route requires a signed link; the token is valid
 * only once and only its hash is in the database. An invalid, expired, revoked or
 * already used link always gets the same response. The password is chosen by
 * the invitee; two-factor authentication is imposed on their first login.
 */
class InvitationController
{
    public function show(UserAdministration $users, string $token): Response
    {
        $invitation = $users->findPending($token);

        if ($invitation === null) {
            return $this->invalid();
        }

        return response()
            ->view('invitations.accept', [
                'name' => $invitation->name,
                'email' => $invitation->email,
                'roleLabel' => $invitation->role->getLabel(),
                'action' => URL::temporarySignedRoute('invitations.accept', $invitation->expires_at, ['token' => $token]),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function accept(Request $request, UserAdministration $users, string $token): RedirectResponse|Response
    {
        $request->validate([
            'password' => ['required', 'string', 'confirmed'],
        ], [], ['password' => 'mot de passe']);

        try {
            $users->accept($token, (string) $request->input('password'));
        } catch (UserAdministrationException) {
            return $this->invalid();
        }

        return redirect()->route('filament.app.auth.login')
            ->with('status', 'Compte créé. Connectez-vous : la double authentification sera configurée à la première connexion.');
    }

    private function invalid(): Response
    {
        return response()
            ->view('invitations.invalid', [], 410)
            ->header('Cache-Control', 'no-store, private');
    }
}
