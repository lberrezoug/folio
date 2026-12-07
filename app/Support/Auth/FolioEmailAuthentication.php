<?php

namespace App\Support\Auth;

use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Settings\MailSettings;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;
use Throwable;

/**
 * Second factor by e-mail code, with Folio's rules on top of Filament's: a 10-minute code in the user's language,
 * sent at once (never queued), at most 5 wrong codes before the code is destroyed, no setup while the mail
 * server is not configured (the code could never arrive), and a mail failure is a refusal, not an error page.
 */
class FolioEmailAuthentication extends EmailAuthentication
{
    public const MAX_WRONG_CODES = 5;

    protected int $codeExpiryMinutes = 10;

    protected string $codeNotification = LoginCodeNotification::class;

    public function sendCode(HasEmailAuthentication $user): bool
    {
        try {
            $sent = parent::sendCode($user);
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        if ($sent && $user instanceof Model) {
            $this->getCacheRepository()->forget($this->attemptsKey($user));
        }

        return $sent;
    }

    public function verifyCode(#[SensitiveParameter] string $code, ?HasEmailAuthentication $user = null): bool
    {
        $user ??= Filament::auth()->user();

        if (! $user instanceof HasEmailAuthentication || ! $user instanceof Model || ! $user instanceof Authenticatable) {
            return false;
        }

        $cache = $this->getCacheRepository();
        $attemptsKey = $this->attemptsKey($user);

        // Every try is counted before it is checked, atomically: parallel requests cannot all read the same count.
        $cache->add($attemptsKey, 0, now()->addMinutes($this->getCodeExpiryMinutes()));
        $attempt = (int) $cache->increment($attemptsKey);

        if ($attempt > self::MAX_WRONG_CODES) {
            // Too many wrong codes: this code is dead, a new one must be asked for.
            $cache->forget($this->getCodeCacheKey($user));

            return false;
        }

        if (parent::verifyCode($code, $user)) {
            $cache->forget($attemptsKey);

            return true;
        }

        return false;
    }

    /**
     * The e-mail method cannot be turned on while Folio cannot send e-mail.
     *
     * @return array<Action>
     */
    public function getActions(): array
    {
        return array_map(
            fn (Action $action): Action => $action->getName() === 'setUpEmailAuthentication'
                ? $action->visible(fn (): bool => $this->mailIsConfigured())
                : $action,
            parent::getActions(),
        );
    }

    /**
     * @return array<Component>
     */
    public function getManagementSchemaComponents(): array
    {
        $user = Filament::auth()->user();

        return [
            ...parent::getManagementSchemaComponents(),
            Text::make(__('mfa.email.mail_not_configured'))
                ->color('danger')
                ->visible(fn (): bool => ! $this->mailIsConfigured() && ! $this->isEnabled($user)),
            Text::make(__('mfa.email.owner_warning'))
                ->color('warning')
                ->visible(fn (): bool => $user instanceof User && $user->isOwner()),
        ];
    }

    private function mailIsConfigured(): bool
    {
        try {
            return app(MailSettings::class)->isConfigured();
        } catch (Throwable) {
            return false;
        }
    }

    private function attemptsKey(Model $user): string
    {
        // Per session, like the code itself: someone who knows the password cannot burn the real user's tries.
        return 'folio:email-code-attempts:'.$user->getKey().':'.sha1(session()->getId());
    }
}
