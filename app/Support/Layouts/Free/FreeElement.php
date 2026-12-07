<?php

namespace App\Support\Layouts\Free;

/**
 * One element placed on the page. Positions and sizes are millimetres from the top left
 * corner of the A4 sheet.
 */
final readonly class FreeElement
{
    public function __construct(
        public string $id,
        public FreeElementType $type,
        public float $x,
        public float $y,
        public float $w,
        public float $h,
        public FreeStyle $style = new FreeStyle,
        /** Text elements only; shown as plain text. */
        public ?string $text = null,
        /** Field elements only. */
        public ?FreeField $field = null,
        /** Table elements only. */
        public bool $lineNumbers = true,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'id' => $this->id,
            'type' => $this->type->value,
            'x' => $this->x,
            'y' => $this->y,
            'w' => $this->w,
            'h' => $this->h,
            'style' => $this->style->toArray(),
        ];

        return match ($this->type) {
            FreeElementType::Text => $data + ['text' => (string) $this->text],
            FreeElementType::Field => $data + ['field' => $this->field?->value],
            FreeElementType::Table => $data + ['line_numbers' => $this->lineNumbers],
            default => $data,
        };
    }
}
