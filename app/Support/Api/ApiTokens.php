<?php

namespace App\Support\Api;

use App\Enums\ApiAbility;
use App\Mail\SecurityAlertMail;
use App\Models\ApiToken;
use App\Models\User;
use App\Support\Locales;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * The only way to create, check and revoke API tokens.
 */
final class ApiTokens
{
    public const PREFIX = 'folio_';

    public const DEFAULT_DAYS = 90;

    public const MAX_DAYS = 365;

    public function __construct(private readonly TokenSeal $seal) {}

    /**
     * @param  list<ApiAbility>  $abilities
     * @param  list<string>  $allowedIps  addresses or CIDR ranges; empty: any address
     */
    public function issue(User $owner, string $name, array $abilities, int $days = self::DEFAULT_DAYS, array $allowedIps = []): IssuedApiToken
    {
        if ($abilities === [] || $days < 1 || $days > self::MAX_DAYS) {
            throw new InvalidArgumentException('An API token needs a permission and an expiry of at most a year.');
        }

        foreach ($allowedIps as $range) {
            if (! self::isRange($range)) {
                throw new InvalidArgumentException('Invalid address or range.');
            }
        }

        $plain = self::PREFIX.Str::random(48);

        $token = DB::transaction(function () use ($owner, $name, $abilities, $days, $allowedIps, $plain): ApiToken {
            // Read again and locked: another owner may be disabling or demoting this one right now.
            $current = User::query()->lockForUpdate()->find($owner->id);

            if ($current === null || ! $current->isOwner() || ! $current->isActive()) {
                throw new InvalidArgumentException('Only an active owner may create an API token.');
            }

            $token = new ApiToken;
            $token->forceFill([
                'name' => $name,
                'token_hash' => self::hash($plain),
                'abilities' => array_values(array_unique(array_map(fn (ApiAbility $ability): string => $ability->value, $abilities))),
                'allowed_ips' => $allowedIps === [] ? null : $allowedIps,
                'created_by' => $owner->id,
                'expires_at' => now()->addDays($days),
                'last_used_at' => null,
                'revoked_at' => null,
            ])->save();

            $this->seal->add($token->token_hash);
            $this->log('api token created', 'Jeton d\'API créé', $token, $owner);

            return $token;
        });

        $this->alertOwners($owner, $token);

        return new IssuedApiToken($token, $plain);
    }

    public function revoke(ApiToken $token, ?User $by): void
    {
        // The seal first: from here on the token is refused, whatever happens next.
        $this->seal->remove($token->token_hash);
        $this->markRevoked($token, $by);
    }

    private function markRevoked(ApiToken $token, ?User $by): void
    {
        if ($token->revoked_at === null) {
            $token->forceFill(['revoked_at' => now()])->save();
            $this->log('api token revoked', 'Jeton d\'API révoqué', $token, $by);
        }
    }

    /**
     * An owner who is disabled or demoted loses their tokens for good: getting the account or
     * the role back does not bring them back.
     */
    public function revokeAllOf(User $user): void
    {
        $by = Auth::user();

        // Locking read: it also sees a token committed after this transaction began.
        foreach (ApiToken::query()->where('created_by', $user->id)->whereNull('revoked_at')->lockForUpdate()->get() as $token) {
            try {
                $this->seal->remove($token->token_hash);
            } catch (Throwable $exception) {
                // Never in the way of disabling an account: the database alone refuses the token.
                report($exception);
            }

            $this->markRevoked($token, $by instanceof User ? $by : null);
        }
    }

    /**
     * The token behind a presented value, if it may still be used. The address restriction is
     * checked apart (allows()).
     */
    public function find(#[SensitiveParameter] string $plain): ?ApiToken
    {
        $token = ApiToken::query()->where('token_hash', self::hash($plain))->first();

        if ($token === null || ! $token->isUsable() || ! $this->seal->has($token->token_hash)) {
            return null;
        }

        // A token stops working with its owner's account or role.
        $owner = $token->creator;

        return $owner !== null && $owner->isActive() && $owner->isOwner() ? $token : null;
    }

    public function allows(ApiToken $token, ?string $ip): bool
    {
        return $token->allowed_ips === null || ($ip !== null && IpUtils::checkIp($ip, $token->allowed_ips));
    }

    /**
     * Notes the use: the date at most once a minute, the activity log once a day per token.
     */
    public function touch(ApiToken $token): void
    {
        $now = now();
        $last = $token->last_used_at;

        if ($last !== null && $last->greaterThan($now->copy()->subMinute())) {
            return;
        }

        $token->timestamps = false;
        $token->forceFill(['last_used_at' => $now])->save();

        if ($last === null || ! $last->isSameDay($now)) {
            $this->log('api used', 'Utilisation de l\'API', $token);
        }
    }

    /**
     * "unusable": not revoked, but refused all the same (owner disabled or no longer owner,
     * seal lost). Shown on the settings page.
     */
    public function status(ApiToken $token): string
    {
        return match (true) {
            $token->revoked_at !== null => 'revoked',
            $token->expires_at->isPast() => 'expired',
            ! $this->seal->has($token->token_hash),
            $token->creator === null, ! $token->creator->isActive(), ! $token->creator->isOwner() => 'unusable',
            default => 'active',
        };
    }

    public static function isRange(string $range): bool
    {
        [$address, $bits] = array_pad(explode('/', $range, 2), 2, null);

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $max = str_contains($address, ':') ? 128 : 32;

        // A /0 range would allow everyone: leave the list empty to say so.
        return $bits === null || (ctype_digit($bits) && (int) $bits >= 1 && (int) $bits <= $max);
    }

    private static function hash(#[SensitiveParameter] string $plain): string
    {
        return hash('sha256', $plain);
    }

    private function log(string $event, string $description, ApiToken $token, ?User $by = null): void
    {
        $log = activity('security')->event($event)->withProperties([
            'token_id' => $token->id,
            'name' => $token->name,
            'permissions' => $token->abilities,
        ]);

        ($by === null ? $log->causedByAnonymous() : $log->causedBy($by))->log($description);
    }

    private function alertOwners(User $author, ApiToken $token): void
    {
        // The author too: the only way a single owner hears of a token made with a stolen session.
        $writes = array_values(array_filter(ApiAbility::cases(), fn (ApiAbility $ability): bool => $ability->writes() && $token->can($ability)));

        User::query()->activeOwners()->each(function (User $owner) use ($author, $token, $writes): void {
            [$subject, $lines] = Locales::run($owner->preferredLocale(), fn (): array => [
                __('api.alert.subject'),
                [
                    __('api.alert.created', ['author' => $author->name, 'name' => $token->name]),
                    ...($writes === [] ? [] : [__('api.alert.writes', ['permissions' => implode(', ', array_map(fn (ApiAbility $ability): string => $ability->getLabel(), $writes))])]),
                    ...(array_filter($writes, fn (ApiAbility $ability): bool => $ability->commits()) === [] ? [] : [__('api.alert.commits')]),
                    __('api.alert.expires', ['date' => $token->expires_at->format('d/m/Y')]),
                    __('api.alert.check'),
                ],
            ]);
            Mail::to($owner->email)->queue(new SecurityAlertMail($subject, $lines));
        });
    }
}
