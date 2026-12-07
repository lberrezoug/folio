<?php

namespace App\Documents\Blocks;

use App\Documents\Brand\BrandKit;

/**
 * Everything a block needs to resolve itself: Twig variables, brand kit, frozen or
 * current pricing, render mode and the text service (which counts the fields to fill in).
 */
final readonly class DocumentContext
{
    /**
     * @param  array<string, array<string, string>>  $twig
     */
    public function __construct(
        public array $twig,
        public BrandKit $brand,
        public ?PricingSnapshot $pricing,
        public RenderMode $mode,
        public BlockText $text,
    ) {}

    public function plain(mixed $source): string
    {
        return $this->text->plain(is_string($source) ? $source : '', $this->twig, $this->mode);
    }

    public function rich(mixed $source): string
    {
        return $this->text->rich(is_string($source) ? $source : '', $this->twig, $this->mode);
    }
}
