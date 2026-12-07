<?php

namespace App\Filament\Resources\Contacts;

use App\Filament\Resources\Contacts\Pages\CreateContact;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Filament\Resources\Contacts\Schemas\ContactForm;
use App\Filament\Resources\Contacts\Tables\ContactsTable;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\Contact;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ContactResource extends Resource
{
    use HidesNavigationIconInGlass;

    protected static ?string $model = Contact::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-users';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'last_name';

    /**
     * The global search looks at the first and the last name: "Karim", "Haddad" or "Karim Haddad"
     * (each word must match). E-mail addresses are encrypted and not searched.
     *
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['first_name', 'last_name'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record instanceof Contact ? $record->full_name : (string) $record->getKey();
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        $company = $record instanceof Contact ? $record->company->legal_name : null;

        return filled($company) ? [__('contacts.fields.company') => (string) $company] : [];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('company');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('themes.prospecting');
    }

    public static function getModelLabel(): string
    {
        return __('contacts.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('contacts.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return ContactForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ContactsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContacts::route('/'),
            'create' => CreateContact::route('/create'),
            'edit' => EditContact::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
