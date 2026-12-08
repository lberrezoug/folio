<?php

namespace App\Models;

use App\Enums\Access;
use App\Enums\Area;
use App\Enums\Role;
use App\Support\Api\ApiTokens;
use App\Support\Auth\MfaChangeNotifier;
use App\Support\Locales;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\Email\Concerns\InteractsWithEmailAuthentication;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * The TOTP secret and recovery codes are encrypted by the Filament traits
 * (`encrypted` and `encrypted:array` casts); recovery codes are also hashed.
 * The role is not mass-assignable: it is set explicitly.
 *
 * @property Role $role
 * @property bool $can_invoice "May handle invoices": set by the owner, only counts for the accountant and sales roles
 * @property CarbonImmutable|null $disabled_at
 * @property bool $has_email_authentication second factor by e-mail code
 * @property string|null $locale interface language (config/locales.php), null = default
 */
#[Fillable(['name', 'email', 'password', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasEmailAuthentication, HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, InteractsWithEmailAuthentication, Notifiable;

    protected static function booted(): void
    {
        // API tokens do not outlive the account or the role that created them.
        static::updated(function (self $user): void {
            if ($user->wasChanged(['role', 'disabled_at']) && (! $user->isOwner() || ! $user->isActive())) {
                app(ApiTokens::class)->revokeAllOf($user);
            }
        });
    }

    /**
     * Language of the e-mails and notifications sent to this user (Laravel reads it).
     */
    public function preferredLocale(): string
    {
        return Locales::resolve($this->locale);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'app' && $this->isActive();
    }

    /**
     * Level of access to an area: the role's, raised to write on accounting by the "May handle invoices" box.
     */
    public function access(Area $area): Access
    {
        // A deactivated account keeps its role for the history but has no access to anything.
        if (! $this->isActive()) {
            return Access::None;
        }

        if ($area === Area::Accounting && $this->can_invoice && $this->role->canBeGrantedInvoicing()) {
            return Access::Write;
        }

        return $this->role->access($area);
    }

    /**
     * Whether this account can look but not change anything anywhere (accountant without the invoicing
     * box, read-only administrator): the interface says so.
     */
    public function isReadOnly(): bool
    {
        foreach (Area::cases() as $area) {
            if ($this->canWrite($area)) {
                return false;
            }
        }

        return true;
    }

    public function canView(Area $area): bool
    {
        return $this->access($area)->includes(Access::Read);
    }

    public function canWrite(Area $area): bool
    {
        return $this->access($area)->includes(Access::Write);
    }

    /**
     * Whether a second factor is set up, by authenticator app or by e-mail code. What panel-adjacent routes
     * (downloads, uploads) require on top of the panel's own middleware.
     */
    public function hasMfa(): bool
    {
        return filled($this->getAppAuthenticationSecret()) || $this->hasEmailAuthentication();
    }

    /**
     * Turning the e-mail method on or off is logged and the account is told by e-mail.
     */
    public function toggleEmailAuthentication(bool $condition): void
    {
        $changed = $this->has_email_authentication !== $condition;

        $this->has_email_authentication = $condition;
        $this->save();

        if ($changed) {
            app(MfaChangeNotifier::class)->emailMethodChanged($this, $condition);
        }
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    /**
     * A deactivated account stays in the database (history) but has no access anymore.
     */
    public function isActive(): bool
    {
        return $this->disabled_at === null;
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeActiveOwners(Builder $query): Builder
    {
        return $query->where('role', Role::Owner->value)->whereNull('disabled_at');
    }

    /**
     * @return HasMany<UserDevice, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    /**
     * @return array<string, string>
     */
    /**
     * Defaults of a user not yet read from the database (same as the columns).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'can_invoice' => false,
        'has_email_authentication' => false,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'disabled_at' => 'immutable_datetime',
            'can_invoice' => 'boolean',
        ];
    }
}
