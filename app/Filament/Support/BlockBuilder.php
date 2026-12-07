<?php

namespace App\Filament\Support;

use App\Documents\Blocks\BlockRegistry;
use App\Documents\Blocks\BlockType;
use Filament\Forms\Components\Builder;

/**
 * Block editor shared by brochure templates and documents: add, remove,
 * reorder and edit the blocks of the catalog.
 */
final class BlockBuilder
{
    public static function make(string $name = 'blocks'): Builder
    {
        return Builder::make($name)
            ->label(__('common.document_blocks'))
            ->blocks(array_map(
                fn (BlockType $block): Builder\Block => $block->schema(),
                app(BlockRegistry::class)->all(),
            ))
            ->addActionLabel(__('common.add_block'))
            ->collapsible()
            ->cloneable()
            ->blockNumbers(false)
            ->minItems(1);
    }
}
