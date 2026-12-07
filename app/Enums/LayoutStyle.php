<?php

namespace App\Enums;

/**
 * Starting point of a document layout (quote, proforma, invoice, credit note).
 * "Detailed" is the default style (used when no layout is chosen). "Free" is the open editor: elements placed on an A4 page, stored as a validated design.
 */
enum LayoutStyle: string
{
    // Stored values never change, only the labels do: "detailed" is the Default style, the three
    // others are numbered variants.
    case Detailed = 'detailed';
    case Classic = 'classic';
    case Modern = 'modern';
    case Minimal = 'minimal';
    case Free = 'free';

    public function getLabel(): string
    {
        return __('layouts.styles.'.$this->value);
    }
}
