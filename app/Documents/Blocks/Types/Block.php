<?php

namespace App\Documents\Blocks\Types;

use App\Documents\Blocks\BlockType;
use App\Documents\Blocks\DocumentContext;
use Filament\Forms\Components\Toggle;
use Illuminate\Support\HtmlString;

/**
 * Block base: view by convention and formatting helpers for entered texts.
 */
abstract class Block implements BlockType
{
    public function view(array $data, DocumentContext $context): string
    {
        return 'documents.blocks.'.$this->key();
    }

    protected function newPageToggle(): Toggle
    {
        return Toggle::make('new_page')->label(__('blocks.fields.new_page'))->default(false);
    }

    /**
     * Entered plain text (title, label): rendered, escaped, ready for the view.
     */
    protected function plain(mixed $source, DocumentContext $context): HtmlString
    {
        return new HtmlString($context->plain($source));
    }

    /**
     * Entered rich text: rendered and sanitized, ready for the view.
     */
    protected function rich(mixed $source, DocumentContext $context): HtmlString
    {
        return new HtmlString($context->rich($source));
    }

    /**
     * Rows of a repeated field, reduced to arrays.
     *
     * @return list<array<string, mixed>>
     */
    protected function rows(mixed $rows): array
    {
        return array_values(array_filter(is_array($rows) ? $rows : [], 'is_array'));
    }
}
