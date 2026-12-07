<?php

namespace App\Documents\Blocks\Types;

use App\Documents\Blocks\DocumentContext;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/**
 * Phases table: content, deliverable and duration of each step of the service.
 */
final class PhasesBlock extends Block
{
    public const KEY = 'phases';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('blocks.phases.label');
    }

    public function schema(): BuilderBlock
    {
        return BuilderBlock::make(self::KEY)
            ->label($this->label())
            ->icon('heroicon-o-table-cells')
            ->schema([
                TextInput::make('heading')->label(__('blocks.fields.section_title'))->maxLength(150),
                Textarea::make('intro')->label(__('blocks.fields.intro'))->rows(2)->maxLength(600),
                Repeater::make('rows')->label(__('blocks.fields.phases'))
                    ->schema([
                        TextInput::make('name')->label(__('blocks.fields.phase'))->required()->maxLength(60),
                        TextInput::make('duration')->label(__('blocks.fields.duration'))->maxLength(30),
                        Textarea::make('content')->label(__('blocks.fields.content'))->rows(2)->maxLength(400),
                        TextInput::make('deliverable')->label(__('blocks.fields.deliverable'))->maxLength(150),
                    ])
                    ->columns(2)
                    ->minItems(1)
                    ->maxItems(10)
                    ->defaultItems(3),
                $this->newPageToggle(),
            ]);
    }

    public function resolve(array $data, DocumentContext $context): array
    {
        $rows = [];

        foreach ($this->rows($data['rows'] ?? []) as $index => $row) {
            $rows[] = [
                'number' => sprintf('%02d', $index + 1),
                'name' => $this->plain($row['name'] ?? '', $context),
                'content' => $this->plain($row['content'] ?? '', $context),
                'deliverable' => $this->plain($row['deliverable'] ?? '', $context),
                'duration' => $this->plain($row['duration'] ?? '', $context),
            ];
        }

        return [
            'heading' => $this->plain($data['heading'] ?? '', $context),
            'intro' => $this->plain($data['intro'] ?? '', $context),
            'rows' => $rows,
        ];
    }
}
