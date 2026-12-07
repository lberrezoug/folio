<?php

namespace App\Support\Layouts\Free;

use App\Enums\PdfFont;

/**
 * Look of one element. Every value comes from a closed list or a bounded number; colors are
 * #rrggbb or "accent" (the primary color of the identity). Nothing here is free CSS.
 */
final readonly class FreeStyle
{
    public const ALIGNMENTS = ['left', 'center', 'right'];

    public const MIN_SIZE = 5.0;

    public const MAX_SIZE = 72.0;

    public const MAX_BORDER = 2.0;

    public const MIN_LINE_HEIGHT = 0.8;

    public const MAX_LINE_HEIGHT = 3.0;

    public function __construct(
        /** Null = body font of the document settings. */
        public ?PdfFont $font = null,
        /** Points. */
        public float $size = 10.0,
        public bool $bold = false,
        public bool $italic = false,
        public string $align = 'left',
        /** Null = default text color. */
        public ?string $color = null,
        public ?string $fill = null,
        public ?string $borderColor = null,
        /** Millimetres; 0 = no border. */
        public float $borderWidth = 0.0,
        /** Multiplier of the font size. */
        public float $lineHeight = 1.2,
    ) {}

    /**
     * @return array<string, string|float|bool|null>
     */
    public function toArray(): array
    {
        return [
            'font' => $this->font?->value,
            'size' => $this->size,
            'bold' => $this->bold,
            'italic' => $this->italic,
            'align' => $this->align,
            'color' => $this->color,
            'fill' => $this->fill,
            'border_color' => $this->borderColor,
            'border_width' => $this->borderWidth,
            'line_height' => $this->lineHeight,
        ];
    }
}
