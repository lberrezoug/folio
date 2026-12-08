<?php

namespace App\Support\Help;

use App\Filament\Support\Themes;

/**
 * Help topics by theme (the application's categories). A topic is a Markdown file
 * resources/help/<locale>/<theme>/<topic>.md; a listed topic without a file is shown
 * as "coming soon". To add help, drop the file in every locale (fr and en).
 */
final class HelpCatalog
{
    public const FALLBACK_LOCALE = 'fr';

    /** @var array<string, list<string>> theme => topics, in display order */
    private const TOPICS = [
        'start' => ['first-steps', 'dashboard', 'new-menu-and-search', 'glossary'],
        'prospecting' => ['inbound-requests', 'companies-and-contacts', 'interactions', 'opportunities-and-pipeline'],
        'sales' => ['catalogue', 'quotes-and-proformas', 'invoices-and-credit-notes', 'document-layouts', 'payments', 'dunning', 'revenue-book'],
        'missions' => ['missions-and-acceptance', 'proposals', 'contracts-and-templates'],
        'settings' => ['business-settings', 'e-mail', 'users-and-security', 'export-and-anonymisation', 'api', 'backups'],
    ];

    /**
     * @return list<string> every topic id ("theme/topic")
     */
    public static function ids(): array
    {
        $ids = [];

        foreach (self::TOPICS as $theme => $topics) {
            foreach ($topics as $topic) {
                $ids[] = $theme.'/'.$topic;
            }
        }

        return $ids;
    }

    /**
     * Columns of the Help page: one per theme, with its topics (url null = coming soon).
     *
     * @param  callable(string): string  $url  topic id => page URL
     * @return list<array{key: string, label: string, icon: string, items: list<array{label: string, url: ?string}>}>
     */
    public static function columns(callable $url): array
    {
        $columns = [];

        foreach (self::TOPICS as $theme => $topics) {
            $items = [];

            foreach ($topics as $topic) {
                $id = $theme.'/'.$topic;
                $items[] = ['label' => self::label($id), 'url' => self::exists($id) ? $url($id) : null];
            }

            $columns[] = ['key' => $theme, 'label' => Themes::label($theme), 'icon' => Themes::icon($theme), 'items' => $items];
        }

        return $columns;
    }

    public static function label(string $id): string
    {
        return __('help.topics.'.str_replace('/', '.', $id));
    }

    public static function exists(string $id): bool
    {
        return self::markdown($id) !== null;
    }

    /**
     * Markdown of a listed topic in the current locale, French as fallback; null when the
     * id is not listed (ids never reach the filesystem otherwise) or has no file yet.
     */
    public static function markdown(string $id): ?string
    {
        if (! in_array($id, self::ids(), true)) {
            return null;
        }

        foreach (array_unique([app()->getLocale(), self::FALLBACK_LOCALE]) as $locale) {
            $path = self::path($locale, $id);

            if (is_file($path)) {
                return (string) file_get_contents($path);
            }
        }

        return null;
    }

    public static function path(string $locale, string $id): string
    {
        return resource_path('help/'.$locale.'/'.$id.'.md');
    }
}
