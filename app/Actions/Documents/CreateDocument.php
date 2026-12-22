<?php

namespace App\Actions\Documents;

use App\Documents\Blocks\BlockList;
use App\Enums\DocumentType;
use App\Enums\SalesDocumentType;
use App\Enums\TemplateType;
use App\Exceptions\DocumentException;
use App\Models\Document;
use App\Models\SalesDocument;
use App\Models\Template;

/**
 * "Generate" action: creates the draft of a proposal from a quote and a brochure template.
 *
 * The template blocks are copied as is. The variables ({{ devis.numero }}...) stay in
 * the draft and are replaced at each render: if the quote changes before finalization,
 * the proposal follows.
 */
final class CreateDocument
{
    public function handle(SalesDocument $quote, Template $template, ?string $title = null): Document
    {
        if ($quote->type !== SalesDocumentType::Quote) {
            throw DocumentException::quoteRequired();
        }

        if ($quote->hasMissingPrice()) {
            throw DocumentException::missingPrice();
        }

        if ($template->type !== TemplateType::Brochure || ! $template->is_active) {
            throw DocumentException::brochureRequired();
        }

        return Document::query()->create([
            'type' => DocumentType::Proposal,
            'company_id' => $quote->company_id,
            'contact_id' => $quote->contact_id,
            'sales_document_id' => $quote->id,
            'template_id' => $template->id,
            'template_version' => $template->version,
            'title' => filled($title) ? $title : self::defaultTitle($quote),
            'blocks' => BlockList::normalize($template->blocks),
        ]);
    }

    public static function defaultTitle(SalesDocument $quote): string
    {
        return 'Proposition — '.$quote->subject;
    }
}
