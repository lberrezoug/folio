<?php

use App\Enums\LayoutDocumentType;
use App\Enums\LayoutStyle;
use App\Filament\Resources\DocumentLayouts\DocumentLayoutResource;
use App\Filament\Resources\DocumentLayouts\Pages\CreateDocumentLayout;
use App\Filament\Resources\DocumentLayouts\Pages\EditDocumentLayout;
use App\Filament\Resources\DocumentLayouts\Pages\ListDocumentLayouts;
use App\Models\Company;
use App\Models\CreditNote;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Models\User;
use App\Support\Layouts\SampleDocument;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->owner = User::factory()->withAppAuthentication()->create();
    $this->actingAs($this->owner);
});

it('reserves the layouts to the owner', function () {
    $this->get(DocumentLayoutResource::getUrl('index'))->assertOk();

    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());

    $this->get(DocumentLayoutResource::getUrl('index'))->assertForbidden();
    $this->get(route('filament.app.layouts.preview'))->assertForbidden();
});

it('creates a layout with its options and defaults', function () {
    Livewire::test(CreateDocumentLayout::class)
        ->fillForm([
            'name' => 'Bleu',
            'base_style' => 'modern',
            'options' => ['color' => '#112233', 'logo_position' => 'right', 'line_numbers' => false],
            'default_for' => ['invoice', 'credit_note'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $layout = DocumentLayout::query()->sole();

    expect($layout->base_style)->toBe(LayoutStyle::Modern)
        ->and($layout->layoutOptions()->color)->toBe('#112233')
        ->and($layout->layoutOptions()->logoPosition)->toBe('right')
        ->and($layout->layoutOptions()->lineNumbers)->toBeFalse()
        ->and(DocumentLayout::defaultFor(LayoutDocumentType::Invoice)?->id)->toBe($layout->id)
        ->and(DocumentLayout::defaultFor(LayoutDocumentType::CreditNote)?->id)->toBe($layout->id)
        ->and(DocumentLayout::defaultFor(LayoutDocumentType::Quote))->toBeNull();
});

it('refuses a missing name and unsafe values', function () {
    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => '', 'base_style' => 'modern', 'options' => ['color' => 'red;}', 'footer' => str_repeat('a', 201)]])
        ->call('create')
        ->assertHasFormErrors(['name', 'options.color', 'options.footer']);

    expect(DocumentLayout::query()->count())->toBe(0);
});

it('shows the defaults of a layout and removes the unchecked ones', function () {
    $layout = DocumentLayout::factory()->create();
    $layout->makeDefaultFor(LayoutDocumentType::Invoice);
    $other = DocumentLayout::factory()->create();
    $other->makeDefaultFor(LayoutDocumentType::Quote);

    Livewire::test(EditDocumentLayout::class, ['record' => $layout->id])
        ->assertSchemaStateSet(['default_for' => ['invoice']])
        ->fillForm(['default_for' => ['proforma']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(DocumentLayout::defaultFor(LayoutDocumentType::Invoice))->toBeNull()
        ->and(DocumentLayout::defaultFor(LayoutDocumentType::Proforma)?->id)->toBe($layout->id)
        ->and(DocumentLayout::defaultFor(LayoutDocumentType::Quote)?->id)->toBe($other->id);
});

it('duplicates a layout without its defaults', function () {
    $layout = DocumentLayout::factory()->create(['name' => 'Bleu', 'options' => ['color' => '#112233']]);
    $layout->makeDefaultFor(LayoutDocumentType::Invoice);

    Livewire::test(ListDocumentLayouts::class)->callAction(TestAction::make('duplicate')->table($layout));

    $copy = DocumentLayout::query()->whereKeyNot($layout->id)->sole();

    expect($copy->name)->toBe('Bleu (copie)')
        ->and($copy->options)->toBe($layout->options)
        ->and($copy->defaultTypes())->toBe([]);
});

it('previews unsaved choices on sample documents without writing anything', function (string $type, string $locale) {
    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['base_style' => 'detailed', 'preview_type' => $type, 'preview_locale' => $locale])
        ->call('autosave')
        ->assertDispatched('document-saved');

    $response = $this->get(route('filament.app.layouts.preview'))->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->getContent())->toStartWith('%PDF-')
        ->and(DocumentLayout::query()->count())->toBe(0)
        ->and(Invoice::query()->count() + SalesDocument::query()->count() + CreditNote::query()->count() + Company::query()->count())->toBe(0)
        ->and(DB::table('document_counters')->count())->toBe(0);
})->with(['quote', 'proforma', 'invoice', 'credit_note'])->with(['fr', 'en']);

it('writes the sample document in the chosen language with the chosen layout', function () {
    $layout = new DocumentLayout(['base_style' => LayoutStyle::Detailed, 'options' => ['color' => '#aa0011']]);

    expect(app(SampleDocument::class)->html(LayoutDocumentType::Invoice, 'en', $layout))
        ->toContain('INVOICE No.')->toContain('#aa0011')->toContain('class="parties"');
});

it('previews before any choice was sent', function () {
    $this->get(route('filament.app.layouts.preview'))->assertOk();
});
