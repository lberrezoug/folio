<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Filament\Resources\Contacts\Schemas\ContactForm;
use App\Filament\Resources\Contacts\Tables\ContactsTable;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('contacts.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('contacts.model_label');
    }

    public function form(Schema $schema): Schema
    {
        return ContactForm::configure($schema, withCompany: false);
    }

    public function table(Table $table): Table
    {
        return ContactsTable::configure($table, withCompany: false)
            ->headerActions([
                CreateAction::make(),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
