<?php

use App\Documents\Blocks\BlockList;

it('removes empty fields and keeps the block order', function () {
    $blocks = [
        ['type' => 'cover', 'data' => ['style' => null, 'title' => 'Titre', 'kicker' => '', 'new_page' => false]],
        ['type' => 'text', 'data' => ['body' => '<p>Texte</p>', 'new_page' => true]],
    ];

    expect(BlockList::normalize($blocks))->toBe([
        ['type' => 'cover', 'data' => ['title' => 'Titre']],
        ['type' => 'text', 'data' => ['body' => '<p>Texte</p>', 'new_page' => true]],
    ]);
});

it('renumbers repeated fields indexed by edit identifiers', function () {
    $blocks = [['type' => 'key-figures', 'data' => ['items' => [
        '5f0c1b0e-9d1a-4f6e-8c55-0d7c9a1b2c3d' => ['value' => '42', 'label' => 'postes'],
        '7a1d2c3b-4e5f-4a6b-9c8d-1e2f3a4b5c6d' => ['value' => '2', 'label' => null],
    ]]]];

    expect(BlockList::normalize($blocks)[0]['data']['items'])->toBe([
        ['value' => '42', 'label' => 'postes'],
        ['value' => '2'],
    ]);
});

it('discards malformed entries', function () {
    expect(BlockList::normalize(['texte', ['data' => []], ['type' => ''], ['type' => 'text']]))
        ->toBe([['type' => 'text', 'data' => []]])
        ->and(BlockList::normalize(null))->toBe([]);
});

it('gives the same shape to two equivalent inputs', function () {
    $stored = [['type' => 'text', 'data' => ['heading' => 'A', 'body' => '<p>B</p>']]];
    $edited = [['type' => 'text', 'data' => ['body' => '<p>B</p>', 'heading' => 'A', 'new_page' => false]]];

    expect(BlockList::normalize($stored) == BlockList::normalize($edited))->toBeTrue();
});
