<?php

use App\Enums\PdfFont;
use App\Pdf\FontMetrics;
use App\Support\Layouts\Free\FreeDesign;
use App\Support\Layouts\Free\FreeDesignAudit;
use App\Support\Layouts\Free\FreeDesignChecker;
use App\Support\Layouts\Free\FreeStarters;

/**
 * @param  list<array<string, mixed>>  $extra
 * @param  array<string, mixed>  $override  replaces the element with this id
 */
function freeCheckDesign(array $extra = [], array $override = [], array $margins = ['top' => 10, 'right' => 10, 'bottom' => 10, 'left' => 10]): FreeDesign
{
    $base = [
        ['id' => 'number', 'type' => 'field', 'field' => 'document_number', 'x' => 10, 'y' => 20, 'w' => 90, 'h' => 8, 'style' => ['size' => 12]],
        ['id' => 'lines', 'type' => 'table', 'x' => 10, 'y' => 100, 'w' => 190, 'h' => 60, 'style' => []],
        ['id' => 'total', 'type' => 'totals', 'x' => 110, 'y' => 170, 'w' => 90, 'h' => 12, 'style' => ['size' => 12]],
        ['id' => 'mentions', 'type' => 'field', 'field' => 'legal_mentions', 'x' => 10, 'y' => 190, 'w' => 190, 'h' => 25, 'style' => ['size' => 8]],
    ];
    $elements = array_map(fn (array $element): array => array_replace_recursive($element, $override[$element['id']] ?? []), $base);

    return FreeDesign::from(['version' => 1, 'margins' => $margins, 'elements' => [...$elements, ...$extra]]);
}

/** @return list<string> "severity:code:ids" of every issue */
function freeCheckKeys(FreeDesign $design, array $samples = [], string $accent = '#0f766e'): array
{
    return array_map(fn ($issue): string => $issue->severity.':'.$issue->code.':'.implode(',', $issue->elements), (new FreeDesignChecker)->check($design, $samples, $accent));
}

function freeCheckText(string $id, float $x, float $y, float $w, float $h, string $text, array $style = []): array
{
    return ['id' => $id, 'type' => 'text', 'text' => $text, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => $style];
}

it('finds nothing to report on a tidy design', function () {
    expect(freeCheckKeys(freeCheckDesign()))->toBe([]);
});

it('finds nothing to report on the starting points, on the sample documents', function (string $starter) {
    expect(app(FreeDesignAudit::class)->issues(FreeStarters::get($starter)))->toBe([]);
})->with(['blank', 'letter', 'banner']);

it('warns when two elements overlap, but not for decoration', function () {
    $overlap = freeCheckDesign([freeCheckText('a', 10, 20, 50, 8, 'Hello')]);
    $decor = freeCheckDesign([['id' => 'box', 'type' => 'rectangle', 'x' => 10, 'y' => 20, 'w' => 80, 'h' => 10, 'style' => ['fill' => '#eeeeee']]]);

    expect(freeCheckKeys($overlap))->toBe(['warning:overlap:number,a'])
        ->and(freeCheckKeys($decor))->toBe([]);
});

it('ignores a touch of less than half a millimetre', function () {
    expect(freeCheckKeys(freeCheckDesign([freeCheckText('a', 10, 28.2, 50, 8, 'Hello')])))->toBe([]);
});

it('warns when content straddles a margin, not when it sits in one', function () {
    $straddles = freeCheckDesign([freeCheckText('a', 10, 5, 50, 10, 'Hello')]);
    $sideways = freeCheckDesign([freeCheckText('b', 5, 40, 50, 10, 'Hello')]);
    $header = freeCheckDesign([freeCheckText('c', 10, 2, 50, 6, 'Repeated')]);

    expect(freeCheckKeys($straddles))->toBe(['warning:margin:a'])
        ->and(freeCheckKeys($sideways))->toBe(['warning:margin:b'])
        ->and(freeCheckKeys($header))->toBe([]);
});

it('blocks a required element whose color is the color of its background', function () {
    $sameColor = freeCheckDesign(override: ['mentions' => ['style' => ['color' => '#ffffff']]]);
    $onFill = freeCheckDesign(override: ['number' => ['style' => ['color' => '#0f766e', 'fill' => 'accent']]]);
    $accentText = freeCheckDesign(override: ['total' => ['style' => ['color' => 'accent']]]);

    expect(freeCheckKeys($sameColor))->toBe(['error:illegible:mentions'])
        ->and(freeCheckKeys($onFill))->toBe(['error:illegible:number'])
        ->and(freeCheckKeys($accentText, accent: '#ffffff'))->toBe(['error:illegible:total']);
});

it('reads a text over a rectangle against the rectangle, not the page', function () {
    $band = ['id' => 'band', 'type' => 'rectangle', 'x' => 0, 'y' => 0, 'w' => 210, 'h' => 18, 'style' => ['fill' => '#0f766e']];
    $white = freeCheckText('t', 10, 10, 80, 8, 'Hello', ['color' => '#ffffff']);
    $dark = freeCheckText('u', 110, 10, 80, 8, 'Hello', ['color' => '#0f766e']);

    // The rectangle is first in the list, so it is drawn under the texts.
    $design = FreeDesign::from([...freeCheckDesign()->toArray(), 'elements' => [$band, $white, $dark, ...freeCheckDesign()->toArray()['elements']]]);

    expect(freeCheckKeys($design))->toBe(['warning:low_contrast:u']);
});

it('warns about a low contrast on an optional element', function () {
    expect(freeCheckKeys(freeCheckDesign([freeCheckText('a', 10, 40, 50, 8, 'Hello', ['color' => '#cccccc'])])))->toBe(['warning:low_contrast:a']);
});

it('blocks a required element drawn under a filled element that covers it', function () {
    $cover = ['id' => 'cover', 'type' => 'rectangle', 'x' => 5, 'y' => 15, 'w' => 120, 'h' => 20, 'style' => ['fill' => '#dddddd']];

    expect(freeCheckKeys(freeCheckDesign([$cover])))->toBe(['error:hidden:number,cover']);
});

it('lets a required element sit on a rectangle drawn before it', function () {
    $design = freeCheckDesign();
    $under = ['id' => 'under', 'type' => 'rectangle', 'x' => 5, 'y' => 15, 'w' => 120, 'h' => 20, 'style' => ['fill' => '#dddddd']];
    $design = FreeDesign::from([...$design->toArray(), 'elements' => [$under, ...$design->toArray()['elements']]]);

    expect(freeCheckKeys($design))->toBe([]);
});

it('measures the width of a text from the font file', function () {
    $regular = FontMetrics::textWidth(PdfFont::Geist, 'Hello world', 10);

    expect($regular)->toBeGreaterThan(15.0)->toBeLessThan(25.0)
        ->and(FontMetrics::textWidth(PdfFont::Geist, 'Hello world', 20))->toEqualWithDelta(2 * $regular, 0.001)
        ->and(FontMetrics::textWidth(PdfFont::Geist, 'Hello world', 10, bold: true))->toBeGreaterThan($regular)
        ->and(FontMetrics::textWidth(PdfFont::Geist, '', 10))->toBe(0.0);
});

it('warns when a typed text does not fit its box and accepts one that does', function () {
    $long = str_repeat('Word ', 40);

    expect(freeCheckKeys(freeCheckDesign([freeCheckText('a', 10, 40, 50, 8, $long)])))->toBe(['warning:cut:a'])
        ->and(freeCheckKeys(freeCheckDesign([freeCheckText('b', 10, 40, 150, 20, 'Short text')])))->toBe([])
        ->and(freeCheckKeys(freeCheckDesign([freeCheckText('c', 10, 40, 10, 8, 'Extraordinarily')])))->toBe(['warning:cut:c']);
});

it('counts the lines of a text and its explicit line breaks against the height', function () {
    // 3 lines of 10 pt x 1.2 = 12.7 mm: 10 mm is too short, 14 mm is enough.
    expect(freeCheckKeys(freeCheckDesign([freeCheckText('a', 10, 40, 100, 10, "one\ntwo\nthree")])))->toBe(['warning:cut:a'])
        ->and(freeCheckKeys(freeCheckDesign([freeCheckText('b', 10, 40, 100, 14, "one\ntwo\nthree")])))->toBe([]);
});

it('blocks a required field whose sample text is cut off, and only warns for an optional one', function () {
    $mentions = [str_repeat('Legal mention that goes on and on. ', 60)];
    $samples = [['legal_mentions' => $mentions, 'client_name' => $mentions]];
    $client = ['id' => 'client', 'type' => 'field', 'field' => 'client_name', 'x' => 10, 'y' => 40, 'w' => 60, 'h' => 6, 'style' => []];

    expect(freeCheckKeys(freeCheckDesign([$client]), $samples))->toBe(['error:cut:mentions', 'warning:cut:client']);
});

it('leaves a field that a document does not print alone', function () {
    $client = ['id' => 'client', 'type' => 'field', 'field' => 'client_name', 'x' => 10, 'y' => 40, 'w' => 60, 'h' => 6, 'style' => []];

    expect(freeCheckKeys(freeCheckDesign([$client]), [['client_name' => []], ['legal_mentions' => ['Short']]]))->toBe([]);
});

it('measures the totals line against the box', function () {
    $samples = [['totals' => ['NET A PAYER : 1 427 000,00 DA and a lot more words to fill the box']]];

    expect(freeCheckKeys(freeCheckDesign(override: ['total' => ['w' => 30]]), $samples))->toBe(['error:cut:total']);
});

it('warns when an element starts inside the lines table and says it will follow it', function () {
    $note = freeCheckText('note', 10, 120, 80, 8, 'Thank you');

    // No separate overlap warning: the element does not stay where it is drawn.
    expect(freeCheckKeys(freeCheckDesign([$note])))->toBe(['warning:inside_table:note,lines']);
});

it('warns when the blocks under the table are taller than a page', function () {
    // Margins of 40 mm leave 217 mm of content; the tall block alone spans 240 mm below the table.
    $tall = ['id' => 'tall', 'type' => 'rectangle', 'x' => 40, 'y' => 50, 'w' => 130, 'h' => 240, 'style' => ['fill' => '#eeeeee']];
    $design = freeCheckDesign([$tall], ['lines' => ['y' => 45, 'h' => 20], 'number' => ['y' => 20, 'h' => 8]], ['top' => 40, 'right' => 40, 'bottom' => 40, 'left' => 40]);

    expect(freeCheckKeys($design))->toContain('warning:tail_too_tall:total,mentions,tall');
});

it('reports the same problem once across several samples and lists the errors first', function () {
    $mentions = [str_repeat('Legal mention that goes on and on. ', 60)];
    $design = freeCheckDesign([freeCheckText('a', 10, 20, 50, 8, 'Hello')]);
    $issues = (new FreeDesignChecker)->check($design, [['legal_mentions' => $mentions], ['legal_mentions' => $mentions]]);

    expect(array_map(fn ($issue): string => $issue->severity.':'.$issue->code, $issues))->toBe(['error:cut', 'warning:overlap'])
        ->and(FreeDesignChecker::errors($issues))->toHaveCount(1);
});

it('gives a readable message for every kind of problem in both languages', function (string $locale) {
    app()->setLocale($locale);
    $mentions = [str_repeat('Legal mention that goes on and on. ', 12)];
    $cover = ['id' => 'cover', 'type' => 'rectangle', 'x' => 5, 'y' => 15, 'w' => 120, 'h' => 20, 'style' => ['fill' => '#dddddd']];
    $design = freeCheckDesign([freeCheckText('a', 10, 5, 50, 8, 'Hello'), freeCheckText('b', 10, 120, 80, 8, 'x'), $cover], ['mentions' => ['style' => ['color' => '#ffffff']]]);

    foreach ((new FreeDesignChecker)->check($design, [['legal_mentions' => $mentions]]) as $issue) {
        expect($issue->message())->not->toContain('layouts.free.issues')->not->toContain(':name')->not->toContain(':other');
    }
})->with(['fr', 'en']);
