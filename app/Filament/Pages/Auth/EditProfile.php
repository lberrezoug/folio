<?php

namespace App\Filament\Pages\Auth;

use App\Support\Locales;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

/**
 * Profile page with the interface language of the account.
 */
class EditProfile extends BaseEditProfile
{
    private ?string $localeBeforeSave = null;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getNameFormComponent(),
                $this->getEmailFormComponent(),
                Select::make('locale')
                    ->label(__('locales.field'))
                    ->helperText(__('locales.help'))
                    ->options(Locales::options())
                    ->placeholder(Locales::options()[Locales::default()] ?? Locales::default())
                    ->in(Locales::codes())
                    ->native(false),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }

    protected function beforeSave(): void
    {
        $this->localeBeforeSave = $this->getUser()->getAttribute('locale');
    }

    protected function afterSave(): void
    {
        // A new language applies to the whole page: reload it.
        if ($this->getUser()->getAttribute('locale') !== $this->localeBeforeSave) {
            $this->redirect(static::getUrl(), navigate: false);
        }
    }
}
