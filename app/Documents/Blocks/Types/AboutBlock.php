<?php

namespace App\Documents\Blocks\Types;

use App\Documents\Blocks\DocumentContext;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;

/**
 * About / Why me: an introduction text and a few strengths.
 */
final class AboutBlock extends Block
{
    public const KEY = 'about';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('blocks.about.label');
    }

    public function schema(): BuilderBlock
    {
        return BuilderBlock::make(self::KEY)
            ->label($this->label())
            ->icon('heroicon-o-user-circle')
            ->schema([
                TextInput::make('heading')->label(__('blocks.fields.section_title'))->default('Pourquoi moi')->maxLength(150),
                RichEditor::make('body')->label(__('blocks.fields.presentation')),
                Repeater::make('points')->label(__('blocks.fields.strengths'))
                    ->schema([
                        TextInput::make('title')->label(__('blocks.fields.strength'))->required()->maxLength(60),
                        TextInput::make('text')->label(__('blocks.fields.detail'))->maxLength(200),
                    ])
                    ->columns(2)
                    ->maxItems(6)
                    ->defaultItems(3),
                $this->newPageToggle(),
            ]);
    }

    public function resolve(array $data, DocumentContext $context): array
    {
        $points = [];

        foreach ($this->rows($data['points'] ?? []) as $point) {
            $points[] = [
                'title' => $this->plain($point['title'] ?? '', $context),
                'text' => $this->plain($point['text'] ?? '', $context),
            ];
        }

        return [
            'heading' => $this->plain($data['heading'] ?? '', $context),
            'body' => $this->rich($data['body'] ?? '', $context),
            'points' => $points,
            'legalLine' => $context->brand->legalLine,
            'contactLine' => $context->brand->contactLine,
        ];
    }
}
