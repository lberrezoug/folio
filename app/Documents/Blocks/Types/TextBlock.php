<?php

namespace App\Documents\Blocks\Types;

use App\Documents\Blocks\DocumentContext;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;

/**
 * Text section: an optional title and a rich-text body.
 */
final class TextBlock extends Block
{
    public const KEY = 'text';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('blocks.text.label');
    }

    public function schema(): BuilderBlock
    {
        return BuilderBlock::make(self::KEY)
            ->label($this->label())
            ->icon('heroicon-o-bars-3-bottom-left')
            ->schema([
                TextInput::make('heading')->label(__('blocks.fields.section_title'))->maxLength(150),
                RichEditor::make('body')->label(__('blocks.fields.text'))->required(),
                $this->newPageToggle(),
            ]);
    }

    public function resolve(array $data, DocumentContext $context): array
    {
        return [
            'heading' => $this->plain($data['heading'] ?? '', $context),
            'body' => $this->rich($data['body'] ?? '', $context),
        ];
    }
}
