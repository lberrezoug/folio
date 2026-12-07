<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Opportunities\OpportunityResource;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Relaticle\Flowforge\Board;
use Relaticle\Flowforge\Column;
use Relaticle\Flowforge\Modern\BoardPage;
use UnitEnum;

/**
 * Pipeline as draggable columns: one column per stage (pipeline_stages table).
 * Flowforge "modern" board: it ships its own stylesheet, whereas the classic
 * board requires a compiled Tailwind theme (Folio has no front-end build).
 */
class PipelineBoard extends BoardPage
{
    use HidesNavigationIconInGlass;

    protected static string|BackedEnum|null $navigationIcon = 'folio-columns';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'pipeline';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('themes.prospecting');
    }

    public static function getNavigationLabel(): string
    {
        return __('pipeline.title');
    }

    public function getTitle(): string|Htmlable
    {
        return __('pipeline.title');
    }

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Opportunity::class);
    }

    public function board(Board $board): Board
    {
        return $board
            ->query(Opportunity::query()->with('company'))
            ->recordTitleAttribute('title')
            ->columnIdentifier('pipeline_stage_id')
            ->positionIdentifier('position')
            ->cardLabel(__('pipeline.card.singular'))
            ->pluralCardLabel(__('pipeline.card.plural'))
            ->columns(PipelineStage::query()->ordered()->get()
                ->map(fn (PipelineStage $stage): Column => Column::make((string) $stage->id)
                    ->label($stage->name)
                    ->color($stage->color))
                ->all())
            ->cardSchema(fn (Schema $schema): Schema => $schema->components([
                TextEntry::make('company.legal_name')->hiddenLabel()->icon(Heroicon::OutlinedBuildingOffice2),
                TextEntry::make('estimated_amount')->hiddenLabel()
                    ->formatStateUsing(fn (Opportunity $record): string => Money::format($record->estimated_amount, 0).' · '.$record->probability.' %'),
                TextEntry::make('next_action_date')->hiddenLabel()->date()
                    ->icon(Heroicon::OutlinedCalendar)
                    ->color(fn (Opportunity $record): ?string => $record->next_action_date?->isBefore(today()) ? 'danger' : null)
                    ->visible(fn (Opportunity $record): bool => $record->next_action_date !== null),
            ]))
            ->recordActions([
                Action::make('edit')
                    ->label(__('pipeline.actions.edit'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (Opportunity $record): string => OpportunityResource::getUrl('edit', ['record' => $record]))
                    ->visible(fn (Opportunity $record): bool => Gate::allows('update', $record)),
            ])
            ->cardAction('edit');
    }

    /**
     * moveCard is a public Livewire method and Flowforge checks no permission there
     * (this extension point is empty by default): refuse any unauthorized move,
     * for example by the accountant. Unknown stages are already refused
     * by Flowforge (ensureBoardShowsColumn).
     */
    protected function authorizeCardMove(Model $card, string $targetColumnId, ?string $toLaneId = null): void
    {
        Gate::authorize('update', $card);
    }
}
