<?php

namespace App\Documents\Blocks;

use App\Documents\Blocks\Types\AboutBlock;
use App\Documents\Blocks\Types\CalloutBlock;
use App\Documents\Blocks\Types\CoverBlock;
use App\Documents\Blocks\Types\KeyFiguresBlock;
use App\Documents\Blocks\Types\MilestonesBlock;
use App\Documents\Blocks\Types\PhasesBlock;
use App\Documents\Blocks\Types\PricingBlock;
use App\Documents\Blocks\Types\SignaturesBlock;
use App\Documents\Blocks\Types\TextBlock;
use InvalidArgumentException;

/**
 * Catalog of available blocks, in the order offered for editing.
 */
final class BlockRegistry
{
    /** @var list<class-string<BlockType>> */
    private const TYPES = [
        CoverBlock::class,
        TextBlock::class,
        CalloutBlock::class,
        KeyFiguresBlock::class,
        PhasesBlock::class,
        MilestonesBlock::class,
        AboutBlock::class,
        PricingBlock::class,
        SignaturesBlock::class,
    ];

    /** @var array<string, BlockType>|null */
    private ?array $blocks = null;

    public function has(string $key): bool
    {
        return isset($this->indexed()[$key]);
    }

    public function get(string $key): BlockType
    {
        return $this->indexed()[$key] ?? throw new InvalidArgumentException("Type de bloc inconnu : {$key}");
    }

    /**
     * @return list<BlockType>
     */
    public function all(): array
    {
        return array_values($this->indexed());
    }

    /**
     * @return array<string, BlockType>
     */
    private function indexed(): array
    {
        if ($this->blocks === null) {
            $this->blocks = [];

            foreach (self::TYPES as $class) {
                $block = app($class);
                $this->blocks[$block->key()] = $block;
            }
        }

        return $this->blocks;
    }
}
