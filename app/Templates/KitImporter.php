<?php

namespace App\Templates;

use App\Actions\Templates\SaveTemplate;
use App\Documents\Blocks\BlockList;
use App\Exceptions\TemplateRenderException;
use App\Models\Template;
use App\Support\Locales;

/**
 * Templates shipped with Folio (resources/templates/kit/<locale>/manifest.php).
 * Importing never overwrites a template already present, unless forced (its history
 * is kept). Used by the folio:templates:import command and the generation actions.
 */
final class KitImporter
{
    public function __construct(private readonly SaveTemplate $save) {}

    /**
     * Languages that have a kit folder.
     *
     * @return list<string>
     */
    public function locales(): array
    {
        return array_values(array_filter(Locales::codes(), fn (string $locale): bool => is_file($this->directory($locale).'/manifest.php')));
    }

    /**
     * @return list<array{key: string, type: string, name: string, subject: string|null, file: string|null, blocks?: string}>
     */
    public function entries(string $locale): array
    {
        /** @var list<array{key: string, type: string, name: string, subject: string|null, file: string|null, blocks?: string}> $manifest */
        $manifest = require $this->directory($locale).'/manifest.php';

        return $manifest;
    }

    /**
     * @param  list<string>|null  $keys  only these templates (null: all)
     * @return array{created: int, updated: int, skipped: int}
     *
     * @throws TemplateRenderException when a kit file does not render (shipped with a bug)
     */
    public function import(string $locale, ?array $keys = null, bool $force = false): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $directory = $this->directory($locale);

        foreach ($this->entries($locale) as $entry) {
            if ($keys !== null && ! in_array($entry['key'], $keys, true)) {
                continue;
            }

            $existing = Template::query()->where('key', $entry['key'])->where('locale', $locale)->first();

            if ($existing !== null && ! $force) {
                $counts['skipped']++;

                continue;
            }

            $this->save->handle($existing ?? new Template, [
                'key' => $entry['key'],
                'type' => $entry['type'],
                'name' => $entry['name'],
                'subject' => $entry['subject'],
                'body' => $entry['file'] !== null ? rtrim((string) file_get_contents($directory.'/'.$entry['file'])) : '',
                'blocks' => isset($entry['blocks']) ? require $directory.'/'.$entry['blocks'] : null,
                'is_active' => $existing->is_active ?? true,
                'locale' => $locale,
            ]);

            $existing === null ? $counts['created']++ : $counts['updated']++;
        }

        return $counts;
    }

    /**
     * What an import would do, template by template, without writing anything.
     * "missing": created; "same": identical to the kit; "different": edited by the owner or
     * from an older kit (replaced only on request, history kept).
     *
     * @param  list<string>  $locales
     * @param  list<string>|null  $keys
     * @return list<array{key: string, locale: string, name: string, status: 'missing'|'same'|'different'}>
     */
    public function plan(array $locales, ?array $keys = null): array
    {
        $plan = [];

        foreach (array_intersect($this->locales(), $locales) as $locale) {
            foreach ($this->entries($locale) as $entry) {
                if ($keys !== null && ! in_array($entry['key'], $keys, true)) {
                    continue;
                }

                $existing = Template::query()->where('key', $entry['key'])->where('locale', $locale)->first();
                $status = match (true) {
                    $existing === null => 'missing',
                    $this->matches($existing, $locale, $entry) => 'same',
                    default => 'different',
                };

                $plan[] = ['key' => $entry['key'], 'locale' => $locale, 'name' => $entry['name'], 'status' => $status];
            }
        }

        return $plan;
    }

    /**
     * Launch and closing checklists suggested for missions, in a kit language.
     *
     * @return array{launch: list<string>, closing: list<string>}
     */
    public function checklists(string $locale): array
    {
        $file = $this->directory(in_array($locale, $this->locales(), true) ? $locale : 'fr').'/checklists.php';

        /** @var array{launch: list<string>, closing: list<string>} $lists */
        $lists = require $file;

        return $lists;
    }

    /**
     * @param  array{key: string, type: string, name: string, subject: string|null, file: string|null, blocks?: string}  $entry
     */
    private function matches(Template $template, string $locale, array $entry): bool
    {
        $directory = $this->directory($locale);

        if (isset($entry['blocks'])) {
            return BlockList::normalize($template->blocks) == BlockList::normalize(require $directory.'/'.$entry['blocks']);
        }

        $body = $entry['file'] !== null ? rtrim((string) file_get_contents($directory.'/'.$entry['file'])) : '';

        return rtrim($template->body) === $body && $template->subject === $entry['subject'];
    }

    private function directory(string $locale): string
    {
        return resource_path('templates/kit/'.$locale);
    }
}
