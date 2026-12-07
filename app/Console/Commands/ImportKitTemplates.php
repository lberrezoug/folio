<?php

namespace App\Console\Commands;

use App\Exceptions\TemplateRenderException;
use App\Templates\KitImporter;
use Illuminate\Console\Command;

class ImportKitTemplates extends Command
{
    protected $signature = 'folio:templates:import
        {--locale=* : Only these languages (default: every language of the kit)}
        {--force : Also replace templates already present (their history is kept)}';

    protected $description = 'Imports the templates shipped with Folio (idempotent, overwrites nothing without --force)';

    public function handle(KitImporter $kit): int
    {
        /** @var list<string> $requested */
        $requested = (array) $this->option('locale');
        $locales = $requested === [] ? $kit->locales() : array_values(array_intersect($kit->locales(), $requested));
        $total = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($locales as $locale) {
            try {
                $counts = $kit->import($locale, force: (bool) $this->option('force'));
            } catch (TemplateRenderException $e) {
                $this->error(__('console.import_kit_templates.entry_error', ['key' => $locale, 'message' => $e->getMessage()]));

                return self::FAILURE;
            }

            foreach ($counts as $name => $count) {
                $total[$name] += $count;
            }
        }

        $this->info(__('console.import_kit_templates.summary', $total));

        return self::SUCCESS;
    }
}
