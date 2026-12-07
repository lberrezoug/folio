<?php

namespace App\Enums;

/**
 * Kinds of documents that use a layout; each one has its own default.
 */
enum LayoutDocumentType: string
{
    case Quote = 'quote';
    case Proforma = 'proforma';
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';

    public function getLabel(): string
    {
        return __('layouts.types.'.$this->value);
    }

    /**
     * @return array<string, string> value => label, for form fields
     */
    public static function options(): array
    {
        return array_combine(
            array_map(fn (self $type): string => $type->value, self::cases()),
            array_map(fn (self $type): string => $type->getLabel(), self::cases()),
        );
    }
}
