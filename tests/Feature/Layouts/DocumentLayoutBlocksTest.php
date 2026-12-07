<?php

use App\Enums\LayoutDocumentType;
use App\Enums\LayoutStyle;
use App\Filament\Resources\DocumentLayouts\Pages\CreateDocumentLayout;
use App\Filament\Resources\DocumentLayouts\Pages\EditDocumentLayout;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\User;
use App\Pdf\InvoicePdf;
use App\Settings\IdentitySettings;
use App\Support\Layouts\LayoutOptions;
use App\Support\Layouts\SampleDocument;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** HTML of a sample document under the given block options. */
function blockHtml(array $options = [], string $style = 'classic', string $type = 'invoice', string $locale = 'fr'): string
{
    $layout = new DocumentLayout(['base_style' => LayoutStyle::from($style), 'options' => $options]);

    return app(SampleDocument::class)->html(LayoutDocumentType::from($type), $locale, $layout);
}

/** Body of the document: the style sheet also names the classes. */
function blockBody(string $html): string
{
    return substr($html, (int) strpos($html, '<body>'));
}

it('keeps valid block options and rejects the others', function () {
    $valid = [
        'logo_position' => 'center', 'details_align' => 'right', 'title_align' => 'center', 'client_position' => 'left',
        'dates_align' => 'left', 'title_number' => false, 'client_label' => 'recipient', 'dates_table' => 'yes',
        'words_position' => 'beside', 'terms_order' => 'payment_first',
    ];

    expect(array_intersect_key(LayoutOptions::fromArray($valid)->toArray(), $valid))->toEqual($valid)
        ->and(LayoutOptions::fromArray([
            'details_align' => 'left; } body {', 'title_align' => 'justify', 'client_position' => 'center',
            'dates_align' => ['left'], 'title_number' => 'no', 'client_label' => '<b>x</b>', 'dates_table' => true,
            'words_position' => 'above', 'terms_order' => 'none',
        ]))->toEqual(new LayoutOptions);
});

it('aligns the identity details, title, dates and client block on request', function () {
    expect(blockHtml())->not->toContain('.header .identity { text-align')->not->toContain('.dates { text-align: left')
        ->and(blockHtml(['details_align' => 'center']))->toContain('.header .identity { text-align: center; }')
        ->and(blockHtml(['dates_align' => 'left']))->toContain('.dates { text-align: left; }')
        ->and(blockHtml(['client_position' => 'left']))->toContain('.client { margin-left: 0; margin-right: 40%; }')
        ->and(blockHtml(['client_position' => 'right']))->toContain('.client { margin-left: 40%; margin-right: 0; }');
});

it('puts an aligned title on its own row', function (string $align) {
    $html = blockHtml(['title_align' => $align]);

    expect($html)->toContain(".title .heading { text-align: {$align}; }")
        ->and(blockBody($html))->toContain('class="title stacked"');
})->with(['left', 'center', 'right']);

it('keeps a single rule beside a side aligned title in the detailed style', function () {
    expect(substr_count(blockBody(blockHtml([], 'detailed')), 'class="rule"'))->toBe(2)
        ->and(substr_count(blockBody(blockHtml(['title_align' => 'left'], 'detailed')), 'class="rule"'))->toBe(1)
        ->and(substr_count(blockBody(blockHtml(['title_align' => 'right'], 'detailed')), 'class="rule"'))->toBe(1);
});

it('swaps the two columns of the detailed style to put the client on the right', function () {
    $left = blockBody(blockHtml([], 'detailed'));
    $right = blockBody(blockHtml(['client_position' => 'right'], 'detailed'));

    expect(strpos($left, 'class="party"'))->toBeLessThan(strpos($left, 'class="dates"'))
        ->and(strpos($right, 'class="dates"'))->toBeLessThan(strpos($right, 'class="party"'));
});

it('centers the logo above the identity details', function () {
    Storage::fake('local');
    Storage::disk('local')->put('logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    $identity = app(IdentitySettings::class);
    $identity->logo_path = 'logo.png';
    $identity->save();

    $html = blockHtml(['logo_position' => 'center']);

    expect(blockBody($html))->toContain('class="logo-row"')
        ->and(substr_count($html, '<img class="logo"'))->toBe(1)
        ->and($html)->toContain('.header td { text-align: center; }');
});

it('moves the number next to the dates when the title leaves it out', function (string $type, string $heading, string $number) {
    $body = blockBody(blockHtml(['title_number' => false], 'classic', $type));
    $full = $number.'-'.now()->year.'-001';

    expect($body)->toMatch('#<td class="heading">\s*'.$heading.'\s*(<div class="muted">|</td>)#')
        ->toContain("Numéro : {$full}")
        ->and(blockBody(blockHtml([], 'classic', $type)))->toContain("{$heading} N° {$full}")->not->toContain('Numéro :');
})->with([
    ['quote', 'DEVIS', 'DEV'],
    ['proforma', 'FACTURE PROFORMA', 'PRO'],
    ['invoice', 'FACTURE', 'FAC'],
    ['credit_note', 'AVOIR', 'AV'],
]);

it('still says that a document without a number is a draft', function () {
    $layout = new DocumentLayout(['base_style' => LayoutStyle::Classic, 'options' => ['title_number' => false]]);
    $invoice = Invoice::factory()->create();

    expect(app(InvoicePdf::class)->html($invoice, $layout))->toContain('Numéro : BROUILLON');
});

it('writes the chosen client label in the language of the client', function (string $label, string $fr, string $en) {
    expect(blockHtml(['client_label' => $label]))->toContain($fr.'Société Exemple')
        ->and(blockHtml(['client_label' => $label], 'classic', 'invoice', 'en'))->toContain($en.'Sample Company');
})->with([
    ['client', 'Client : ', 'Client: '],
    ['recipient', 'Destinataire : ', 'Recipient: '],
    ['addressee', 'Adressé à : ', 'Addressed to: '],
]);

it('can print the client name without a label', function () {
    expect(blockHtml(['client_label' => 'none']))->toMatch('#<div class="client-name">\s*Société Exemple\s*</div>#');
});

it('sets the dates as a table of labels and values', function (string $style) {
    $body = blockBody(blockHtml(['dates_table' => 'yes', 'title_number' => false], $style));
    $today = now()->format('d/m/Y');

    expect($body)->toContain('class="meta"')
        ->toMatch('#<th>Date</th>\s*<td>'.$today.'</td>#')
        ->toMatch('#<th>Échéance</th>#')
        ->toMatch('#<th>Numéro</th>\s*<td>FAC-#')
        ->not->toContain("Date : {$today}");
})->with(['classic', 'detailed']);

it('places the amount in words beside or below the total', function () {
    expect(blockBody(blockHtml()))->not->toContain('class="summary"')
        ->and(blockBody(blockHtml(['words_position' => 'beside'])))->toContain('class="summary"')
        ->and(blockHtml(['words_position' => 'beside']))->toContain('.summary .words {')
        ->and(blockBody(blockHtml([], 'detailed')))->toContain('class="summary"')
        ->and(blockBody(blockHtml(['words_position' => 'below'], 'detailed')))->not->toContain('class="summary"');
});

it('prints the payment details before or after the legal mentions', function (string $type, string $words) {
    $after = blockBody(blockHtml(['words_position' => $words], 'classic', $type));
    $before = blockBody(blockHtml(['words_position' => $words, 'terms_order' => 'payment_first'], 'classic', $type));

    expect(strpos($after, 'class="mentions"'))->toBeLessThan(strpos($after, 'class="terms"'))
        ->and(strpos($before, 'class="terms"'))->toBeLessThan(strpos($before, 'class="mentions"'))
        ->and(substr_count($before, 'class="terms"'))->toBe(1)
        ->and(substr_count($after, 'class="terms"'))->toBe(1);
})->with(['quote', 'proforma', 'invoice'])->with(['below', 'beside']);

it('separates the payment details from the mentions beside the total', function () {
    $rule = '.summary .words .terms { margin: 0 0 3mm 0; }';

    expect(blockHtml(['words_position' => 'beside', 'terms_order' => 'payment_first']))->toContain($rule)
        ->and(blockHtml(['words_position' => 'beside']))->not->toContain($rule);
});

it('never hides billed information or a legal mention', function (string $style) {
    $options = [
        'logo_position' => 'center', 'details_align' => 'right', 'title_align' => 'right', 'client_position' => 'right',
        'dates_align' => 'center', 'words_position' => 'beside', 'terms_order' => 'payment_first',
    ];

    foreach (['quote', 'proforma', 'invoice', 'credit_note'] as $type) {
        $texts = function (string $html): array {
            preg_match_all('#>([^<>]+)<#', blockBody($html), $matches);
            $found = array_values(array_filter(array_map('trim', $matches[1]), 'strlen'));
            sort($found);

            return $found;
        };

        expect($texts(blockHtml($options, $style, $type)))->toBe($texts(blockHtml([], $style, $type)));
    }
})->with(['classic', 'modern', 'minimal', 'detailed']);

it('renders the block options as a PDF', function (string $style) {
    $layout = new DocumentLayout(['base_style' => LayoutStyle::from($style), 'options' => [
        'logo_position' => 'center', 'title_align' => 'center', 'dates_table' => 'yes', 'dates_align' => 'center',
        'title_number' => false, 'words_position' => 'beside', 'terms_order' => 'payment_first',
    ]]);

    foreach (LayoutDocumentType::cases() as $type) {
        expect(app(SampleDocument::class)->pdf($type, 'fr', $layout))->toStartWith('%PDF-');
    }
})->with(['classic', 'detailed']);

describe('editor', function () {
    beforeEach(function () {
        Filament::setCurrentPanel('app');
        $this->actingAs(User::factory()->withAppAuthentication()->create());
    });

    it('saves the block options', function () {
        $options = [
            'details_align' => 'center', 'title_align' => 'right', 'client_position' => 'left', 'dates_align' => 'center',
            'title_number' => false, 'client_label' => 'addressee', 'dates_table' => 'yes',
            'words_position' => 'beside', 'terms_order' => 'payment_first',
        ];

        Livewire::test(CreateDocumentLayout::class)
            ->fillForm(['name' => 'Blocs', 'options' => $options])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(array_intersect_key(DocumentLayout::query()->sole()->layoutOptions()->toArray(), $options))->toEqual($options);
    });

    it('keeps the defaults of a layout saved before the block options', function () {
        $layout = DocumentLayout::factory()->create(['options' => []]);

        Livewire::test(EditDocumentLayout::class, ['record' => $layout->id])
            ->assertSchemaStateSet(['options.title_number' => true, 'options.title_align' => 'auto', 'options.client_label' => 'client'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($layout->fresh()->layoutOptions())->toEqual(new LayoutOptions);
    });
});
