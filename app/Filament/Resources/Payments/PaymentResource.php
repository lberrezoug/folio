<?php

namespace App\Filament\Resources\Payments;

use App\Enums\PaymentMethod;
use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Payments\Actions\PaymentActions;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\Payment;
use App\Support\Money;
use BackedEnum;
use Brick\Math\BigDecimal;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Encaissements" page: payments, revenue at the date of
 * payment. Read-only: a payment is recorded from its invoice.
 */
class PaymentResource extends Resource
{
    use HidesNavigationIconInGlass;
    use SentenceCaseLabels;

    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-wallet';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'encaissements';

    public static function getNavigationGroup(): ?string
    {
        return __('themes.sales');
    }

    public static function getModelLabel(): string
    {
        return __('payments.model.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('payments.model.plural');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('invoice.company'))
            ->defaultSort('paid_on', 'desc')
            ->columns([
                TextColumn::make('paid_on')->label(__('payments.fields.paid_on'))->date()->sortable(),
                TextColumn::make('invoice.number')->label(__('payments.fields.invoice'))
                    ->url(fn (Payment $record): string => InvoiceResource::getUrl('view', ['record' => $record->invoice_id])),
                TextColumn::make('invoice.company.legal_name')->label(__('payments.fields.client'))->searchable(),
                TextColumn::make('method')->label(__('payments.fields.method'))->badge(),
                TextColumn::make('reference')->label(__('payments.fields.reference'))->placeholder('—')->searchable(),
                TextColumn::make('amount')->label(__('payments.fields.amount'))->alignEnd()->sortable()
                    ->formatStateUsing(fn (Payment $record): string => Money::format($record->amount))
                    ->summarize(Sum::make()->label(__('payments.fields.total'))->formatStateUsing(fn (mixed $state): string => Money::format(self::sumOf($state)))),
                TextColumn::make('cancelled_at')->label(__('payments.fields.cancelled_at'))->date()->placeholder('—')
                    ->description(fn (Payment $record): ?string => $record->cancellation_reason),
            ])
            ->filters([
                Filter::make('paid_on')
                    ->schema([
                        DatePicker::make('from')->label(__('payments.filters.paid_from')),
                        DatePicker::make('until')->label(__('payments.filters.paid_until')),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('paid_on', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->whereDate('paid_on', '<=', $date))),
                SelectFilter::make('method')->label(__('payments.fields.method'))->options(PaymentMethod::class),
                SelectFilter::make('company')->label(__('payments.fields.client'))
                    ->relationship('invoice.company', 'legal_name')
                    ->searchable()->preload(),
                TernaryFilter::make('cancelled')->label(__('payments.filters.cancelled'))
                    ->placeholder(__('payments.filters.all'))
                    ->trueLabel(__('payments.filters.cancelled_only'))
                    ->falseLabel(__('payments.filters.not_cancelled'))
                    ->default(false)
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('cancelled_at'),
                        false: fn (Builder $query) => $query->whereNull('cancelled_at'),
                        blank: fn (Builder $query) => $query,
                    ),
            ])
            ->recordActions([
                PaymentActions::downloadAttachment(),
                PaymentActions::cancel(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayments::route('/'),
        ];
    }

    /**
     * SQL sum of a decimal column: a string on MariaDB, a number on SQLite (tests).
     */
    private static function sumOf(mixed $state): BigDecimal
    {
        return match (true) {
            is_float($state) => BigDecimal::of(number_format($state, 2, '.', '')),
            is_int($state), is_string($state) && $state !== '' => BigDecimal::of($state),
            default => BigDecimal::zero(),
        };
    }
}
