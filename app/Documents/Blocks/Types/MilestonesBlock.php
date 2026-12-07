<?php

namespace App\Documents\Blocks\Types;

use App\Documents\Blocks\DocumentContext;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;

/**
 * Milestones: up to four dated steps, on one line (schedule, next steps).
 */
final class MilestonesBlock extends Block
{
    public const KEY = 'milestones';

    public const MAX_ITEMS = 4;

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('blocks.milestones.label');
    }

    public function schema(): BuilderBlock
    {
        return BuilderBlock::make(self::KEY)
            ->label($this->label())
            ->icon('heroicon-o-calendar-days')
            ->schema([
                TextInput::make('heading')->label(__('blocks.fields.section_title'))->maxLength(150),
                Repeater::make('items')->label(__('blocks.fields.milestones'))
                    ->schema([
                        TextInput::make('when')->label(__('blocks.fields.when'))->required()->maxLength(40),
                        TextInput::make('what')->label(__('blocks.fields.what'))->required()->maxLength(150),
                    ])
                    ->columns(2)
                    ->minItems(1)
                    ->maxItems(self::MAX_ITEMS)
                    ->defaultItems(3),
                $this->newPageToggle(),
            ]);
    }

    public function resolve(array $data, DocumentContext $context): array
    {
        $items = [];

        foreach (array_slice($this->rows($data['items'] ?? []), 0, self::MAX_ITEMS) as $item) {
            $items[] = [
                'when' => $this->plain($item['when'] ?? '', $context),
                'what' => $this->plain($item['what'] ?? '', $context),
            ];
        }

        return [
            'heading' => $this->plain($data['heading'] ?? '', $context),
            'items' => $items,
        ];
    }
}
