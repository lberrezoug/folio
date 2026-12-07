<?php

namespace App\Documents\Blocks\Types;

use App\Documents\Blocks\DocumentContext;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;

/**
 * Callout: a message to remember, highlighted.
 */
final class CalloutBlock extends Block
{
    public const KEY = 'callout';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('blocks.callout.label');
    }

    public function schema(): BuilderBlock
    {
        return BuilderBlock::make(self::KEY)
            ->label($this->label())
            ->icon('heroicon-o-light-bulb')
            ->schema([
                TextInput::make('title')->label(__('blocks.fields.callout_title'))->default('À retenir')->maxLength(80),
                RichEditor::make('body')->label(__('blocks.fields.text'))->required(),
            ]);
    }

    public function resolve(array $data, DocumentContext $context): array
    {
        return [
            'title' => $this->plain($data['title'] ?? '', $context),
            'body' => $this->rich($data['body'] ?? '', $context),
        ];
    }
}
