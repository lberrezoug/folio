<?php

namespace App\Filament\Forms\Components;

use App\Enums\PdfFont;
use App\Support\Layouts\Free\FreeDesign;
use App\Support\Layouts\Free\FreeDesignAudit;
use App\Support\Layouts\Free\FreeDesignChecker;
use App\Support\Layouts\Free\FreeElementType;
use App\Support\Layouts\Free\FreeField;
use App\Support\Layouts\Free\FreeIssue;
use App\Support\Layouts\Free\FreeStarters;
use App\Support\Layouts\Free\FreeStyle;
use App\Support\Layouts\LayoutOptions;
use Closure;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Canvas editor of a free document layout. The state is the design as an array (the JSON schema
 * of FreeDesign); the browser part lives in public/js/free-design-editor.js. Nothing typed here
 * is trusted: the rule below runs the same checks as the model cast.
 */
final class FreeDesignEditor extends Field
{
    protected string $view = 'filament.forms.free-design-editor';

    protected function setUp(): void
    {
        parent::setUp();

        $this->default(fn (): array => FreeStarters::blank()->toArray());
        $this->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
            $errors = FreeDesign::errors($value);

            if ($errors !== []) {
                $fail(__('layouts.free.editor.invalid', ['detail' => implode(' ', array_slice($errors, 0, 3))]));

                return;
            }

            // A required element that would not be readable, visible or whole blocks the save.
            $options = $get('options');
            $blocking = FreeDesignChecker::errors(app(FreeDesignAudit::class)->issues(
                FreeDesign::from($value),
                LayoutOptions::fromArray(is_array($options) ? $options : [])->bodyFont,
            ));

            if ($blocking !== []) {
                $fail(__('layouts.free.editor.blocked', ['detail' => implode(' ', array_map(fn (FreeIssue $issue): string => $issue->message(), array_slice($blocking, 0, 3)))]));
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function editorConfig(): array
    {
        $fields = array_map(
            fn (FreeField $field): array => ['value' => $field->value, 'label' => $field->getLabel(), 'group' => $field->group()],
            FreeField::cases(),
        );
        $types = [];

        foreach (FreeElementType::cases() as $type) {
            $types[$type->value] = __('layouts.free.editor.types.'.$type->value);
        }

        return [
            'fields' => $fields,
            'required' => array_map(fn (FreeField $field): string => $field->value, FreeField::requiredFields()),
            'types' => $types,
            'i18n' => trans('layouts.free.editor.js'),
            'maxElements' => FreeDesign::MAX_ELEMENTS,
            'maxMargin' => FreeDesign::MAX_MARGIN,
            'textMax' => FreeDesign::TEXT_MAX_LENGTH,
            'fonts' => array_map(fn (PdfFont $font): array => ['value' => $font->value, 'label' => $font->getLabel()], PdfFont::cases()),
            'starters' => array_map(
                fn (string $key, FreeDesign $design): array => ['key' => $key, 'label' => FreeStarters::label($key), 'design' => $design->toArray()],
                array_keys(FreeStarters::all()),
                FreeStarters::all(),
            ),
            'limits' => [
                'sizeMin' => FreeStyle::MIN_SIZE,
                'sizeMax' => FreeStyle::MAX_SIZE,
                'borderMax' => FreeStyle::MAX_BORDER,
                'lineHeightMin' => FreeStyle::MIN_LINE_HEIGHT,
                'lineHeightMax' => FreeStyle::MAX_LINE_HEIGHT,
            ],
        ];
    }
}
