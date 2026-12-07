<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Settings\MailSettings;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Dashboard warning for the owner while no SMTP account is configured.
 */
class MailNotConfigured extends Widget
{
    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.mail-not-configured';

    public static function canView(): bool
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->isOwner()) {
            return false;
        }

        try {
            return ! app(MailSettings::class)->isConfigured();
        } catch (Throwable) {
            return false;
        }
    }
}
