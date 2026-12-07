<?php

namespace App\Pdf;

use App\Models\DunningDraft;
use App\Pdf\Concerns\BuildsLetterhead;
use App\Settings\IdentitySettings;
use App\Support\Locales;
use App\Templates\TemplateSource;
use Illuminate\Support\HtmlString;

/**
 * Formal notice: the body is the draft's text (editable), cleaned by
 * sanitizeHtml, in the shared text layout (pdf.text-document view).
 */
final class DunningLetterPdf
{
    use BuildsLetterhead;

    public function __construct(private readonly IdentitySettings $identity) {}

    public function render(DunningDraft $draft): string
    {
        // Written in the language of the invoice.
        return Locales::forDocuments(function () use ($draft): string {
            return app(DompdfRenderer::class)->render(view('pdf.text-document', $this->letterhead() + [
                'heading' => '',
                'isDraft' => false,
                'title' => __('client_documents.dunning.letter_title'),
                'issuedOn' => null,
                'body' => new HtmlString(TemplateSource::sanitizeHtml($draft->body)),
            ])->render());
        }, $draft->invoice->documentLocale());
    }

    public function filename(DunningDraft $draft): string
    {
        return "mise-en-demeure-{$draft->invoice->number}.pdf";
    }
}
