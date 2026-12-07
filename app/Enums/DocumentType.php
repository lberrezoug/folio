<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DocumentType: string implements HasLabel
{
    case Proposal = 'proposal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Proposal => __('enums.document_type.proposal'),
        };
    }

    /**
     * Label with article, for messages ("La proposition ... est verrouillee").
     */
    public function withArticle(): string
    {
        return match ($this) {
            self::Proposal => __('enums.document_type.proposal_with_article'),
        };
    }

    /**
     * Prefix of the PDF file name.
     */
    public function filePrefix(): string
    {
        return match ($this) {
            self::Proposal => 'Proposition',
        };
    }
}
