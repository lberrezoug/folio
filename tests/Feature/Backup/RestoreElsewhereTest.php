<?php

use App\Exceptions\RestoreFailed;
use App\Filament\Pages\Settings\BackupsPage;
use App\Jobs\RunRestore;
use App\Models\Company;
use App\Models\Contact;
use App\Models\User;
use App\Settings\IdentitySettings;
use App\Support\Backup\BackupArchives;
use App\Support\Backup\ManualBackup;
use App\Support\Backup\Restorer;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Backup\Config\Config;

/*
 * Restore on another installation: archive sent from the owner's computer,
 * made with another archive password and another application key.
 */
beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('backups');
    $this->root = storage_path('framework/testing/restore-elsewhere-'.uniqid());
    File::ensureDirectoryExists($this->root.'/private');

    config([
        'app.maintenance.driver' => 'cache',
        'app.maintenance.store' => 'array',
        'backup.backup.name' => 'folio',
        'backup.backup.source.files.include' => [$this->root.'/private'],
        'backup.backup.source.files.exclude' => [],
        'backup.backup.source.files.relative_path' => $this->root,
        'backup.backup.source.databases' => [],
        'backup.backup.destination.disks' => ['backups'],
        'backup.backup.temporary_directory' => $this->root.'/tmp',
        'backup.backup.password' => 'current-password',
        'backup.backup.tries' => 1,
        'backup.notifications.notifications' => array_map(fn (): array => [], config('backup.notifications.notifications')),
    ]);
    Config::rebind();
});

afterEach(function () {
    app()->maintenanceMode()->deactivate();
    File::deleteDirectory($this->root);
    File::deleteDirectory(storage_path('app/restore-uploads'));
});

function elsewhereUseKey(string $key): void
{
    config(['app.key' => $key]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstances();
}

/**
 * Archive of "another installation"; returns its identifier and old secrets.
 *
 * @return array{id: string, key: string, password: string}
 */
function elsewhereArchive(): array
{
    $current = (string) config('app.key');
    $key = 'base64:'.base64_encode(random_bytes(32));
    elsewhereUseKey($key);
    config(['backup.backup.password' => 'old-password']);
    Config::rebind();

    $company = Company::factory()->create(['legal_name' => 'Elsewhere SPA', 'nif' => '000116001234567']);
    Contact::factory()->for($company)->create(['email' => 'samia@numidia.dz']);
    $identity = app(IdentitySettings::class);
    $identity->nif = '123456789012345';
    $identity->save();
    app(ManualBackup::class)->run('manual-');

    elsewhereUseKey($current);
    config(['backup.backup.password' => 'current-password']);
    Config::rebind();
    Contact::query()->forceDelete();
    Company::query()->forceDelete();

    return ['id' => app(BackupArchives::class)->all()[0]['id'], 'key' => $key, 'password' => 'old-password'];
}

it('re-encrypts the data of another installation with the current key', function () {
    $old = elsewhereArchive();

    app(Restorer::class)->restore($old['id'], 'owner@folio.test', $old['password'], $old['key']);
    app()->forgetInstance(IdentitySettings::class);

    $company = Company::query()->sole();
    expect($company->nif)->toBe('000116001234567')
        ->and(Contact::findByEmail('samia@numidia.dz'))->not->toBeNull()
        ->and(app(IdentitySettings::class)->nif)->toBe('123456789012345');
});

it('refuses without the old password or the old key', function (?string $password, bool $withKey) {
    $old = elsewhereArchive();

    expect(fn () => app(Restorer::class)->restore($old['id'], 'x', $password, $withKey ? $old['key'] : null))
        ->toThrow(RestoreFailed::class);
    expect(Company::query()->count())->toBe(0);
})->with([
    'no password' => [null, true],
    'no key' => ['old-password', false],
]);

it('refuses a key that is not the one of the archive', function (string $key) {
    $old = elsewhereArchive();

    expect(fn () => app(Restorer::class)->restore($old['id'], 'x', $old['password'], $key))->toThrow(RestoreFailed::class);
})->with([
    'another key' => ['base64:'.base64_encode(str_repeat('a', 32))],
    'garbage' => ['not-a-key'],
]);

it('passes the old secrets to an encrypted job and never logs them', function () {
    $old = elsewhereArchive();
    Queue::fake();
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(BackupsPage::class)
        ->callAction('restore', [
            'archive_password' => $old['password'], 'old_app_key' => $old['key'],
            'current_password' => 'password', 'confirmation' => __('backups.restore.word'), 'accept_losses' => true,
        ], ['archive' => $old['id']])
        ->assertHasNoFormErrors();

    Queue::assertPushed(RunRestore::class, fn (RunRestore $job): bool => $job instanceof ShouldBeEncrypted
        && $job->password === $old['password'] && $job->oldKey === $old['key']);

    $logged = Activity::query()->get()->toJson();
    expect($logged)->not->toContain($old['password'])->not->toContain(substr($old['key'], 7));
});

/** @return array<string, mixed> */
function elsewhereChunk(string $upload, string $content, int $offset, bool $last): array
{
    return [
        'upload' => $upload, 'offset' => $offset, 'last' => $last ? 1 : 0,
        'chunk' => UploadedFile::fake()->createWithContent('chunk', $content),
    ];
}

it('assembles an archive sent in chunks and lists it', function () {
    elsewhereArchive();
    $content = (string) Storage::disk('backups')->get(app(BackupArchives::class)->all()[0]['path']);
    Storage::fake('backups');
    $owner = User::factory()->withAppAuthentication()->create();
    $upload = Str::uuid()->toString();
    $half = intdiv(strlen($content), 2);

    $this->actingAs($owner)->post(route('backups.upload'), elsewhereChunk($upload, substr($content, 0, $half), 0, false))->assertOk();
    // A chunk out of place is refused, with the size already received.
    $this->actingAs($owner)->post(route('backups.upload'), elsewhereChunk($upload, 'x', 0, false))
        ->assertStatus(409)->assertJson(['received' => $half]);
    $this->actingAs($owner)->post(route('backups.upload'), elsewhereChunk($upload, substr($content, $half), $half, true))->assertOk();

    $archives = app(BackupArchives::class)->all();
    expect($archives)->toHaveCount(1)
        ->and($archives[0]['name'])->toStartWith('folio-uploaded-')
        ->and($archives[0]['uploaded'])->toBeTrue()
        ->and(Storage::disk('backups')->get($archives[0]['path']))->toBe($content)
        ->and(Activity::query()->where('event', 'imported')->exists())->toBeTrue()
        ->and(File::glob(storage_path('app/restore-uploads/*')))->toBeEmpty();
});

it('refuses a file that is not a Folio backup', function () {
    $owner = User::factory()->withAppAuthentication()->create();

    $this->actingAs($owner)->post(route('backups.upload'), elsewhereChunk(Str::uuid()->toString(), 'not a zip', 0, true))
        ->assertStatus(422);

    expect(app(BackupArchives::class)->all())->toBeEmpty()
        ->and(File::glob(storage_path('app/restore-uploads/*')))->toBeEmpty();
});

it('reserves the upload to the owner', function () {
    $chunk = elsewhereChunk(Str::uuid()->toString(), 'PK', 0, false);

    $this->post(route('backups.upload'), $chunk)->assertRedirect();
    $this->actingAs(User::factory()->withAppAuthentication()->accountant()->create())
        ->post(route('backups.upload'), $chunk)->assertForbidden();
    $this->actingAs(User::factory()->withAppAuthentication()->create())
        ->post(route('backups.upload'), [...$chunk, 'upload' => '../../etc'])->assertSessionHasErrors('upload');
});
