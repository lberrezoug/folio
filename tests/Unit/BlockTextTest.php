<?php

use App\Documents\Blocks\BlockText;
use App\Documents\Blocks\RenderMode;
use App\Exceptions\TemplateRenderException;
use App\Templates\TemplateRenderer;

function blockText(): BlockText
{
    return new BlockText(new TemplateRenderer);
}

it('highlights and counts a manual field in preview', function () {
    $text = blockText();

    $html = $text->rich('<p>Démarrage le [date] après l\'acompte de [40] %.</p>', [], RenderMode::Preview);

    expect($html)->toBe('<p>Démarrage le <span class="champ-manuel">[date]</span> après l\'acompte de <span class="champ-manuel">[40]</span> %.</p>')
        ->and($text->manualFieldCount())->toBe(2);
});

it('counts manual fields without marking anything in the final render', function () {
    $text = blockText();

    $html = $text->rich('<p>Livraison le [date].</p>', [], RenderMode::Final);

    expect($html)->toBe('<p>Livraison le [date].</p>')
        ->and($text->manualFieldCount())->toBe(1);
});

it('does not count brackets coming from a variable', function () {
    $text = blockText();

    $html = $text->rich('<p>Contrat {{ contrat.numero }}</p>', ['contrat' => ['numero' => '[numéro à attribuer]']], RenderMode::Preview);

    expect($html)->toBe('<p>Contrat [numéro à attribuer]</p>')
        ->and($text->manualFieldCount())->toBe(0);
});

it('does not count a manual field in a discarded branch', function () {
    $text = blockText();

    $html = $text->rich('<p>{% if devis.numero %}Réf. {{ devis.numero }}{% else %}[référence]{% endif %}</p>', ['devis' => ['numero' => 'DEV-2026-001']], RenderMode::Preview);

    expect($html)->toBe('<p>Réf. DEV-2026-001</p>')
        ->and($text->manualFieldCount())->toBe(0);
});

it('leaves the brackets of a Twig expression intact', function () {
    $text = blockText();

    $html = $text->rich('<p>{{ devis["numero"] }}</p>', ['devis' => ['numero' => 'DEV-1']], RenderMode::Preview);

    expect($html)->toBe('<p>DEV-1</p>')
        ->and($text->manualFieldCount())->toBe(0);
});

it('removes markers entered by the user', function () {
    $text = blockText();

    $html = $text->rich('<p>'.BlockText::OPEN.'faux'.BlockText::CLOSE.' texte</p>', [], RenderMode::Preview);

    expect($html)->toBe('<p>faux texte</p>')
        ->and($text->manualFieldCount())->toBe(0);
});

it('removes dangerous tags and attributes', function () {
    $html = blockText()->rich('<p onclick="x()">Bonjour<script>alert(1)</script><img src="http://exemple.test/a.png"></p>', [], RenderMode::Preview);

    expect($html)->toBe('<p>Bonjouralert(1)</p>');
});

it('escapes a plain text and highlights its manual fields', function () {
    $text = blockText();

    $html = $text->plain('Audit <b>de</b> {{ entreprise.raison_sociale }} — [titre]', ['entreprise' => ['raison_sociale' => 'Atlas & Fils']], RenderMode::Preview);

    expect($html)->toBe('Audit &lt;b&gt;de&lt;/b&gt; Atlas &amp; Fils — <span class="champ-manuel">[titre]</span>')
        ->and($text->manualFieldCount())->toBe(1);
});

it('accumulates the manual fields of several texts', function () {
    $text = blockText();
    $text->plain('[a]', [], RenderMode::Final);
    $text->rich('<p>[b] et [c]</p>', [], RenderMode::Final);

    expect($text->manualFieldCount())->toBe(3);
});

it('refuses an unknown variable', function () {
    blockText()->rich('<p>{{ inconnu.valeur }}</p>', [], RenderMode::Preview);
})->throws(TemplateRenderException::class);

it('refuses a function outside the allowlist', function () {
    blockText()->plain('{{ constant("PHP_VERSION") }}', [], RenderMode::Preview);
})->throws(TemplateRenderException::class);

it('recognizes a manual field that contains a variable', function () {
    $text = blockText();

    $html = $text->plain('[Titre, ex. « Sécuriser {{ entreprise.raison_sociale }} »]', ['entreprise' => ['raison_sociale' => 'Atlas']], RenderMode::Preview);

    expect($html)->toBe('<span class="champ-manuel">[Titre, ex. « Sécuriser Atlas »]</span>')
        ->and($text->manualFieldCount())->toBe(1);
});

it('recognizes a manual field that contains a condition', function () {
    $text = blockText();

    $html = $text->plain('[acompte{% if devis.total %} sur {{ devis.total }}{% endif %}]', ['devis' => ['total' => '1 000 DA']], RenderMode::Final);

    expect($html)->toBe('[acompte sur 1 000 DA]')
        ->and($text->manualFieldCount())->toBe(1);
});

it('leaves no marker when a field overlaps a discarded branch', function () {
    $text = blockText();

    $html = $text->plain('{% if devis.numero %}[début{% endif %} fin]', ['devis' => ['numero' => '']], RenderMode::Preview);

    expect($html)->toBe(' fin]')
        ->and($text->manualFieldCount())->toBe(0);
});
