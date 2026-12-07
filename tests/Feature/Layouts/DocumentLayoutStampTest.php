<?php

use App\Enums\LayoutStyle;
use App\Filament\Resources\DocumentLayouts\Pages\CreateDocumentLayout;
use App\Models\CreditNote;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\User;
use App\Pdf\InvoicePdf;
use App\Pdf\SalesDocumentPdf;
use App\Settings\IdentitySettings;
use App\Support\Layouts\LayoutOptions;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function stampLayoutPng(): string
{
    $image = imagecreatetruecolor(40, 20);
    imagealphablending($image, false);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagesavealpha($image, true);
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

function stampLayoutWithImage(): void
{
    Storage::disk('local')->put('branding/stamp.png', stampLayoutPng());
    $identity = app(IdentitySettings::class);
    $identity->stamp_path = 'branding/stamp.png';
    $identity->save();
}

function stampLayoutQuoteHtml(array $options, string $style = 'detailed'): string
{
    $quote = SalesDocument::factory()->create();
    SalesDocumentLine::factory()->create(['sales_document_id' => $quote->id]);

    return app(SalesDocumentPdf::class)->html($quote->fresh(), DocumentLayout::factory()->make(['base_style' => LayoutStyle::from($style), 'options' => $options]));
}

beforeEach(function () {
    Storage::fake('local');
});

it('prints no stamp by default, even when an image is set', function () {
    stampLayoutWithImage();

    expect(stampLayoutQuoteHtml([]))->not->toContain('class="stamp"')
        ->and(LayoutOptions::fromArray([])->stampPosition)->toBe('none')
        ->and(LayoutOptions::fromArray([])->stampSize)->toBe('medium');
});

it('prints the stamp where the layout says, at the chosen size', function (string $position, string $align, string $size, string $width) {
    stampLayoutWithImage();

    $html = stampLayoutQuoteHtml(['stamp_position' => $position, 'stamp_size' => $size]);

    expect($html)->toContain('class="stamp"')
        ->and($html)->toContain('text-align: '.$align)
        ->and($html)->toContain('max-width: '.$width.'mm')
        ->and($html)->toContain('<img class="stamp-image" src="data:image/png;base64,');
})->with([
    ['left', 'left', 'small', '30'],
    ['center', 'center', 'medium', '45'],
    ['right', 'right', 'large', '65'],
]);

it('prints nothing without an image, whatever the position', function () {
    expect(stampLayoutQuoteHtml(['stamp_position' => 'right']))->not->toContain('class="stamp"');
});

it('prints it after the amounts and the terms of every document, in every style', function (string $style) {
    stampLayoutWithImage();
    $options = ['stamp_position' => 'right'];
    $quote = stampLayoutQuoteHtml($options, $style);

    $invoice = Invoice::factory()->create();
    InvoiceLine::factory()->create(['invoice_id' => $invoice->id]);
    $layout = DocumentLayout::factory()->make(['base_style' => LayoutStyle::from($style), 'options' => $options]);
    $creditNote = CreditNote::factory()->create();

    foreach ([$quote, app(InvoicePdf::class)->html($invoice->fresh(), $layout), app(InvoicePdf::class)->creditNoteHtml($creditNote, $layout)] as $html) {
        expect($html)->toContain('class="stamp"')
            ->and(substr_count($html, 'class="stamp"'))->toBe(1)
            ->and(strpos($html, 'class="stamp"'))->toBeGreaterThan(strpos($html, 'class="lines'));
    }
})->with(['classic', 'modern', 'minimal', 'detailed']);

it('ignores a stamp image that is no longer a PNG on the disk', function () {
    Storage::disk('local')->put('branding/stamp.png', 'broken');
    $identity = app(IdentitySettings::class);
    $identity->stamp_path = 'branding/stamp.png';
    $identity->save();

    expect(stampLayoutQuoteHtml(['stamp_position' => 'right']))->not->toContain('class="stamp"');
});

it('falls back to the defaults for unknown stamp options', function () {
    $options = LayoutOptions::fromArray(['stamp_position' => 'top', 'stamp_size' => 'huge']);

    expect($options->stampPosition)->toBe('none')->and($options->stampSize)->toBe('medium');
});

it('saves the stamp options from the layout form', function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Cachet', 'base_style' => 'detailed', 'options' => ['stamp_position' => 'right', 'stamp_size' => 'large']])
        ->call('create')
        ->assertHasNoFormErrors();

    $options = DocumentLayout::query()->where('name', 'Cachet')->firstOrFail()->layoutOptions();
    expect($options->stampPosition)->toBe('right')->and($options->stampSize)->toBe('large');

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Mauvais', 'base_style' => 'detailed', 'options' => ['stamp_position' => 'top']])
        ->call('create')
        ->assertHasFormErrors(['options.stamp_position']);
});
