<?php

use App\Models\Template;
use App\Templates\KitImporter;
use App\Templates\VariableCatalog;

it('imports the kit\'s 22 templates in every language', function () {
    $this->artisan('folio:templates:import')->assertSuccessful();

    foreach (['fr', 'en'] as $locale) {
        expect(Template::where('locale', $locale)->count())->toBe(22)
            ->and(Template::where('locale', $locale)->where('type', 'email')->count())->toBe(13)
            ->and(Template::where('locale', $locale)->where('type', 'document')->count())->toBe(8)
            ->and(Template::where('locale', $locale)->where('type', 'brochure')->count())->toBe(1);
    }
});

it('imports only the requested language', function () {
    $this->artisan('folio:templates:import --locale=en')->assertSuccessful();

    expect(Template::where('locale', 'en')->count())->toBe(22)
        ->and(Template::where('locale', 'fr')->count())->toBe(0);
});

it('ships the same templates, types and variables in every language', function () {
    $kit = app(KitImporter::class);
    $shape = fn (string $locale): array => array_map(fn (array $entry): array => [$entry['key'], $entry['type']], $kit->entries($locale));

    expect($kit->locales())->toBe(['fr', 'en'])
        ->and($shape('en'))->toBe($shape('fr'));

    foreach ($kit->entries('fr') as $entry) {
        if ($entry['file'] === null) {
            continue;
        }

        $variables = function (string $locale) use ($entry): array {
            preg_match_all('/\{\{\s*([a-z_.]+)/', (string) file_get_contents(resource_path("templates/kit/{$locale}/{$entry['file']}")), $m);

            return array_values(array_unique($m[1]));
        };

        expect(collect($variables('en'))->sort()->values()->all())->toBe(collect($variables('fr'))->sort()->values()->all(), $entry['key']);
    }
});

it('ships generic texts: identity through variables, no website or trade-specific wording', function () {
    foreach (glob(resource_path('templates/kit/*/*')) ?: [] as $file) {
        $text = strtolower((string) file_get_contents($file));

        expect($text)->not->toMatch('/[a-z0-9-]+\.(dz|com|net|org)\b/')
            ->not->toContain('informatique')
            ->not->toContain("systèmes d'information")
            ->not->toContain('vpn');
    }
});

it('renders each imported template with the sample context', function () {
    $this->artisan('folio:templates:import');

    Template::all()->each(function (Template $template) {
        expect(fn () => $template->render(VariableCatalog::sample()))->not->toThrow(Throwable::class);

        if ($template->subject !== null) {
            expect(fn () => $template->renderSubject(VariableCatalog::sample()))->not->toThrow(Throwable::class);
        }
    });
});

it('leaves an already modified template untouched', function () {
    $this->artisan('folio:templates:import');
    Template::where('key', 'cgp')->where('locale', 'fr')->update(['body' => '<p>Ma version</p>']);

    $this->artisan('folio:templates:import')->assertSuccessful();

    expect(Template::where('key', 'cgp')->where('locale', 'fr')->value('body'))->toBe('<p>Ma version</p>');
});

it('overwrites with --force while keeping the history', function () {
    $this->artisan('folio:templates:import');
    Template::where('key', 'cgp')->where('locale', 'fr')->update(['body' => '<p>Ma version</p>']);

    $this->artisan('folio:templates:import --force');

    $cgp = Template::where('key', 'cgp')->where('locale', 'fr')->firstOrFail();
    expect($cgp->body)->not->toBe('<p>Ma version</p>')
        ->and($cgp->versions()->count())->toBeGreaterThanOrEqual(2);
});

it('uses the VAT mention from the settings in the general terms', function () {
    $this->artisan('folio:templates:import');

    expect(Template::where('key', 'cgp')->where('locale', 'fr')->value('body'))->toContain('parametres.mention_tva');
});

it('no longer ships contract templates: owners attach their own contracts', function () {
    $this->artisan('folio:templates:import');

    expect(Template::whereIn('key', ['nda', 'contrat-prestation', 'avenant'])->count())->toBe(0);
});

it('is idempotent', function () {
    $this->artisan('folio:templates:import');
    $this->artisan('folio:templates:import');

    expect(Template::count())->toBe(44)
        ->and(Template::where('key', 'cgp')->where('locale', 'fr')->value('version'))->toBe(1);
});
