<?php

use App\Filament\Pages\Settings\DataExportPage;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\User;
use App\Support\Compliance\FullDataExport;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('local');

    $this->company = Company::factory()->create(['legal_name' => 'Numidia Pharma SPA', 'nif' => '000116001234567']);
    $this->contact = Contact::factory()->for($this->company)->create(['email' => 'samia@numidia.dz', 'last_name' => '=HYPERLINK("http://x")']);
});

/**
 * @return array<string, string> archive content, indexed by name
 */
function fullExportEntries(string $path): array
{
    $zip = new ZipArchive;
    $zip->open($path);
    $entries = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $entries[$name] = (string) $zip->getFromIndex($i);
    }

    $zip->close();

    return $entries;
}

it('exports each dataset with encrypted fields in clear text', function () {
    $data = app(FullDataExport::class)->rows('contacts');

    expect($data[0]['email'])->toBe('samia@numidia.dz')
        ->and(app(FullDataExport::class)->rows('entreprises')[0]['nif'])->toBe('000116001234567');
});

it('includes soft-deleted items', function () {
    $opportunity = Opportunity::factory()->for($this->company)->create();
    $opportunity->delete();

    expect(collect(app(FullDataExport::class)->rows('opportunites'))->pluck('id'))->toContain($opportunity->id);
});

it('never exports account secrets', function () {
    User::factory()->withAppAuthentication()->create(['email' => 'moi@folio.test']);

    $user = app(FullDataExport::class)->rows('utilisateurs')[0];

    expect($user['email'])->toBe('moi@folio.test')
        ->and($user)->not->toHaveKeys(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes']);
});

it('covers all business models', function () {
    $models = collect(File::files(app_path('Models')))
        ->map(fn (SplFileInfo $file): string => 'App\\Models\\'.$file->getBasename('.php'))
        ->sort()->values()->all();

    $covered = collect(FullDataExport::DATASETS)->values()
        ->merge(FullDataExport::EXCLUDED_MODELS)
        ->sort()->values()->all();

    expect($covered)->toBe($models);
});

it('produces a JSON and CSV archive with the attached files', function () {
    Storage::disk('local')->put('payment-proofs/preuve.pdf', '%PDF-1.4 preuve');
    Storage::disk('local')->put('exports/ancien.zip', 'ancien export');
    Payment::factory()->create(['attachment_path' => 'payment-proofs/preuve.pdf']);

    $path = app(FullDataExport::class)->build();
    $entries = fullExportEntries(Storage::disk('local')->path($path));

    expect($path)->toStartWith('exports/')->toEndWith('.zip')
        ->and($entries)->toHaveKeys(['LISEZMOI.txt', 'json/contacts.json', 'csv/contacts.csv', 'json/parametres.json', 'fichiers/payment-proofs/preuve.pdf'])
        ->and(array_keys($entries))->not->toContain('fichiers/exports/ancien.zip')
        ->and($entries['fichiers/payment-proofs/preuve.pdf'])->toBe('%PDF-1.4 preuve')
        ->and(json_decode($entries['json/contacts.json'], true)[0]['email'])->toBe('samia@numidia.dz')
        ->and($entries['csv/contacts.csv'])->toStartWith("\xEF\xBB\xBF")
        ->toContain('samia@numidia.dz')
        ->toContain("'=HYPERLINK")
        ->and(json_decode($entries['json/parametres.json'], true))->toHaveKey('identity');
});

it('streams the export, without loading an entire dataset into memory', function () {
    // 4,000 log entries of ~10 KB: ~40 MB of raw data.
    $properties = json_encode(['attributes' => ['notes' => str_repeat('a', 10_000)]]);

    for ($chunk = 0; $chunk < 20; $chunk++) {
        DB::table('activity_log')->insert(array_fill(0, 200, [
            'log_name' => 'default',
            'description' => 'updated',
            'properties' => $properties,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    gc_collect_cycles();
    $before = memory_get_usage();
    memory_reset_peak_usage();

    $path = app(FullDataExport::class)->build();

    expect(memory_get_peak_usage() - $before)->toBeLessThan(24 * 1024 * 1024);

    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($path));
    $journal = json_decode((string) $zip->getFromName('json/journal_activite.json'), true);
    $csv = (string) $zip->getFromName('csv/journal_activite.csv');
    $zip->close();

    $count = Activity::query()->count();

    expect($count)->toBeGreaterThanOrEqual(4000)
        ->and($journal)->toHaveCount($count)
        ->and(end($journal)['properties']['attributes']['notes'])->toHaveLength(10_000)
        ->and(substr_count($csv, "\n"))->toBe($count + 1)
        ->and(File::allFiles(storage_path(FullDataExport::TEMP_DIRECTORY)))->toBeEmpty()
        ->and(File::directories(storage_path(FullDataExport::TEMP_DIRECTORY)))->toBeEmpty();
});

it('writes a valid JSON and CSV for an empty dataset', function () {
    $path = app(FullDataExport::class)->build();

    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($path));

    expect(json_decode((string) $zip->getFromName('json/missions.json'), true))->toBe([])
        ->and($zip->getFromName('csv/missions.csv'))->toBe("\xEF\xBB\xBF\n");

    $zip->close();
});

it('purges, every hour, archives not downloaded for more than an hour', function () {
    $disk = Storage::disk('local');
    $disk->put('exports/ancien.zip', 'ancien');
    $disk->put('exports/recent.zip', 'récent');
    touch($disk->path('exports/ancien.zip'), now()->subMinutes(61)->getTimestamp());

    expect(app(FullDataExport::class)->pruneExpired())->toBe(1)
        ->and($disk->files('exports'))->toBe(['exports/recent.zip']);

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => $event->description === 'folio:prune-data-exports');

    expect($event?->expression)->toBe('5 * * * *');
});

it('reserves the page to the owner', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->accountant()->create());

    expect(DataExportPage::canAccess())->toBeFalse();
    $this->get(DataExportPage::getUrl())->assertForbidden();
});

it('generates the export after password confirmation, logs it and redirects to a signed link', function () {
    $owner = User::factory()->withAppAuthentication()->create();
    $this->actingAs($owner);

    Livewire::test(DataExportPage::class)
        ->callAction('exportAll', ['current_password' => 'password'])
        ->assertHasNoFormErrors()
        ->assertRedirectContains('/exports/');

    $activity = Activity::query()->where('log_name', 'compliance')->sole();

    expect($activity->event)->toBe('exported')
        ->and($activity->description)->toBe('Export complet des données')
        ->and($activity->causer_id)->toBe($owner->id)
        ->and(Storage::disk('local')->files('exports'))->toHaveCount(1);
});

it('refuses the export without the right password', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(DataExportPage::class)
        ->callAction('exportAll', ['current_password' => 'mauvais'])
        ->assertHasFormErrors(['current_password']);

    expect(Storage::disk('local')->files('exports'))->toBeEmpty()
        ->and(Activity::query()->where('log_name', 'compliance')->exists())->toBeFalse();
});

it('downloads the archive only once through the signed link of the owner', function () {
    $owner = User::factory()->withAppAuthentication()->create();
    $path = app(FullDataExport::class)->build();
    $url = app(FullDataExport::class)->downloadUrl($path, $owner);

    $response = $this->actingAs($owner)->get($url)
        ->assertOk()
        ->assertDownload()
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($response->streamedContent())->toStartWith('PK')
        ->and(Storage::disk('local')->exists($path))->toBeFalse();
    $this->actingAs($owner)->get($url)->assertNotFound();
});

it('refuses the link to another account, without a signature or without login', function () {
    $owner = User::factory()->withAppAuthentication()->create();
    $accountant = User::factory()->withAppAuthentication()->accountant()->create();
    $path = app(FullDataExport::class)->build();
    $url = app(FullDataExport::class)->downloadUrl($path, $owner);

    $this->actingAs($accountant)->get($url)->assertForbidden();
    $this->actingAs($owner)->get(URL::route('exports.download', ['export' => basename($path, '.zip'), 'user' => $owner->id]))->assertForbidden();
    auth()->logout();
    $this->get($url)->assertRedirect(route('filament.app.auth.login'));

    expect(Storage::disk('local')->exists($path))->toBeTrue();
});
