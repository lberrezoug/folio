<?php

use App\Models\Company;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Backup\PortableDump;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->root = storage_path('framework/testing/portable-dump-'.uniqid());
    File::ensureDirectoryExists($this->root.'/private/payment-proofs');
    File::ensureDirectoryExists($this->root.'/private/exports');
    File::put($this->root.'/private/payment-proofs/preuve.pdf', '%PDF-1.4 preuve');
    File::put($this->root.'/private/exports/export.zip', 'temporaire');

    config([
        'backup.backup.source.files.include' => [$this->root.'/private'],
        'backup.backup.source.files.exclude' => [$this->root.'/private/exports'],
        'backup.backup.source.files.relative_path' => $this->root,
    ]);

    $this->target = $this->root.'/dump.json';
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

function portableDumpRead(string $path): array
{
    return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
}

it('writes all business tables without the technical tables', function () {
    Company::factory()->create();
    DB::table('sessions')->insert(['id' => 'abc', 'payload' => 'x', 'last_activity' => 1]);

    app(PortableDump::class)->write($this->target);
    $dump = portableDumpRead($this->target);

    expect($dump['format'])->toBe('folio-dump')
        ->and($dump['version'])->toBe(1)
        ->and(array_keys($dump['tables']))->toContain('companies', 'invoices', 'users', 'settings', 'activity_log')
        ->and(array_keys($dump['tables']))->not->toContain('sessions', 'cache', 'jobs', 'failed_jobs', 'migrations', 'password_reset_tokens')
        ->and($dump['counts']['companies'])->toBe(1)
        ->and($dump['tables']['companies']['rows'])->toHaveCount(1);
});

it('keeps encrypted fields as they are and a probe to verify APP_KEY', function () {
    $contact = Contact::factory()->create(['email' => 'samia@numidia.dz']);

    app(PortableDump::class)->write($this->target);
    $dump = portableDumpRead($this->target);

    $columns = $dump['tables']['contacts']['columns'];
    $row = array_combine($columns, $dump['tables']['contacts']['rows'][0]);

    expect($row['email'])->not->toBe('samia@numidia.dz')
        ->and(Crypt::decryptString($row['email']))->toBe('samia@numidia.dz')
        ->and(Crypt::decryptString($dump['key_check']))->toBe(PortableDump::KEY_CHECK);
});

it('computes the amount control totals to the cent', function () {
    $invoice = Invoice::factory()->issued()->create(['total' => '150000.50']);
    Payment::factory()->for($invoice)->create(['amount' => '100000.25']);
    Payment::factory()->for($invoice)->create(['amount' => '50000.25']);

    app(PortableDump::class)->write($this->target);
    $dump = portableDumpRead($this->target);

    expect($dump['totals']['payments.amount'])->toBe('150000.50')
        ->and($dump['totals']['invoices.total'])->toBe('150000.50');
});

it('lists the backed-up private files with their checksum, without the exports', function () {
    app(PortableDump::class)->write($this->target);
    $dump = portableDumpRead($this->target);

    expect($dump['files'])->toBe([
        'private/payment-proofs/preuve.pdf' => hash('sha256', '%PDF-1.4 preuve'),
    ]);
});

it('records the applied migrations to verify compatibility at restore', function () {
    app(PortableDump::class)->write($this->target);
    $dump = portableDumpRead($this->target);

    expect($dump['migrations'])->toContain('2026_11_02_200010_create_invoices_table');
});
