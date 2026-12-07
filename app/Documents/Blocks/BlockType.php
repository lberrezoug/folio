<?php

namespace App\Documents\Blocks;

use Filament\Forms\Components\Builder\Block;

/**
 * A block type: its edit form, and the preparation of the variables of its Blade view.
 * The view is written by us; entered texts arrive there already passed through DocumentContext
 * (sandboxed Twig, then sanitizing), as HtmlString.
 */
interface BlockType
{
    public function key(): string;

    public function label(): string;

    public function schema(): Block;

    /**
     * @param  array<string, mixed>  $data
     */
    public function view(array $data, DocumentContext $context): string;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function resolve(array $data, DocumentContext $context): array;
}
