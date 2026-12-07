<?php

namespace App\Pdf;

use App\Models\TemplateVersion;
use App\Pdf\Concerns\BuildsLetterhead;
use App\Settings\IdentitySettings;
use App\Support\Locales;
use App\Templates\ContextBuilder;
use App\Templates\TemplateRenderer;
use App\Templates\TemplateSource;
use Illuminate\Support\HtmlString;

/**
 * PDF of the general terms of service, in the frozen version of a
 * quote. The body is rendered by Twig (sandbox) then cleaned by
 * TemplateSource::sanitizeHtml: it is the only place where HTML coming from a
 * template is displayed unescaped, hence the HtmlString.
 */
final class TermsPdf
{
    use BuildsLetterhead;

    public function __construct(
        private readonly IdentitySettings $identity,
        private readonly TemplateRenderer $renderer,
        private readonly ContextBuilder $contexts,
    ) {}

    public function render(TemplateVersion $version): string
    {
        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($version): string {
            return app(DompdfRenderer::class)->render($this->html($version));
        }, $version->template->locale);
    }

    public function html(TemplateVersion $version): string
    {
        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($version): string {
            $rendered = $this->renderer->render(TemplateSource::normalize($version->body), $this->contexts->forSettings());

            return view('pdf.terms', $this->letterhead() + [
                'heading' => __('client_documents.terms.heading', ['version' => $version->version]),
                'isDraft' => false,
                'body' => new HtmlString(TemplateSource::sanitizeHtml($rendered)),
            ])->render();
        }, $version->template->locale);
    }

    public function filename(TemplateVersion $version): string
    {
        return "CGP-v{$version->version}.pdf";
    }
}
