<?php

namespace App\Filament\Actions;

use App\Enums\ServiceUnit;
use App\Models\Service;
use App\Settings\IdentitySettings;
use App\Support\Activities\ServiceSuggestions;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;

/**
 * "Generate from my activities" on the Catalogue page: creates the suggested services of the
 * declared activities, without a price and inactive, after confirmation.
 */
final class GenerateServicesAction
{
    public static function make(): Action
    {
        return Action::make('generateFromActivities')
            ->label(__('generate.label'))
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->visible(fn (): bool => auth()->user()?->can('create', Service::class) ?? false)
            ->modalHeading(__('generate.services.heading'))
            ->modalSubmitActionLabel(__('generate.submit'))
            ->modalWidth('2xl')
            ->fillForm(fn (): array => ['services' => array_column(self::suggestions(), 'id')])
            ->schema(fn (): array => [
                GenerateFromActivitiesAction::activitiesSummary(),
                self::suggestions() === []
                    ? Text::make(__('generate.services.none'))
                    : CheckboxList::make('services')->label(__('generate.services.list'))
                        ->options(fn (): array => array_combine(
                            array_column(self::suggestions(), 'id'),
                            array_map(fn (array $item): string => self::label($item), self::suggestions()),
                        ))
                        ->helperText(__('generate.services.help'))
                        ->columns(2)
                        ->bulkToggleable(),
            ])
            ->action(function (array $data): void {
                abort_unless(auth()->user()?->can('create', Service::class) ?? false, 403);

                // Checkbox keys are numeric strings, which PHP turns into integers.
                $ids = array_values(array_map('strval', array_filter((array) ($data['services'] ?? []), 'is_scalar')));
                $created = app(ServiceSuggestions::class)->create(app(IdentitySettings::class)->activityCodes(), $ids);

                Notification::make()->success()->title(__('generate.services.done', ['count' => $created]))->send();
            });
    }

    /**
     * @return list<array{id: string, scope: string, unit: ServiceUnit, name: array<string, string>}>
     */
    private static function suggestions(): array
    {
        return app(ServiceSuggestions::class)->for(app(IdentitySettings::class)->activityCodes());
    }

    /**
     * @param  array{id: string, scope: string, unit: ServiceUnit, name: array<string, string>}  $item
     */
    private static function label(array $item): string
    {
        return ($item['name'][app()->getLocale()] ?? reset($item['name'])).' ('.$item['unit']->getLabel().')';
    }
}
