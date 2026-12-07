<?php

use App\Enums\LayoutStyle;
use App\Enums\PdfFont;
use App\Filament\Forms\Components\FreeDesignEditor;
use App\Filament\Resources\DocumentLayouts\Pages\CreateDocumentLayout;
use App\Filament\Resources\DocumentLayouts\Pages\EditDocumentLayout;
use App\Models\DocumentLayout;
use App\Models\User;
use App\Support\Layouts\Free\FreeStarters;
use App\Support\Layouts\LayoutPreview;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->owner = User::factory()->withAppAuthentication()->create();
    $this->actingAs($this->owner);
});

it('creates a free layout from the editor state', function () {
    $design = FreeStarters::letter()->toArray();

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Mine', 'base_style' => 'free'])
        ->set('data.free_design', $design)
        ->call('create')
        ->assertHasNoFormErrors();

    $layout = DocumentLayout::query()->sole();

    expect($layout->base_style)->toBe(LayoutStyle::Free)
        ->and($layout->freeDesign()?->toArray())->toBe($design);
});

it('starts a new free layout from a blank page', function () {
    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Blank', 'base_style' => 'free'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(DocumentLayout::query()->sole()->freeDesign()?->toArray())->toBe(FreeStarters::blank()->toArray());
});

it('refuses a free design without a required element', function () {
    $design = FreeStarters::letter()->toArray();
    $design['elements'] = array_values(array_filter($design['elements'], fn (array $e): bool => $e['type'] !== 'totals'));

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Broken', 'base_style' => 'free'])
        ->set('data.free_design', $design)
        ->call('create')
        ->assertHasFormErrors(['free_design']);

    expect(DocumentLayout::query()->count())->toBe(0);
});

it('refuses a free design with an unknown key or a box outside the page', function (callable $change) {
    $design = FreeStarters::letter()->toArray();
    $design = $change($design);

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Broken', 'base_style' => 'free'])
        ->set('data.free_design', $design)
        ->call('create')
        ->assertHasFormErrors(['free_design']);

    expect(DocumentLayout::query()->count())->toBe(0);
})->with([
    'unknown key' => [function (array $d): array {
        $d['elements'][0]['html'] = '<b>x</b>';

        return $d;
    }],
    'outside the page' => [function (array $d): array {
        $d['elements'][0]['x'] = 205;

        return $d;
    }],
    'not an object' => [fn (array $d): array => ['elements' => 'x']],
]);

it('loads the stored design into the editor and saves a change', function () {
    $layout = DocumentLayout::query()->create([
        'name' => 'Free', 'base_style' => LayoutStyle::Free, 'options' => [], 'free_design' => FreeStarters::banner(),
    ]);
    $changed = FreeStarters::banner()->toArray();
    $changed['elements'][1]['x'] = 15.5;

    Livewire::test(EditDocumentLayout::class, ['record' => $layout->getKey()])
        ->assertSchemaStateSet(['free_design' => FreeStarters::banner()->toArray()])
        ->set('data.free_design', $changed)
        ->call('save')
        ->assertHasNoFormErrors();

    expect($layout->fresh()->freeDesign()?->toArray())->toBe($changed);
});

it('shows the editor and hides the block options only for the free style', function () {
    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['base_style' => 'free'])
        ->assertFormFieldVisible('free_design')
        ->assertFormFieldHidden('options.title_align')
        ->fillForm(['base_style' => 'modern'])
        ->assertFormFieldHidden('free_design')
        ->assertFormFieldVisible('options.title_align');
});

it('does not store a free design on another style', function () {
    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Modern', 'base_style' => 'modern'])
        ->set('data.free_design', FreeStarters::letter()->toArray())
        ->call('create')
        ->assertHasNoFormErrors();

    expect(DocumentLayout::query()->sole()->getRawOriginal('free_design'))->toBeNull();
});

it('hands the free design of the editor to the preview, checked', function () {
    $design = FreeStarters::banner()->toArray();
    $preview = app(LayoutPreview::class);

    $preview->remember($this->owner->id, ['base_style' => 'free', 'free_design' => $design]);
    $recalled = $preview->recall($this->owner->id)['layout'];

    expect($recalled->base_style)->toBe(LayoutStyle::Free)
        ->and($recalled->freeDesign()?->toArray())->toBe($design);

    $design['elements'][0]['x'] = 500;
    $preview->remember($this->owner->id, ['base_style' => 'free', 'free_design' => $design]);

    expect($preview->recall($this->owner->id)['layout']->freeDesign())->toBeNull();
});

it('renders the editor with its script and no inline handler', function () {
    $html = Livewire::test(CreateDocumentLayout::class)->fillForm(['base_style' => 'free'])->html();

    // The script itself is an @assets block, added to the page and not to the component html.
    expect($html)->toContain('data-free-design-editor')
        ->and($html)->not->toMatch('/\son[a-z]+\s*=/i')
        ->and(file_get_contents(resource_path('views/filament/forms/free-design-editor.blade.php')))->toContain('js/free-design-editor.js');
});

it('keeps the editor script free of dynamic code and markup injection', function () {
    $script = file_get_contents(public_path('js/free-design-editor.js'));

    expect($script)->not->toMatch('/\beval\s*\(|new Function|innerHTML|outerHTML|insertAdjacentHTML|document\.write/');
});

it('hands the starting layouts and the fonts to the editor', function () {
    $config = (new FreeDesignEditor('free_design'))->editorConfig();

    expect(array_column($config['starters'], 'key'))->toBe(array_keys(FreeStarters::all()))
        ->and($config['starters'][1]['design'])->toBe(FreeStarters::letter()->toArray())
        ->and(array_column($config['fonts'], 'value'))->toBe(array_map(fn (PdfFont $f): string => $f->value, PdfFont::cases()))
        ->and($config['limits'])->toMatchArray(['sizeMin' => 5.0, 'sizeMax' => 72.0, 'borderMax' => 2.0, 'lineHeightMin' => 0.8, 'lineHeightMax' => 3.0]);
});

it('saves every look property of an element chosen in the editor', function () {
    $design = FreeStarters::letter()->toArray();
    $design['elements'][1]['style'] = [
        'font' => 'spectral', 'size' => 14.5, 'bold' => true, 'italic' => true, 'align' => 'center',
        'color' => '#aa0000', 'fill' => 'accent', 'border_color' => '#00aa00', 'border_width' => 0.5, 'line_height' => 1.5,
    ];

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Styled', 'base_style' => 'free'])
        ->set('data.free_design', $design)
        ->call('create')
        ->assertHasNoFormErrors();

    $style = DocumentLayout::query()->sole()->freeDesign()?->toArray()['elements'][1]['style'];

    expect($style)->toMatchArray(['font' => 'spectral', 'size' => 14.5, 'fill' => 'accent', 'border_color' => '#00aa00']);
});

it('refuses a look property out of its bounds', function (string $key, mixed $value) {
    $design = FreeStarters::letter()->toArray();
    $design['elements'][1]['style'][$key] = $value;

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Bad', 'base_style' => 'free'])
        ->set('data.free_design', $design)
        ->call('create')
        ->assertHasFormErrors(['free_design']);
})->with([
    'size too small' => ['size', 2],
    'size too large' => ['size', 200],
    'unknown font' => ['font', 'comic-sans'],
    'css color' => ['color', 'red'],
    'border too thick' => ['border_width', 9],
    'unknown alignment' => ['align', 'justify'],
]);

it('gives the editor script the properties panel and the starting points', function () {
    $script = file_get_contents(public_path('js/free-design-editor.js'));

    expect($script)->toContain('setStyle')->toContain('applyStarter')->toContain('revert');
});

it('refuses to save a design whose required element would not be readable', function () {
    $design = FreeStarters::letter()->toArray();

    foreach ($design['elements'] as $index => $element) {
        if (($element['field'] ?? null) === 'legal_mentions') {
            $design['elements'][$index]['style']['color'] = '#ffffff';
        }
    }

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Invisible', 'base_style' => 'free'])
        ->set('data.free_design', $design)
        ->call('create')
        ->assertHasFormErrors(['free_design']);

    expect(DocumentLayout::query()->count())->toBe(0);
});

it('saves a design with a warning and tells the owner what to check', function () {
    $design = FreeStarters::letter()->toArray();
    $design['elements'][] = ['id' => 'note', 'type' => 'text', 'text' => 'Overlapping note', 'x' => 120, 'y' => 10, 'w' => 60, 'h' => 8, 'style' => []];

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Careless', 'base_style' => 'free'])
        ->set('data.free_design', $design)
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified(trans_choice('layouts.free.editor.issues_title', 1, ['count' => 1]));

    expect(DocumentLayout::query()->count())->toBe(1);
});

it('sends the problems of the page to the editor while it is edited', function () {
    $design = FreeStarters::letter()->toArray();
    $design['elements'][] = ['id' => 'note', 'type' => 'text', 'text' => 'Overlapping note', 'x' => 120, 'y' => 10, 'w' => 60, 'h' => 8, 'style' => []];

    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Live', 'base_style' => 'free'])
        ->set('data.free_design', $design)
        ->call('autosave')
        ->assertDispatched('free-design-issues', fn (string $event, array $params): bool => collect($params['issues'])->contains(fn (array $issue): bool => $issue['code'] === 'overlap' && $issue['elements'] === ['title', 'note'] && $issue['message'] !== ''));
});

it('sends no problem for another style', function () {
    Livewire::test(CreateDocumentLayout::class)
        ->fillForm(['name' => 'Classic', 'base_style' => 'classic'])
        ->call('autosave')
        ->assertDispatched('free-design-issues', fn (string $event, array $params): bool => $params['issues'] === []);
});

it('keeps the fonts and colour of a layout switched to the free style', function () {
    $layout = DocumentLayout::query()->create([
        'name' => 'Switch', 'base_style' => LayoutStyle::Classic, 'options' => ['body_font' => PdfFont::Spectral->value, 'color' => '#0f766e'],
    ]);

    Livewire::test(EditDocumentLayout::class, ['record' => $layout->getKey()])
        ->fillForm(['base_style' => 'free'])
        ->set('data.free_design', FreeStarters::blank()->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    $options = $layout->fresh()->layoutOptions();

    expect($options->bodyFont)->toBe(PdfFont::Spectral)->and($options->color)->toBe('#0f766e');
});

it('keeps only a valid design in the preview cache', function () {
    $preview = app(LayoutPreview::class);

    $preview->remember(7, ['base_style' => 'free', 'free_design' => ['version' => 1, 'junk' => str_repeat('x', 1000)]]);
    expect(Cache::get('layout-preview:7')['free_design'])->toBeNull();

    $preview->remember(7, ['base_style' => 'free', 'free_design' => FreeStarters::letter()->toArray()]);
    expect(Cache::get('layout-preview:7')['free_design'])->toBe(FreeStarters::letter()->toArray())
        ->and($preview->recall(7)['layout']->freeDesign()?->toArray())->toBe(FreeStarters::letter()->toArray());
});
