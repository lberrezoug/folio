<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Mail\SecurityAlertMail;
use App\Mail\UserInvitationMail;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Locales;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;

/**
 * Account management by owners. Each operation re-reads the author and
 * the owners under lock (lockForUpdate, id order): a stale object in
 * memory bypasses neither the role nor the last-owner rule.
 * The owner never chooses another user's password: the invitee sets it
 * themselves by accepting the link. Nothing secret (token, password) enters
 * the log.
 */
class UserAdministration
{
    public function invite(User $actor, string $name, string $email, Role $role, ?string $locale = null): IssuedInvitation
    {
        $locale = Locales::resolve($locale);
        $name = trim($name);
        $email = mb_strtolower(trim($email));

        if ($name === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new UserAdministrationException(__('errors.users.invalid_name_or_email'));
        }

        /** @var array{0: UserInvitation, 1: string, 2: User} $result */
        $result = DB::transaction(function () use ($actor, $name, $email, $role, $locale): array {
            $owners = $this->lockOwners();
            $author = $this->activeOwner($owners, $actor);

            if (User::query()->where('email', $email)->exists()) {
                throw new UserAdministrationException(__('errors.users.account_exists'));
            }

            if (UserInvitation::query()->pending()->where('email', $email)->exists()) {
                throw new UserAdministrationException(__('errors.users.invitation_pending'));
            }

            $token = Str::random(64);

            $invitation = new UserInvitation([
                'email' => $email,
                'name' => $name,
                'token_hash' => UserInvitation::hashToken($token),
                'expires_at' => now()->addHours(UserInvitation::VALIDITY_HOURS),
                'locale' => $locale,
            ]);
            $invitation->role = $role;
            $invitation->invited_by = $author->id;
            $invitation->save();

            activity('security')
                ->causedBy($author)
                ->performedOn($invitation)
                ->event('created')
                ->withProperties(['email' => $email, 'role' => $role->value])
                ->log('Invitation créée');

            return [$invitation, $token, $author];
        });

        [$invitation, $token, $author] = $result;

        $url = URL::temporarySignedRoute('invitations.show', $invitation->expires_at, ['token' => $token]);

        Mail::to($email)->locale($locale)->queue(new UserInvitationMail(
            $name,
            $url,
            $author->name,
            $invitation->expires_at->timezone('Africa/Algiers')->format('d/m/Y H:i'),
            $invitation->id,
        ));

        $this->notifyOwners($author, fn (): array => [__('mail.owner_alert.invitation_sent_subject'), [
            __('mail.owner_alert.invitation_sent', ['author' => $author->name, 'email' => $email, 'role' => $role->getLabel()]),
            __('mail.owner_alert.date', ['date' => now()->timezone('Africa/Algiers')->format('d/m/Y H:i')]),
        ]]);

        return new IssuedInvitation($invitation, $url);
    }

    public function revokeInvitation(User $actor, UserInvitation $invitation): void
    {
        DB::transaction(function () use ($actor, $invitation): void {
            $author = $this->activeOwner($this->lockOwners(), $actor);

            $locked = UserInvitation::query()->lockForUpdate()->find($invitation->id);

            if (! $locked instanceof UserInvitation || ! $locked->isPending()) {
                throw new UserAdministrationException(__('errors.users.invitation_not_pending'));
            }

            $locked->revoked_at = now()->toImmutable();
            $locked->save();

            activity('security')
                ->causedBy($author)
                ->performedOn($locked)
                ->event('deleted')
                ->withProperties(['email' => $locked->email])
                ->log('Invitation révoquée');
        });
    }

    public function findPending(string $token): ?UserInvitation
    {
        if ($token === '' || strlen($token) > 128) {
            return null;
        }

        return UserInvitation::query()
            ->pending()
            ->where('token_hash', UserInvitation::hashToken($token))
            ->first();
    }

    /**
     * Creates the invited account: role from the invitation, password chosen by the invitee.
     * Two-factor authentication is enforced by the panel at first login.
     *
     * @throws UserAdministrationException invalid, expired, revoked or already used link
     */
    public function accept(string $token, string $password): User
    {
        return DB::transaction(function () use ($token, $password): User {
            $invitation = strlen($token) <= 128
                ? UserInvitation::query()
                    ->where('token_hash', UserInvitation::hashToken($token))
                    ->lockForUpdate()
                    ->first()
                : null;

            if (! $invitation instanceof UserInvitation || ! $invitation->isPending()) {
                throw new UserAdministrationException(__('errors.users.invitation_link_invalid'));
            }

            // An invitation only binds its author: if disabled or demoted, it falls with them.
            $inviter = $invitation->invited_by === null ? null : User::query()->find($invitation->invited_by);

            if (! $inviter instanceof User || ! $inviter->isOwner() || ! $inviter->isActive()) {
                throw new UserAdministrationException(__('errors.users.invitation_link_invalid'));
            }

            if (User::query()->where('email', $invitation->email)->exists()) {
                throw new UserAdministrationException(__('errors.users.account_exists'));
            }

            Validator::make(['password' => $password], [
                'password' => ['required', 'string', Password::defaults()],
            ])->validate();

            $user = new User([
                'name' => $invitation->name,
                'email' => $invitation->email,
                'password' => $password,
                'locale' => $invitation->locale,
            ]);
            $user->role = $invitation->role;
            $user->save();

            $invitation->accepted_at = now()->toImmutable();
            $invitation->save();

            activity('security')
                ->causedBy($user)
                ->performedOn($user)
                ->event('created')
                ->withProperties(['email' => $user->email, 'role' => $user->role->value, 'invitation' => $invitation->id])
                ->log('Invitation acceptée');

            return $user;
        });
    }

    public function changeRole(User $actor, User $target, Role $role): void
    {
        $author = null;

        DB::transaction(function () use ($actor, $target, $role, &$author): void {
            [$author, $locked, $activeOwners] = $this->lockActorAndTarget($actor, $target);

            if ($locked->role === $role) {
                return;
            }

            if ($role !== Role::Owner) {
                $this->assertNotLastOwner($locked, $activeOwners);
            }

            $previous = $locked->role;
            $locked->role = $role;
            // The invoicing box belongs to a role: a new role never inherits it.
            $locked->can_invoice = false;
            $locked->save();

            activity('security')
                ->causedBy($author)
                ->performedOn($locked)
                ->event('updated')
                ->withProperties(['utilisateur' => $locked->email, 'ancien_role' => $previous->value, 'nouveau_role' => $role->value])
                ->log('Rôle modifié');
        });

        if ($author instanceof User) {
            $this->notifyOwners($author, fn (): array => [__('mail.owner_alert.role_changed_subject'), [
                __('mail.owner_alert.role_changed', ['author' => $author->name, 'email' => $target->email, 'role' => $role->getLabel()]),
                __('mail.owner_alert.date', ['date' => now()->timezone('Africa/Algiers')->format('d/m/Y H:i')]),
            ]]);
        }
    }

    /**
     * Ticks or unticks "May handle invoices" (accountant and sales only). Takes effect on the next request.
     */
    public function setInvoicing(User $actor, User $target, bool $allowed): void
    {
        $author = null;
        $changed = false;

        DB::transaction(function () use ($actor, $target, $allowed, &$author, &$changed): void {
            [$author, $locked] = $this->lockActorAndTarget($actor, $target);

            if ($allowed && ! $locked->role->canBeGrantedInvoicing()) {
                throw new UserAdministrationException(__('errors.users.invoicing_role'));
            }

            if ($locked->can_invoice === $allowed) {
                return;
            }

            $locked->can_invoice = $allowed;
            $locked->save();
            $changed = true;

            activity('security')
                ->causedBy($author)
                ->performedOn($locked)
                ->event('updated')
                ->withProperties(['utilisateur' => $locked->email, 'role' => $locked->role->value, 'facturation' => $allowed])
                ->log($allowed ? 'Droit de facturation accordé' : 'Droit de facturation retiré');
        });

        if ($changed && $author instanceof User) {
            $this->notifyOwners($author, fn (): array => [__('mail.owner_alert.invoicing_changed_subject'), [
                __($allowed ? 'mail.owner_alert.invoicing_granted' : 'mail.owner_alert.invoicing_removed', ['author' => $author->name, 'email' => $target->email]),
                __('mail.owner_alert.date', ['date' => now()->timezone('Africa/Algiers')->format('d/m/Y H:i')]),
            ]]);
        }
    }

    /**
     * The account stays in the database (history); its sessions are closed immediately and
     * the remember_token renewed.
     */
    public function deactivate(User $actor, User $target): void
    {
        $author = null;

        DB::transaction(function () use ($actor, $target, &$author): void {
            [$author, $locked, $activeOwners] = $this->lockActorAndTarget($actor, $target);

            if (! $locked->isActive()) {
                throw new UserAdministrationException(__('errors.users.already_deactivated'));
            }

            $this->assertNotLastOwner($locked, $activeOwners);

            $locked->disabled_at = now()->toImmutable();
            $locked->remember_token = Str::random(60);
            $locked->save();

            DB::table('sessions')->where('user_id', $locked->id)->delete();

            activity('security')
                ->causedBy($author)
                ->performedOn($locked)
                ->event('updated')
                ->withProperties(['utilisateur' => $locked->email])
                ->log('Compte désactivé');
        });

        if ($author instanceof User) {
            $this->notifyOwners($author, fn (): array => [__('mail.owner_alert.account_deactivated_subject'), [
                __('mail.owner_alert.account_deactivated', ['author' => $author->name, 'email' => $target->email]),
                __('mail.owner_alert.date', ['date' => now()->timezone('Africa/Algiers')->format('d/m/Y H:i')]),
            ]]);
        }
    }

    /**
     * Removes the second-factor methods of another user, who sets them up again at the next sign-in. An owner's
     * second factor is reset from the console only (folio:reset-mfa): owners cannot lock each other out.
     */
    public function resetMfa(User $actor, User $target): void
    {
        $author = null;

        DB::transaction(function () use ($actor, $target, &$author): void {
            [$author, $locked] = $this->lockActorAndTarget($actor, $target);

            if ($locked->isOwner()) {
                throw new UserAdministrationException(__('errors.users.mfa_reset_owner'));
            }

            app(ResetMfa::class)->handle($locked, $author);
        });

        if ($author instanceof User) {
            $this->notifyOwners($author, fn (): array => [__('mail.owner_alert.mfa_reset_subject'), [
                __('mail.owner_alert.mfa_reset', ['author' => $author->name, 'email' => $target->email]),
                __('mail.owner_alert.date', ['date' => now()->timezone('Africa/Algiers')->format('d/m/Y H:i')]),
            ]]);
        }
    }

    public function reactivate(User $actor, User $target): void
    {
        DB::transaction(function () use ($actor, $target): void {
            [$author, $locked] = $this->lockActorAndTarget($actor, $target);

            if ($locked->isActive()) {
                throw new UserAdministrationException(__('errors.users.already_active'));
            }

            $locked->disabled_at = null;
            $locked->save();

            activity('security')
                ->causedBy($author)
                ->performedOn($locked)
                ->event('updated')
                ->withProperties(['utilisateur' => $locked->email])
                ->log('Compte réactivé');
        });
    }

    /**
     * Deletion reserved for accounts that left no trace: otherwise
     * deactivation preserves the history.
     */
    public function delete(User $actor, User $target): void
    {
        DB::transaction(function () use ($actor, $target): void {
            [$author, $locked, $activeOwners] = $this->lockActorAndTarget($actor, $target);

            $this->assertNotLastOwner($locked, $activeOwners);

            $hasTrace = Activity::query()
                ->where(fn ($query) => $query
                    ->where('causer_type', $locked->getMorphClass())->where('causer_id', $locked->id))
                ->exists();

            if ($hasTrace) {
                throw new UserAdministrationException(__('errors.users.has_history'));
            }

            $email = $locked->email;

            DB::table('sessions')->where('user_id', $locked->id)->delete();
            $locked->delete();

            activity('security')
                ->causedBy($author)
                ->event('deleted')
                ->withProperties(['utilisateur' => $email])
                ->log('Compte supprimé');
        });
    }

    /**
     * All owners, locked in id order (no deadlock
     * between two owners acting on each other).
     *
     * @return Collection<int, User>
     */
    private function lockOwners(): Collection
    {
        return User::query()
            ->where('role', Role::Owner->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, User>  $owners
     */
    private function activeOwner(Collection $owners, User $actor): User
    {
        $fresh = $owners->get($actor->id);

        if (! $fresh instanceof User || ! $fresh->isActive()) {
            throw new UserAdministrationException(__('errors.users.not_owner'));
        }

        return $fresh;
    }

    /**
     * @return array{0: User, 1: User, 2: int} author, target (re-read under lock), number of active owners
     */
    private function lockActorAndTarget(User $actor, User $target): array
    {
        $owners = $this->lockOwners();
        $author = $this->activeOwner($owners, $actor);

        if ($author->id === $target->id) {
            throw new UserAdministrationException(__('errors.users.own_account'));
        }

        $locked = $owners->get($target->id) ?? User::query()->lockForUpdate()->find($target->id);

        if (! $locked instanceof User) {
            throw new UserAdministrationException(__('errors.users.not_found'));
        }

        return [$author, $locked, $owners->filter(fn (User $owner): bool => $owner->isActive())->count()];
    }

    private function assertNotLastOwner(User $target, int $activeOwners): void
    {
        if ($target->isOwner() && $target->isActive() && $activeOwners <= 1) {
            throw new UserAdministrationException(__('errors.users.last_owner'));
        }
    }

    /**
     * Alerts the other active owners, each in their own language: the message is built
     * once per recipient.
     *
     * @param  Closure(): array{0: string, 1: list<string>}  $message  subject and lines
     */
    private function notifyOwners(User $author, Closure $message): void
    {
        User::query()->activeOwners()->whereKeyNot($author->id)->each(function (User $owner) use ($message): void {
            [$subject, $lines] = Locales::run($owner->preferredLocale(), $message);
            Mail::to($owner->email)->queue(new SecurityAlertMail($subject, $lines));
        });
    }
}
