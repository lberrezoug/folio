<?php

namespace App\Filament\Pages\Settings;

use App\Models\User;
use Filament\Pages\SettingsPage;
use Illuminate\Support\Facades\Auth;

/**
 * Settings pages reserved to the owner. Each save is logged
 * in the activity log with the names of the changed fields, never their value
 * (the NIF and RIB would otherwise appear in clear text).
 */
abstract class OwnerSettingsPage extends SettingsPage
{
    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed> */
    protected array $settingsBeforeSave = [];

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isOwner();
    }

    public function getSavedNotificationTitle(): ?string
    {
        return __('settings.saved');
    }

    protected function beforeSave(): void
    {
        $this->settingsBeforeSave = app(static::getSettings())->toArray();
    }

    protected function afterSave(): void
    {
        $settings = app(static::getSettings());
        $after = $settings->toArray();

        $changed = array_keys(array_filter(
            $after,
            fn (mixed $value, string $key): bool => ($this->settingsBeforeSave[$key] ?? null) !== $value,
            ARRAY_FILTER_USE_BOTH,
        ));

        if ($changed === []) {
            return;
        }

        activity('settings')
            ->event('updated')
            ->withProperties(['groupe' => $settings::group(), 'champs' => $changed])
            ->log('Paramètres modifiés');
    }
}
