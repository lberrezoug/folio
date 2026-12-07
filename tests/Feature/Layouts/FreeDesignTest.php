<?php

use App\Enums\LayoutStyle;
use App\Enums\PdfFont;
use App\Models\DocumentLayout;
use App\Support\Layouts\Free\FreeDesign;
use App\Support\Layouts\Free\FreeElementType;
use App\Support\Layouts\Free\FreeField;
use App\Support\Layouts\Free\FreeStarters;
use App\Support\Layouts\Free\InvalidFreeDesign;

/** A valid design with the required elements, changed by the callback. */
function freeData(?Closure $change = null): array
{
    $data = FreeStarters::blank()->toArray();

    if ($change !== null) {
        $data = $change($data) ?? $data;
    }

    return $data;
}

function freeErrors(array $data): string
{
    return implode(' | ', FreeDesign::errors($data));
}

it('has a free style', function () {
    expect(LayoutStyle::from('free'))->toBe(LayoutStyle::Free)
        ->and(LayoutStyle::Free->getLabel())->not->toBe('layouts.styles.free');
});

it('accepts every starting point and keeps it unchanged through an array round trip', function () {
    expect(FreeStarters::all())->not->toBeEmpty();

    foreach (FreeStarters::all() as $key => $design) {
        expect(FreeDesign::errors($design->toArray()))->toBe([], $key)
            ->and(FreeDesign::from($design->toArray())->toArray())->toBe($design->toArray(), $key);
    }
});

it('has hand-written starting points with their names in both languages', function () {
    foreach (['fr', 'en'] as $locale) {
        app()->setLocale($locale);

        foreach (array_keys(FreeStarters::all()) as $key) {
            expect(FreeStarters::label($key))->not->toStartWith('layouts.');
        }
    }

    expect(array_keys(FreeStarters::all()))->toContain('blank');
});

it('copies a starting point', function () {
    expect(FreeStarters::get('blank')->toArray())->toBe(FreeStarters::blank()->toArray())
        ->and(FreeStarters::get('nope'))->toBeNull();
});

it('puts the required elements on every starting point', function () {
    foreach (FreeStarters::all() as $key => $design) {
        $fields = array_map(fn ($e) => $e->field, $design->elements);
        $types = array_map(fn ($e) => $e->type, $design->elements);

        expect($fields)->toContain(FreeField::DocumentNumber, FreeField::LegalMentions)
            ->and($types)->toContain(FreeElementType::Totals, FreeElementType::Table);
    }
});

it('refuses a design without its required elements', function () {
    $without = fn (callable $drop) => freeData(function (array $data) use ($drop) {
        $data['elements'] = array_values(array_filter($data['elements'], fn (array $e) => ! $drop($e)));

        return $data;
    });

    expect(freeErrors($without(fn ($e) => ($e['field'] ?? null) === 'document_number')))->toContain('document_number')
        ->and(freeErrors($without(fn ($e) => ($e['field'] ?? null) === 'legal_mentions')))->toContain('legal_mentions')
        ->and(freeErrors($without(fn ($e) => $e['type'] === 'totals')))->toContain('totals')
        ->and(freeErrors($without(fn ($e) => $e['type'] === 'table')))->toContain('table');
});

it('refuses a second table or a second totals block', function () {
    foreach (['table', 'totals'] as $type) {
        $data = freeData(function (array $data) use ($type) {
            $copy = collect($data['elements'])->firstWhere('type', $type);
            $copy['id'] = 'copy';
            $data['elements'][] = $copy;

            return $data;
        });

        expect(freeErrors($data))->toContain($type);
    }
});

it('refuses a design that is not a version 1 object', function () {
    expect(FreeDesign::errors(null))->not->toBe([])
        ->and(FreeDesign::errors('x'))->not->toBe([])
        ->and(freeErrors(freeData(fn ($d) => ['version' => 2] + $d)))->toContain('version')
        ->and(freeErrors(freeData(function ($d) {
            unset($d['version']);

            return $d;
        })))->toContain('version')
        ->and(freeErrors(freeData(function ($d) {
            $d['elements'] = 'x';

            return $d;
        })))->toContain('elements');
});

it('refuses unknown keys so nothing hidden is stored', function () {
    expect(freeErrors(freeData(function ($d) {
        $d['script'] = '<script>';

        return $d;
    })))->toContain('script')
        ->and(freeErrors(freeData(function ($d) {
            $d['elements'][0]['html'] = '<b>x</b>';

            return $d;
        })))->toContain('html')
        ->and(freeErrors(freeData(function ($d) {
            $d['elements'][0]['style']['css'] = 'display:none';

            return $d;
        })))->toContain('css');
});

it('refuses elements outside the A4 page or with a wrong size', function (string $key, mixed $value) {
    $data = freeData(function ($d) use ($key, $value) {
        $d['elements'][0][$key] = $value;

        return $d;
    });

    expect(FreeDesign::errors($data))->not->toBe([]);
})->with([
    'negative x' => ['x', -1],
    'negative y' => ['y', -0.5],
    'too wide' => ['w', 211],
    'too tall' => ['h', 298],
    'zero width' => ['w', 0],
    'no height' => ['h', 0],
    'x past the page' => ['x', 209],
    'y past the page' => ['y', 296],
    'text for a number' => ['x', '10'],
    'null' => ['w', null],
    'nan-like' => ['w', 'NaN'],
    'bool' => ['x', true],
]);

it('refuses an element whose box leaves the page', function () {
    $data = freeData(function ($d) {
        $d['elements'][0]['x'] = 150;
        $d['elements'][0]['w'] = 100;

        return $d;
    });

    expect(freeErrors($data))->toContain('elements.0');
});

it('rounds positions to a hundredth of a millimetre', function () {
    $design = FreeDesign::from(freeData(function ($d) {
        $d['elements'][0]['x'] = 10.123456;

        return $d;
    }));

    expect($design->elements[0]->x)->toBe(10.12);
});

it('refuses unknown types, fields and duplicate or malformed ids', function (callable $change) {
    expect(FreeDesign::errors(freeData($change)))->not->toBe([]);
})->with([
    'type' => [function ($d) {
        $d['elements'][0]['type'] = 'html';

        return $d;
    }],
    'field' => [function ($d) {
        $i = array_search('field', array_column($d['elements'], 'type'), true);
        $d['elements'][$i]['field'] = 'password_hash';

        return $d;
    }],
    'field on a text' => [function ($d) {
        $d['elements'][] = ['id' => 'extra', 'type' => 'text', 'x' => 10, 'y' => 10, 'w' => 20, 'h' => 5, 'text' => 'x', 'field' => 'document_number'];

        return $d;
    }],
    'duplicate id' => [function ($d) {
        $d['elements'][1]['id'] = $d['elements'][0]['id'];

        return $d;
    }],
    'bad id' => [function ($d) {
        $d['elements'][0]['id'] = 'a b"><x';

        return $d;
    }],
    'missing id' => [function ($d) {
        unset($d['elements'][0]['id']);

        return $d;
    }],
]);

it('limits the number of elements', function () {
    $data = freeData(function ($d) {
        for ($i = 0; $i < FreeDesign::MAX_ELEMENTS; $i++) {
            $d['elements'][] = ['id' => "t{$i}", 'type' => 'text', 'x' => 10, 'y' => 10, 'w' => 20, 'h' => 5, 'text' => 'x'];
        }

        return $d;
    });

    expect(freeErrors($data))->toContain('elements');
});

it('limits text length and refuses control characters', function () {
    $text = fn (string $value) => freeData(function ($d) use ($value) {
        $d['elements'][] = ['id' => 'extra', 'type' => 'text', 'x' => 10, 'y' => 10, 'w' => 20, 'h' => 5, 'text' => $value];

        return $d;
    });

    expect(FreeDesign::errors($text(str_repeat('a', FreeDesign::TEXT_MAX_LENGTH))))->toBe([])
        ->and(freeErrors($text(str_repeat('a', FreeDesign::TEXT_MAX_LENGTH + 1))))->toContain('text')
        ->and(freeErrors($text("bad\x00byte")))->toContain('text')
        ->and(FreeDesign::errors($text("two\nlines")))->toBe([])
        ->and(FreeDesign::errors($text('<script>alert(1)</script>')))->toBe([]);
});

it('keeps markup in a text as plain text', function () {
    $design = FreeDesign::from(freeData(function ($d) {
        $d['elements'][] = ['id' => 'extra', 'type' => 'text', 'x' => 10, 'y' => 10, 'w' => 20, 'h' => 5, 'text' => '<b>x</b>'];

        return $d;
    }));

    expect(collect($design->elements)->last()->text)->toBe('<b>x</b>');
});

it('refuses hostile or out of range style values', function (string $key, mixed $value) {
    $data = freeData(function ($d) use ($key, $value) {
        $d['elements'][0]['style'][$key] = $value;

        return $d;
    });

    expect(FreeDesign::errors($data))->not->toBe([]);
})->with([
    'color css' => ['color', 'red; } body { display: none'],
    'color short' => ['color', '#fff'],
    'color name' => ['color', 'red'],
    'fill url' => ['fill', 'url(http://x)'],
    'border color' => ['border_color', 'expression(1)'],
    'font' => ['font', 'comic'],
    'font array' => ['font', ['geist']],
    'size small' => ['size', 1],
    'size huge' => ['size', 500],
    'size text' => ['size', '10pt'],
    'align' => ['align', 'justify; x'],
    'bold' => ['bold', 'yes'],
    'border width' => ['border_width', 50],
    'negative border' => ['border_width', -1],
    'line height' => ['line_height', 20],
]);

it('accepts the closed style choices', function () {
    $design = FreeDesign::from(freeData(function ($d) {
        $d['elements'][0]['style'] = [
            'font' => 'inter', 'size' => 12.5, 'bold' => true, 'italic' => true, 'align' => 'right',
            'color' => '#AA0011', 'fill' => '#ffffff', 'border_color' => 'accent', 'border_width' => 0.4,
            'line_height' => 1.5,
        ];

        return $d;
    }));
    $style = $design->elements[0]->style;

    expect($style->font)->toBe(PdfFont::Inter)
        ->and($style->size)->toBe(12.5)
        ->and($style->bold)->toBeTrue()
        ->and($style->align)->toBe('right')
        ->and($style->color)->toBe('#AA0011')
        ->and($style->borderColor)->toBe('accent');
});

it('uses defaults when a style is not given', function () {
    $design = FreeDesign::from(freeData(function ($d) {
        unset($d['elements'][0]['style']);

        return $d;
    }));

    expect($design->elements[0]->style->size)->toBe(10.0)
        ->and($design->elements[0]->style->font)->toBeNull()
        ->and($design->elements[0]->style->align)->toBe('left');
});

it('bounds the page margins', function () {
    expect(freeErrors(freeData(function ($d) {
        $d['margins']['top'] = 90;

        return $d;
    })))->toContain('margins')
        ->and(freeErrors(freeData(function ($d) {
            $d['margins']['left'] = -2;

            return $d;
        })))->toContain('margins')
        ->and(freeErrors(freeData(function ($d) {
            unset($d['margins']['left']);

            return $d;
        })))->toContain('margins');
});

it('keeps a line to one axis and requires an image-free logo element', function () {
    $line = fn (array $box) => freeData(function ($d) use ($box) {
        $d['elements'][] = ['id' => 'rule', 'type' => 'line', 'style' => ['border_width' => 0.3]] + $box;

        return $d;
    });

    expect(FreeDesign::errors($line(['x' => 10, 'y' => 40, 'w' => 100, 'h' => 0])))->toBe([])
        ->and(FreeDesign::errors($line(['x' => 10, 'y' => 40, 'w' => 0, 'h' => 50])))->toBe([])
        ->and(FreeDesign::errors($line(['x' => 10, 'y' => 40, 'w' => 100, 'h' => 50])))->not->toBe([])
        ->and(FreeDesign::errors($line(['x' => 10, 'y' => 40, 'w' => 0, 'h' => 0])))->not->toBe([]);

    $logo = freeData(function ($d) {
        $d['elements'][] = ['id' => 'logo', 'type' => 'logo', 'x' => 10, 'y' => 10, 'w' => 30, 'h' => 15, 'text' => 'x'];

        return $d;
    });

    expect(freeErrors($logo))->toContain('text');
});

it('refuses a required element made unreadable', function () {
    $data = freeData(function ($d) {
        $i = array_search('document_number', array_column($d['elements'], 'field'), true);
        $d['elements'][$i]['style']['size'] = 1;

        return $d;
    });

    expect(FreeDesign::errors($data))->not->toBe([]);
});

it('throws every error at once when building an invalid design', function () {
    try {
        FreeDesign::from(['version' => 3]);
        $this->fail('no exception');
    } catch (InvalidFreeDesign $e) {
        expect($e->errors)->not->toBe([])->and($e->getMessage())->toContain('version');
    }

    expect(FreeDesign::tryFrom(['version' => 3]))->toBeNull()
        ->and(FreeDesign::tryFrom(FreeStarters::blank()->toArray()))->toBeInstanceOf(FreeDesign::class);
});

it('has a closed catalog of fields grouped for the editor', function () {
    foreach (FreeField::cases() as $field) {
        expect($field->group())->toBeIn(['issuer', 'document', 'client', 'amounts', 'payment', 'credit_note'])
            ->and($field->getLabel())->not->toStartWith('layouts.');
    }

    expect(FreeField::requiredFields())->toBe([FreeField::DocumentNumber, FreeField::LegalMentions]);
});

it('stores a free design on a layout and gives it back as an object', function () {
    $layout = DocumentLayout::factory()->free()->create();

    $fresh = $layout->fresh();

    expect($fresh->base_style)->toBe(LayoutStyle::Free)
        ->and($fresh->freeDesign())->toBeInstanceOf(FreeDesign::class)
        ->and($fresh->freeDesign()->toArray())->toBe(FreeStarters::blank()->toArray());
});

it('refuses to store an invalid design', function () {
    expect(fn () => DocumentLayout::factory()->create(['base_style' => LayoutStyle::Free, 'free_design' => ['version' => 1, 'elements' => []]]))
        ->toThrow(InvalidFreeDesign::class);
});

it('keeps no design on the other styles and survives a corrupted column', function () {
    $classic = DocumentLayout::factory()->create();

    expect($classic->fresh()->freeDesign())->toBeNull();

    $layout = DocumentLayout::factory()->free()->create();
    DB::table('document_layouts')->where('id', $layout->id)->update(['free_design' => '{"version":9}']);

    expect($layout->fresh()->freeDesign())->toBeNull();
});

it('duplicates the design with the layout', function () {
    $layout = DocumentLayout::factory()->free()->create();
    $copy = $layout->replicate();
    $copy->name = 'Copy';
    $copy->save();

    expect($copy->fresh()->freeDesign()->toArray())->toBe($layout->freeDesign()->toArray());
});
