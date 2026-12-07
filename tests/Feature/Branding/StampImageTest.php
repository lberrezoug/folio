<?php

use App\Filament\Forms\Components\GuardedFileUpload;
use App\Filament\Pages\Settings\ManageIdentity;
use App\Models\User;
use App\Settings\IdentitySettings;
use App\Support\Branding\StampImage;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * A PNG made with GD, optionally with a transparent background and a metadata chunk.
 */
function stampPng(int $width = 300, int $height = 120, bool $alpha = true, ?string $metadata = null): string
{
    $image = imagecreatetruecolor($width, $height);

    if ($alpha) {
        imagealphablending($image, false);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagesavealpha($image, true);
    } else {
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    }

    imagefilledellipse($image, intdiv($width, 2), intdiv($height, 2), intdiv($width, 2), intdiv($height, 2), imagecolorallocate($image, 20, 50, 160));
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    if ($metadata !== null) {
        $chunk = pack('N', strlen($metadata)).'tEXt'.$metadata.pack('N', crc32('tEXt'.$metadata));
        $png = substr($png, 0, 33).$chunk.substr($png, 33);
    }

    return $png;
}

beforeEach(function () {
    Storage::fake('local');
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
});

it('re-encodes a PNG without its metadata and keeps the transparency', function () {
    $png = stampPng(metadata: "Comment\0GPS 36.75,3.05 secret");
    expect($png)->toContain('GPS 36.75');

    $clean = StampImage::clean($png);

    expect($clean)->not->toBeNull()
        ->and($clean)->not->toContain('GPS 36.75')
        ->and(getimagesizefromstring($clean)[2])->toBe(IMAGETYPE_PNG)
        ->and(StampImage::hasTransparency($clean))->toBeTrue();
});

it('detects an image without transparency', function () {
    expect(StampImage::hasTransparency(stampPng(alpha: false)))->toBeFalse()
        ->and(StampImage::hasTransparency(stampPng()))->toBeTrue();
});

it('shrinks a large image and keeps its proportions', function () {
    $clean = StampImage::clean(stampPng(2400, 1200));
    [$width, $height] = getimagesizefromstring((string) $clean);

    expect($width)->toBe(StampImage::MAX_SIDE)->and($height)->toBe(600);
});

it('refuses anything that is not a PNG', function (string $bytes) {
    expect(StampImage::clean($bytes))->toBeNull();
})->with([
    'text' => ['not an image'],
    'jpeg' => [(function (): string {
        $image = imagecreatetruecolor(20, 20);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    })()],
    'svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    'truncated png' => [substr(stampPng(), 0, 60)],
    'empty' => [''],
]);

it('refuses an image with an absurd size before decoding it', function () {
    $header = substr(stampPng(10, 10), 0, 16).pack('N', 60000).pack('N', 60000).substr(stampPng(10, 10), 24);

    expect(StampImage::clean($header))->toBeNull();
});

it('cleans the saved stamp on save and deletes a file that is not a usable PNG', function () {
    Storage::disk('local')->put('branding/11111111-2222-3333-4444-555555555555.png', stampPng(metadata: "Comment\0private note"));
    $identity = app(IdentitySettings::class);
    $identity->stamp_path = 'branding/11111111-2222-3333-4444-555555555555.png';
    $identity->save();

    Livewire::test(ManageIdentity::class)->call('save')->assertHasNoFormErrors();

    expect(Storage::disk('local')->get('branding/11111111-2222-3333-4444-555555555555.png'))->not->toContain('private note')
        ->and(app(IdentitySettings::class)->stamp_path)->toBe('branding/11111111-2222-3333-4444-555555555555.png');

    Storage::disk('local')->put('branding/99999999-2222-3333-4444-555555555555.png', 'this is not a png');
    $identity = app(IdentitySettings::class);
    $identity->stamp_path = 'branding/99999999-2222-3333-4444-555555555555.png';
    $identity->save();

    Livewire::test(ManageIdentity::class)->call('save');

    Storage::disk('local')->assertMissing('branding/99999999-2222-3333-4444-555555555555.png');
    expect(app(IdentitySettings::class)->stamp_path)->toBeNull();
});

it('deletes the file of a removed stamp', function () {
    Storage::disk('local')->put('branding/11111111-2222-3333-4444-555555555555.png', stampPng());
    $identity = app(IdentitySettings::class);
    $identity->stamp_path = 'branding/11111111-2222-3333-4444-555555555555.png';
    $identity->save();

    Livewire::test(ManageIdentity::class)->set('data.stamp_path', null)->call('save');

    Storage::disk('local')->assertMissing('branding/11111111-2222-3333-4444-555555555555.png');
    expect(app(IdentitySettings::class)->stamp_path)->toBeNull();
});

it('refuses a path sent by the browser and never deletes a file through it', function () {
    Storage::disk('local')->put('exports/full-export.zip', 'secret');

    Livewire::test(ManageIdentity::class)->set('data.stamp_path', ['tampered' => 'exports/full-export.zip'])->call('save');

    expect(app(IdentitySettings::class)->stamp_path)->not->toBe('exports/full-export.zip');
    Storage::disk('local')->assertExists('exports/full-export.zip');
});

it('offers a guarded upload field for PNG files only', function () {
    $component = Livewire::test(ManageIdentity::class);
    $field = collect($component->instance()->getSchema('form')->getFlatComponents(withHidden: true))
        ->first(fn ($candidate) => $candidate instanceof GuardedFileUpload && $candidate->getName() === 'stamp_path');

    expect($field)->not->toBeNull()
        ->and($field->getAcceptedFileTypes())->toBe(['image/png'])
        ->and($field->getMaxSize())->toBe(2048);
});

it('does not accept a JPEG upload for the stamp', function () {
    $file = UploadedFile::fake()->image('cachet.jpg', 200, 100);

    Livewire::test(ManageIdentity::class)
        ->set('data.stamp_path', [$file])
        ->call('save')
        ->assertHasFormErrors(['stamp_path']);
});
