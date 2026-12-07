<?php

namespace App\Filament\Resources\Invoices\RelationManagers;

use App\Filament\Support\ChooseLayoutAction;
use App\Models\CreditNote;
use App\Pdf\InvoicePdf;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Credit notes of the invoice, issued by the "Issue a credit note" action of the page.
 */
class CreditNotesRelationManager extends RelationManager
{
    protected static string $relationship = 'creditNotes';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('invoices.credit_notes.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('invoices.credit_notes.model');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('number')
            ->emptyStateHeading(__('invoices.credit_notes.empty_heading'))
            ->columns([
                TextColumn::make('number')->label(__('invoices.credit_notes.number')),
                TextColumn::make('issued_on')->label(__('invoices.credit_notes.date'))->date(),
                TextColumn::make('amount')->label(__('invoices.credit_notes.amount'))->alignEnd()
                    ->formatStateUsing(fn (CreditNote $record): string => Money::format($record->amount->negated())),
                TextColumn::make('reason')->label(__('invoices.credit_notes.reason'))->wrap(),
            ])
            ->recordActions([
                ChooseLayoutAction::make(),
                Action::make('downloadPdf')
                    ->label(__('sales.actions.pdf'))
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->authorize('view')
                    ->action(function (CreditNote $record): StreamedResponse {
                        $pdf = app(InvoicePdf::class);
                        $content = $pdf->renderCreditNote($record);

                        return response()->streamDownload(function () use ($content): void {
                            echo $content;
                        }, $pdf->creditNoteFilename($record), ['Content-Type' => 'application/pdf']);
                    }),
            ]);
    }
}
