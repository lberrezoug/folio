<?php

namespace App\Support\Layouts\Free;

/**
 * Kinds of element the free layout editor can place on the page.
 */
enum FreeElementType: string
{
    case Text = 'text';
    case Field = 'field';
    case Logo = 'logo';
    case Stamp = 'stamp';
    case Line = 'line';
    case Rectangle = 'rectangle';
    case Table = 'table';
    case Totals = 'totals';

    /** Elements of which a design holds exactly one. */
    public function isUnique(): bool
    {
        return $this === self::Table || $this === self::Totals;
    }

    /**
     * Keys allowed on top of the box and the style.
     *
     * @return list<string>
     */
    public function extraKeys(): array
    {
        return match ($this) {
            self::Text => ['text'],
            self::Field => ['field'],
            self::Table => ['line_numbers'],
            default => [],
        };
    }
}
