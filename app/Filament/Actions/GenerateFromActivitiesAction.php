<?php

namespace App\Filament\Actions;

use App\Exceptions\TemplateRenderException;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Template;
use App\Settings\IdentitySettings;
use App\Settings\MissionSettings;
use App\Support\Activities\ActivityCatalog;
use App\Support\Locales;
use App\Templates\KitImporter;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\UnorderedList;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * "Generate from my activities", on the Templates and Missions pages: creates the
 * missing templates of the kit in the chosen languages, replaces on request the ones that differ
 * (their history is kept) and, on the Missions page, can replace the mission checklists.
 * Nothing is written before the owner confirms.
 */
final class GenerateFromActivitiesAction
{
    /** Kit templates handled by each page; null = every template. */
    private const SCOPES = [
        'templates' => null,
        'missions' => ['fiche-lancement', 'avancement-hebdo', 'rapport-intervention', 'releve-temps', 'note-livraison', 'pv-reception', 'cloture-mission'],
    ];

    public static function make(string $scope): Action
    {
        $keys = self::SCOPES[$scope];

        return Action::make('generateFromActivities')
            ->label(__('generate.label'))
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->visible(fn (): bool => auth()->user()?->can('create', Template::class) ?? false)
            ->modalHeading(__('generate.heading'))
            ->modalSubmitActionLabel(__('generate.submit'))
            ->modalWidth('2xl')
            ->fillForm(fn (): array => ['locales' => self::defaultLocales(), 'replace' => [], 'checklists' => false])
            ->schema(fn (): array => [
                self::activitiesSummary(),
                CheckboxList::make('locales')->label(__('generate.locales'))
                    ->options(fn (): array => array_intersect_key(Locales::options(), array_flip(app(KitImporter::class)->locales())))
                    ->in(fn (): array => app(KitImporter::class)->locales())
                    ->helperText(__('generate.locales_help'))
                    ->columns(3)
                    ->required()
                    ->live(),
                Text::make(fn (Get $get): string => self::summary(self::plan($get('locales'), $keys))),
                UnorderedList::make(fn (Get $get): array => array_map(
                    fn (array $item): Text => Text::make(self::itemLabel($item)),
                    array_values(array_filter(self::plan($get('locales'), $keys), fn (array $item): bool => $item['status'] === 'missing')),
                )),
                CheckboxList::make('replace')->label(__('generate.replace'))
                    ->options(fn (Get $get): array => self::differentOptions(self::plan($get('locales'), $keys)))
                    ->helperText(__('generate.replace_help'))
                    ->columns(2)
                    ->bulkToggleable()
                    ->visible(fn (Get $get): bool => self::differentOptions(self::plan($get('locales'), $keys)) !== []),
                Toggle::make('checklists')->label(__('generate.checklists'))
                    ->helperText(fn (): string => __('generate.checklists_help', [
                        'launch' => implode(' ; ', app(KitImporter::class)->checklists(app()->getLocale())['launch']),
                    ]))
                    ->visible($scope === 'missions'),
            ])
            ->action(function (array $data) use ($keys): void {
                abort_unless(auth()->user()?->can('create', Template::class) ?? false, 403);

                $kit = app(KitImporter::class);
                $locales = array_values(array_intersect($kit->locales(), (array) ($data['locales'] ?? [])));
                $replace = array_values(array_filter((array) ($data['replace'] ?? []), 'is_string'));
                $created = $replaced = 0;

                try {
                    foreach ($locales as $locale) {
                        $created += $kit->import($locale, $keys)['created'];

                        $forced = array_values(array_filter(array_map(
                            fn (string $id): ?string => str_ends_with($id, '|'.$locale) ? substr($id, 0, -strlen('|'.$locale)) : null,
                            $replace,
                        )));

                        if ($forced !== []) {
                            $allowed = $keys === null ? $forced : array_values(array_intersect($forced, $keys));
                            $replaced += $kit->import($locale, $allowed, force: true)['updated'];
                        }
                    }
                } catch (TemplateRenderException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();

                    return;
                }

                if (($data['checklists'] ?? false) === true) {
                    $lists = $kit->checklists(app()->getLocale());
                    $settings = app(MissionSettings::class);
                    $settings->launch_checklist = $lists['launch'];
                    $settings->closing_checklist = $lists['closing'];
                    $settings->save();
                }

                Notification::make()->success()
                    ->title(__('generate.done', ['created' => $created, 'replaced' => $replaced]))
                    ->send();
            });
    }

    /**
     * The documents default language and every language chosen for a client.
     *
     * @return list<string>
     */
    public static function defaultLocales(): array
    {
        $used = [
            Locales::forClient(),
            ...Company::query()->whereNotNull('locale')->distinct()->pluck('locale')->all(),
            ...Contact::query()->whereNotNull('locale')->distinct()->pluck('locale')->all(),
        ];

        return array_values(array_intersect(app(KitImporter::class)->locales(), $used));
    }

    public static function activitiesSummary(): Callout|Text
    {
        $codes = app(IdentitySettings::class)->activityCodes();

        if ($codes === []) {
            return Callout::make(__('generate.no_activity'))
                ->description(__('generate.no_activity_help'))
                ->warning();
        }

        return Text::make(__('generate.activities', [
            'activities' => implode(', ', array_map(fn (string $code): string => (string) ActivityCatalog::optionLabel($code), $codes)),
        ]));
    }

    /**
     * @param  list<string>|null  $keys
     * @return list<array{key: string, locale: string, name: string, status: 'missing'|'same'|'different'}>
     */
    private static function plan(mixed $locales, ?array $keys): array
    {
        $locales = array_values(array_filter((array) $locales, 'is_string'));

        return $locales === [] ? [] : app(KitImporter::class)->plan($locales, $keys);
    }

    /**
     * @param  list<array{key: string, locale: string, name: string, status: string}>  $plan
     */
    private static function summary(array $plan): string
    {
        $count = fn (string $status): int => count(array_filter($plan, fn (array $item): bool => $item['status'] === $status));

        return __('generate.summary', ['missing' => $count('missing'), 'same' => $count('same'), 'different' => $count('different')]);
    }

    /**
     * @param  list<array{key: string, locale: string, name: string, status: string}>  $plan
     * @return array<string, string>
     */
    private static function differentOptions(array $plan): array
    {
        $options = [];

        foreach ($plan as $item) {
            if ($item['status'] === 'different') {
                $options[$item['key'].'|'.$item['locale']] = self::itemLabel($item);
            }
        }

        return $options;
    }

    /**
     * @param  array{key: string, locale: string, name: string, status: string}  $item
     */
    private static function itemLabel(array $item): string
    {
        return $item['name'].' ('.(Locales::options()[$item['locale']] ?? $item['locale']).')';
    }
}
