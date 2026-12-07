<?php

namespace App\Filament\Support;

use App\Rules\CurrentPasswordThrottled;
use Filament\Forms\Components\TextInput;

/**
 * "Current password" field to place in the form of a sensitive
 * action: the action only runs if validation passes. The value is
 * never passed to the action data (dehydrated false).
 */
final class PasswordConfirmation
{
    public static function field(): TextInput
    {
        return TextInput::make('current_password')
            ->label(__('common.your_password'))
            ->helperText(__('common.password_asked_again'))
            ->password()
            ->revealable(false)
            ->autocomplete('current-password')
            ->required()
            ->rule(new CurrentPasswordThrottled)
            ->dehydrated(false);
    }
}
