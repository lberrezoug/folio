<?php

use App\Documents\Blocks\BlockRegistry;
use App\Documents\Blocks\BlockText;
use App\Documents\Blocks\DocumentContext;
use App\Documents\Blocks\RenderMode;
use App\Documents\Brand\BrandKitFactory;
use App\Documents\DocumentRenderer;
use App\Exceptions\TemplateRenderException;
use App\Models\Document;
use App\Settings\IdentitySettings;
use App\Templates\TemplateRenderer;

dataset('content blocks', [
    'callout' => ['callout', ['title' => 'À retenir', 'body' => '<p onclick="x()">Le risque est [risque].</p>']],
    'key figures' => ['key-figures', ['items' => [['value' => '42', 'label' => 'postes'], ['value' => '[x]', 'label' => 'jours d\'arrêt']]]],
    'phases' => ['phases', ['heading' => 'Ce que je propose', 'intro' => 'Trois étapes.', 'rows' => [
        ['name' => 'Diagnostic', 'content' => '[entretiens]', 'deliverable' => 'Rapport', 'duration' => '5 jours'],
        ['name' => 'Mise en œuvre', 'content' => 'Actions retenues', 'deliverable' => 'Note de livraison', 'duration' => '8 jours'],
    ]]],
    'milestones' => ['milestones', ['heading' => 'Planning', 'items' => [['when' => 'Semaine 46', 'what' => 'Signature'], ['when' => '[date]', 'what' => 'Démarrage']]]],
    'signatures' => ['signatures', ['client_label' => 'Nom, date et [cachet]', 'provider_label' => '']],
    'about' => ['about', ['heading' => 'Pourquoi moi', 'body' => '<p>Quinze ans de [domaine].</p>', 'points' => [['title' => 'Un interlocuteur unique', 'text' => 'Du diagnostic à la mise en œuvre']]]],
]);

it('renders each block in both themes and counts its field to complete', function (string $type, array $data) {
    $document = Document::factory()->create(['blocks' => [['type' => $type, 'data' => $data]]]);
    $identity = app(IdentitySettings::class);

    foreach (['cabinet', 'technique'] as $theme) {
        $identity->document_theme = $theme;
        $identity->save();

        $rendered = app(DocumentRenderer::class)->render($document, $document->blocks, RenderMode::Preview);

        expect($rendered->pdf->pageCount)->toBe(1)
            ->and($rendered->manualFields)->toBe(1);
    }
})->with('content blocks');

it('passes each entered text through the sandbox', function (string $type, array $data) {
    // A forbidden Twig function, slipped into the first text field of the block, must be refused.
    $poison = '{{ constant("PHP_VERSION") }}';
    array_walk_recursive($data, function (mixed &$value) use ($poison): void {
        $value = is_string($value) && $value !== '' ? $value.$poison : $value;
    });
    $document = Document::factory()->create(['blocks' => [['type' => $type, 'data' => $data]]]);

    app(DocumentRenderer::class)->render($document, $document->blocks, RenderMode::Preview);
})->with('content blocks')->throws(TemplateRenderException::class);

it('caps the key figures and milestones at four items', function () {
    $six = array_fill(0, 6, ['value' => '1', 'label' => 'a', 'when' => 'S1', 'what' => 'b']);
    $registry = app(BlockRegistry::class);
    $context = new DocumentContext(
        [], app(BrandKitFactory::class)->make(), null, RenderMode::Preview,
        new BlockText(new TemplateRenderer),
    );

    expect($registry->get('key-figures')->resolve(['items' => $six], $context)['items'])->toHaveCount(4)
        ->and($registry->get('milestones')->resolve(['items' => $six], $context)['items'])->toHaveCount(4);
});

it('offers the nine blocks, the cover first', function () {
    $keys = array_map(fn ($block) => $block->key(), app(BlockRegistry::class)->all());

    expect($keys)->toBe(['cover', 'text', 'callout', 'key-figures', 'phases', 'milestones', 'about', 'pricing', 'signatures']);
});

it('gives an edit form to each block', function () {
    foreach (app(BlockRegistry::class)->all() as $block) {
        expect($block->schema()->getName())->toBe($block->key());
    }
});
