<?php

use App\Enums\LayoutDocumentType;
use App\Enums\LayoutStyle;
use App\Models\DocumentLayout;
use App\Support\Layouts\LayoutOptions;

it('has no default layout until one is chosen', function () {
    expect(DocumentLayout::defaultFor(LayoutDocumentType::Invoice))->toBeNull();
});

it('keeps one default layout per document type', function () {
    $first = DocumentLayout::factory()->create();
    $second = DocumentLayout::factory()->create();

    $first->makeDefaultFor(LayoutDocumentType::Invoice);
    $first->makeDefaultFor(LayoutDocumentType::Quote);
    $second->makeDefaultFor(LayoutDocumentType::Invoice);

    expect(DocumentLayout::defaultFor(LayoutDocumentType::Invoice)?->id)->toBe($second->id)
        ->and(DocumentLayout::defaultFor(LayoutDocumentType::Quote)?->id)->toBe($first->id)
        ->and(DocumentLayout::defaultFor(LayoutDocumentType::CreditNote))->toBeNull();
});

it('forgets the default when its layout is deleted', function () {
    $layout = DocumentLayout::factory()->create();
    $layout->makeDefaultFor(LayoutDocumentType::Proforma);

    $layout->delete();

    expect(DocumentLayout::defaultFor(LayoutDocumentType::Proforma))->toBeNull();
});

it('uses safe values for unknown or hostile options', function () {
    $options = LayoutOptions::fromArray([
        'color' => 'red; } body { display: none',
        'logo_position' => 'middle',
        'logo_size' => ['large'],
        'line_numbers' => 'yes',
        'body_font' => 'comic',
        'footer' => '   ',
    ]);

    expect($options)->toEqual(new LayoutOptions);
});

it('keeps valid options', function () {
    $data = [
        'color' => '#AA0011', 'logo_position' => 'right', 'logo_size' => 'large', 'line_numbers' => false,
        'signature_box' => false, 'footer' => 'Merci de votre confiance', 'body_font' => 'inter', 'heading_font' => 'spectral',
        'details_align' => 'center', 'title_align' => 'left', 'client_position' => 'right', 'dates_align' => 'auto',
        'title_number' => false, 'client_label' => 'none', 'dates_table' => 'yes', 'words_position' => 'below',
        'terms_order' => 'payment_first', 'text_size' => 'large', 'margins' => 'narrow', 'spacing' => 'airy',
        'description_width' => 'wide',
        'show_activity' => false, 'show_address' => true, 'show_phone' => false, 'show_email' => true, 'show_website' => false,
        'label_ae_card' => 'Carte AE', 'label_nif' => null, 'label_phone' => 'Tél.', 'label_email' => null, 'label_website' => null,
        'stamp_position' => 'right', 'stamp_size' => 'large',
        'identity_size' => 'small', 'identity_spacing' => 'tight', 'logo_vertical' => 'middle',
    ];

    expect(LayoutOptions::fromArray($data)->toArray())->toBe($data);
});

it('stores the style and cleaned options', function () {
    $layout = DocumentLayout::factory()->create([
        'base_style' => LayoutStyle::Modern, 'options' => ['color' => 'nope', 'logo_size' => 'small'],
    ])->fresh();

    expect($layout->base_style)->toBe(LayoutStyle::Modern)
        ->and($layout->layoutOptions()->color)->toBeNull()
        ->and($layout->layoutOptions()->logoSize)->toBe('small');
});
