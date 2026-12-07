<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TemplateType: string implements HasLabel
{
    case Email = 'email';
    case Document = 'document';
    case Brochure = 'brochure';

    public function getLabel(): string
    {
        return match ($this) {
            self::Email => __('enums.template_type.email'),
            self::Document => __('enums.template_type.document'),
            self::Brochure => __('enums.template_type.brochure'),
        };
    }
}
