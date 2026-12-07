<?php

namespace App\Documents\Blocks\Types;

use App\Documents\Blocks\DocumentContext;
use App\Enums\DocumentTheme;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/**
 * Cover page, full page, no header or footer. Two styles: Cabinet (background in the
 * main color) and Atelier technique (side band). By default, the theme's own.
 */
final class CoverBlock extends Block
{
    public const KEY = 'cover';

    public const STYLE_THEME = 'theme';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('blocks.cover.label');
    }

    public function schema(): BuilderBlock
    {
        return BuilderBlock::make(self::KEY)
            ->label($this->label())
            ->icon('heroicon-o-document')
            ->maxItems(1)
            ->schema([
                Select::make('style')->label(__('blocks.fields.cover_style'))
                    ->options([
                        self::STYLE_THEME => __('blocks.cover.styles.theme'),
                        DocumentTheme::Cabinet->value => __('blocks.cover.styles.cabinet'),
                        DocumentTheme::Technique->value => __('blocks.cover.styles.technique'),
                    ])
                    ->default(self::STYLE_THEME)
                    ->selectablePlaceholder(false),
                TextInput::make('kicker')->label(__('blocks.fields.kicker'))->default('Proposition commerciale')->maxLength(80),
                Textarea::make('title')->label(__('blocks.fields.title'))->rows(2)->required()->maxLength(200),
                TextInput::make('client_line')->label(__('blocks.fields.recipient'))->maxLength(250),
                TextInput::make('reference_line')->label(__('blocks.fields.reference_line'))->maxLength(250),
            ]);
    }

    public function view(array $data, DocumentContext $context): string
    {
        return 'documents.blocks.cover-'.$this->style($data, $context)->value;
    }

    public function resolve(array $data, DocumentContext $context): array
    {
        return [
            'kicker' => $this->plain($data['kicker'] ?? '', $context),
            'title' => $this->plain($data['title'] ?? '', $context),
            'clientLine' => $this->plain($data['client_line'] ?? '', $context),
            'referenceLine' => $this->plain($data['reference_line'] ?? '', $context),
        ];
    }

    /**
     * Background color of the cover page, according to the chosen style.
     *
     * @param  array<string, mixed>  $data
     */
    public function background(array $data, DocumentContext $context): string
    {
        return $this->style($data, $context) === DocumentTheme::Cabinet ? $context->brand->primary : '#ffffff';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function style(array $data, DocumentContext $context): DocumentTheme
    {
        $style = $data['style'] ?? self::STYLE_THEME;

        return (is_string($style) ? DocumentTheme::tryFrom($style) : null) ?? $context->brand->theme;
    }
}
