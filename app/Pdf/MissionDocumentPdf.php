<?php

namespace App\Pdf;

use App\Models\AcceptanceReport;
use App\Models\InterventionReport;
use App\Models\MissionSheet;
use App\Models\Template;
use App\Pdf\Concerns\BuildsLetterhead;
use App\Settings\IdentitySettings;
use App\Support\Locales;
use App\Templates\ContextBuilder;
use App\Templates\TemplateSource;
use Illuminate\Support\HtmlString;

/**
 * Acceptance report and intervention report: the kit's template is rendered (sandboxed
 * Twig) at PDF time, then cleaned by sanitizeHtml, like
 * contracts; shared text layout (pdf.text-document view).
 */
final class MissionDocumentPdf
{
    use BuildsLetterhead;

    public function __construct(
        private readonly IdentitySettings $identity,
        private readonly ContextBuilder $contexts,
    ) {}

    public function acceptanceReport(AcceptanceReport $report): string
    {
        // Written in the language of the invoice.
        return Locales::forDocuments(function () use ($report): string {
            return $this->render(__('client_documents.mission.acceptance_report'),
                Template::forKey('pv-reception', $report->mission->documentLocale())->render($this->contexts->forAcceptanceReport($report)));
        }, $report->mission->documentLocale());
    }

    public function interventionReport(InterventionReport $report): string
    {
        // Written in the language of the invoice.
        return Locales::forDocuments(function () use ($report): string {
            return $this->render(__('client_documents.mission.intervention_report'),
                Template::forKey('rapport-intervention', $report->mission->documentLocale())->render($this->contexts->forInterventionReport($report)));
        }, $report->mission->documentLocale());
    }

    public function missionSheet(MissionSheet $sheet): string
    {
        // Written in the language of the client.
        return Locales::forDocuments(function () use ($sheet): string {
            return $this->render(__('client_documents.mission.'.$sheet->kind->value.'_sheet'),
                Template::forKey($sheet->kind->templateKey(), $sheet->mission->documentLocale())->render($this->contexts->forMissionSheet($sheet)));
        }, $sheet->mission->documentLocale());
    }

    public function filename(string $kind, int $id): string
    {
        return "{$kind}-{$id}.pdf";
    }

    private function render(string $title, string $body): string
    {
        return app(DompdfRenderer::class)->render(view('pdf.text-document', $this->letterhead() + [
            'heading' => '',
            'isDraft' => false,
            'title' => $title,
            'issuedOn' => null,
            'body' => new HtmlString(TemplateSource::sanitizeHtml($body)),
        ])->render());
    }
}
