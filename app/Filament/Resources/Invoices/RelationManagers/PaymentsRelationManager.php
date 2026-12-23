<?php

namespace App\Filament\Resources\Invoices\RelationManagers;

use App\Filament\Resources\Payments\Actions\PaymentActions;
use App\Models\Payment;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Payments of the invoice. They are recorded through the "Record a
 * payment" action of the page; here they are viewed and cancelled.
 */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('invoices.payments.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('invoices.payments.model');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('reference')
            ->defaultSort('paid_on', 'desc')
            ->emptyStateHeading(__('invoices.payments.empty_heading'))
            ->columns([
                TextColumn::make('paid_on')->label(__('payments.fields.paid_on'))->date()
                    ->description(fn (Payment $record): ?string => $record->api_token_name === null ? null : __('api.origin.by', ['name' => $record->api_token_name])),
                TextColumn::make('amount')->label(__('payments.fields.amount'))->alignEnd()
                    ->formatStateUsing(fn (Payment $record): string => Money::format($record->amount)),
                TextColumn::make('method')->label(__('payments.fields.method'))->badge(),
                TextColumn::make('reference')->label(__('payments.fields.reference'))->placeholder('—'),
                TextColumn::make('cancelled_at')->label(__('payments.fields.cancelled_at'))->date()->placeholder('—')
                    ->description(fn (Payment $record): ?string => $record->cancellation_reason),
            ])
            ->recordActions([
                PaymentActions::downloadAttachment(),
                PaymentActions::cancel(),
            ]);
    }
}
