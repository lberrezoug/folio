<?php

use App\Listeners\AddPortableDumpToBackup;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Backup\PortableDump;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

const RESTORE_TEST_PASSWORD = 'mot-de-passe-de-test';

beforeEach(function () {
    $this->root = storage_path('framework/testing/restore-'.uniqid());
    File::ensureDirectoryExists($this->root);
    $this->target = $this->root.'/cible.sqlite';

    config([
        'database.connections.restore_test' => [
            'driver' => 'sqlite', 'database' => $this->target, 'prefix' => '', 'foreign_key_constraints' => true,
        ],
        'backup.backup.password' => RESTORE_TEST_PASSWORD,
        'backup.backup.temporary_directory' => $this->root.'/tmp',
    ]);

    $company = Company::factory()->create(['nif' => '000116001234567']);
    Contact::factory()->for($company)->create(['email' => 'samia@numidia.dz']);
    $invoice = Invoice::factory()->for($company)->issued()->create(['total' => '150000.50']);
    Payment::factory()->for($invoice)->create(['amount' => '150000.50']);
});

afterEach(function () {
    DB::purge('restore_test');
    File::deleteDirectory($this->root);
});

/**
 * Backup archive built like the one from spatie/laravel-backup: portable dump
 * of the test database, private files and native dump, encrypted with AES-256.
 *
 * @param  array<string, string>  $files  backed-up private files
 * @param  array<string, string>  $altered  content replaced in the archive, after the checksums are computed
 * @param  (callable(array<string, mixed>): array<string, mixed>)|null  $tamper  dump modification
 */
function restoreTestArchive(
    string $root,
    array $files = ['private/payment-proofs/preuve.pdf' => '%PDF-1.4 preuve'],
    array $altered = [],
    ?callable $tamper = null,
    ?int $encryption = ZipArchive::EM_AES_256,
    bool $nativeDump = true,
): string {
    $source = $root.'/source-'.uniqid();

    foreach ($files as $name => $content) {
        File::ensureDirectoryExists(dirname($source.'/'.$name));
        File::put($source.'/'.$name, $content);
    }

    config([
        'backup.backup.source.files.include' => [$source.'/private'],
        'backup.backup.source.files.exclude' => [],
        'backup.backup.source.files.relative_path' => $source,
    ]);

    app(PortableDump::class)->write($source.'/dump.json');
    $dump = json_decode((string) file_get_contents($source.'/dump.json'), true);

    if ($tamper !== null) {
        $dump = $tamper($dump);
    }

    $archive = $root.'/folio-'.uniqid().'.zip';
    $zip = new ZipArchive;
    $zip->open($archive, ZipArchive::CREATE);
    $zip->setPassword(RESTORE_TEST_PASSWORD);

    $entries = [AddPortableDumpToBackup::FILENAME => json_encode($dump), ...array_merge($files, $altered)];

    if ($nativeDump) {
        $entries['db-dumps/sqlite-database.sql'] = 'CREATE TABLE companies (id integer);';
    }

    foreach ($entries as $name => $content) {
        $zip->addFromString($name, $content);

        if ($encryption !== null) {
            $zip->setEncryptionName($name, $encryption);
        }
    }

    $zip->close();

    return $archive;
}

it('restores a backup onto an empty database and checks rows, amounts, encryption and files', function () {
    $archive = restoreTestArchive($this->root);

    $this->artisan('folio:backup:test-restore', ['archive' => $archive])
        ->expectsOutputToContain('Restauration réussie')
        ->assertSuccessful();

    $restored = DB::connection('restore_test');

    expect($restored->table('companies')->count())->toBe(1)
        ->and(Crypt::decryptString($restored->table('companies')->value('nif')))->toBe('000116001234567')
        ->and(app(PortableDump::class)->totals('restore_test')['payments.amount'])->toBe('150000.50')
        ->and($restored->table('invoices')->value('number'))->toBe(Invoice::query()->value('number'));
});

it('takes the most recent backup from the backup disks', function () {
    Storage::fake('backups');
    config(['backup.backup.destination.disks' => ['backups'], 'backup.backup.name' => 'folio']);

    Storage::disk('backups')->put('folio/folio-2026-11-04-01-30-00.zip', 'ancienne archive illisible');
    touch(Storage::disk('backups')->path('folio/folio-2026-11-04-01-30-00.zip'), now()->subDay()->getTimestamp());
    Storage::disk('backups')->put('folio/folio-2026-11-05-01-30-00.zip', (string) file_get_contents(restoreTestArchive($this->root)));

    $this->artisan('folio:backup:test-restore')
        ->expectsOutputToContain('folio-2026-11-05-01-30-00.zip')
        ->assertSuccessful();
});

it('fails with a wrong archive password', function () {
    $archive = restoreTestArchive($this->root);
    config(['backup.backup.password' => 'autre-mot-de-passe']);

    $this->artisan('folio:backup:test-restore', ['archive' => $archive])
        ->expectsOutputToContain('Mot de passe de l\'archive incorrect')
        ->assertFailed();
});

it('fails if the archive is not AES-256 encrypted', function () {
    $archive = restoreTestArchive($this->root, encryption: null);

    $this->artisan('folio:backup:test-restore', ['archive' => $archive])
        ->expectsOutputToContain('pas chiffré en AES-256')
        ->assertFailed();
});

it('fails if a backed-up file was altered or is missing', function () {
    $altered = restoreTestArchive($this->root, altered: ['private/payment-proofs/preuve.pdf' => 'falsifié']);

    $this->artisan('folio:backup:test-restore', ['archive' => $altered])
        ->expectsOutputToContain('Empreinte différente : private/payment-proofs/preuve.pdf')
        ->assertFailed();

    $missing = restoreTestArchive($this->root, tamper: function (array $dump): array {
        $dump['files']['private/signed-quotes/absent.pdf'] = hash('sha256', 'x');

        return $dump;
    });

    $this->artisan('folio:backup:test-restore', ['archive' => $missing])
        ->expectsOutputToContain('Fichier absent de l\'archive : private/signed-quotes/absent.pdf')
        ->assertFailed();
});

it('requires the native database dump, unless explicitly waived', function () {
    $archive = restoreTestArchive($this->root, nativeDump: false);

    $this->artisan('folio:backup:test-restore', ['archive' => $archive])
        ->expectsOutputToContain('Dump natif de la base absent')
        ->assertFailed();

    $this->artisan('folio:backup:test-restore', ['archive' => $archive, '--allow-missing-native-dump' => true, '--fresh' => true])
        ->assertSuccessful();
});

it('fails if APP_KEY does not match the backup one', function () {
    $archive = restoreTestArchive($this->root, tamper: function (array $dump): array {
        $dump['key_check'] = (new Encrypter(random_bytes(32), 'aes-256-cbc'))->encryptString(PortableDump::KEY_CHECK);

        return $dump;
    });

    $this->artisan('folio:backup:test-restore', ['archive' => $archive])
        ->expectsOutputToContain('APP_KEY ne correspond pas')
        ->assertFailed();
});

it('fails if the backup comes from a newer version of the code', function () {
    $archive = restoreTestArchive($this->root, tamper: function (array $dump): array {
        $dump['migrations'][] = '2099_01_01_000000_future_table';

        return $dump;
    });

    $this->artisan('folio:backup:test-restore', ['archive' => $archive])
        ->expectsOutputToContain('2099_01_01_000000_future_table')
        ->assertFailed();
});

it('fails if the restored row count or amounts differ', function () {
    $counts = restoreTestArchive($this->root, tamper: function (array $dump): array {
        $dump['counts']['companies'] = 2;

        return $dump;
    });

    $this->artisan('folio:backup:test-restore', ['archive' => $counts])
        ->expectsOutputToContain('companies : 2 attendues, 1 restaurées')
        ->assertFailed();

    $totals = restoreTestArchive($this->root, tamper: function (array $dump): array {
        $dump['totals']['payments.amount'] = '1.00';

        return $dump;
    });

    $this->artisan('folio:backup:test-restore', ['archive' => $totals, '--fresh' => true])
        ->expectsOutputToContain('payments.amount : 1.00 attendu, 150000.50 restauré')
        ->assertFailed();
});

it('refuses a target database that is not empty, except with --fresh', function () {
    touch($this->target);
    DB::connection('restore_test')->statement('CREATE TABLE autre (id integer)');

    $this->artisan('folio:backup:test-restore', ['archive' => restoreTestArchive($this->root)])
        ->expectsOutputToContain('La base cible n\'est pas vierge')
        ->assertFailed();

    $this->artisan('folio:backup:test-restore', ['archive' => restoreTestArchive($this->root), '--fresh' => true])
        ->assertSuccessful();
});

it('refuses to restore into the working database', function () {
    config(['database.connections.restore_test' => config('database.connections.'.config('database.default'))]);

    $this->artisan('folio:backup:test-restore', ['archive' => restoreTestArchive($this->root)])
        ->expectsOutputToContain('base de travail')
        ->assertFailed();
});

it('never runs in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('folio:backup:test-restore', ['archive' => restoreTestArchive($this->root)])
        ->expectsOutputToContain('jamais en production')
        ->assertFailed();
});
