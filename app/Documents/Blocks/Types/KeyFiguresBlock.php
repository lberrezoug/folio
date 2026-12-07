<?php

namespace App\Documents\Blocks\Types;

use App\Documents\Blocks\DocumentContext;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;

/**
 * Key figures: up to four large numbers with their caption, on one line.
 */
final class KeyFiguresBlock extends Block
{
    public const KEY = 'key-figures';

    public const MAX_ITEMS = 4;

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('blocks.key_figures.label');
    }

    public function schema(): BuilderBlock
    {
        return BuilderBlock::make(self::KEY)
            ->label($this->label())
            ->icon('heroicon-o-chart-bar')
            ->schema([
                Repeater::make('items')->label(__('blocks.fields.figures'))
                    ->schema([
                        TextInput::make('value')->label(__('blocks.fields.figure'))->required()->maxLength(20),
                        TextInput::make('label')->label(__('blocks.fields.caption'))->required()->maxLength(80),
                    ])
                    ->columns(2)
                    ->minItems(1)
                    ->maxItems(self::MAX_ITEMS)
                    ->defaultItems(3),
            ]);
    }

    public function resolve(array $data, DocumentContext $context): array
    {
        $items = [];

        foreach (array_slice($this->rows($data['items'] ?? []), 0, self::MAX_ITEMS) as $item) {
            $items[] = [
                'value' => $this->plain($item['value'] ?? '', $context),
                'label' => $this->plain($item['label'] ?? '', $context),
            ];
        }

        return ['items' => $items];
    }
}
