<?php

namespace App\Pdf;

use App\Models\ProcessingActivity;
use App\Pdf\Concerns\BuildsLetterhead;
use App\Settings\IdentitySettings;
use App\Support\Locales;
use Carbon\CarbonImmutable;

/**
 * Register of processing activities (law 18-07) as a PDF, to attach to the ANPDP declaration
 * or to present on request. Values escaped by the view.
 */
final class ProcessingRegisterPdf
{
    use BuildsLetterhead;

    public function __construct(private readonly IdentitySettings $identity) {}

    public function render(): string
    {
        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function (): string {
            return app(DompdfRenderer::class)->render($this->html());
        });
    }

    public function html(): string
    {
        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function (): string {
            return view('pdf.processing-register', $this->letterhead() + [
                'isDraft' => false,
                'controller' => $this->holderName(),
                'date' => CarbonImmutable::today()->format('d/m/Y'),
                'activities' => ProcessingActivity::query()->orderBy('id')->get()->map(fn (ProcessingActivity $activity): array => [
                    'name' => $activity->name,
                    'rows' => [
                        'Finalité' => $activity->purpose,
                        'Base légale' => $activity->legal_basis,
                        'Personnes concernées' => $activity->data_subjects,
                        'Catégories de données' => $activity->data_categories,
                        'Destinataires et sous-traitants' => $activity->recipients,
                        'Durée de conservation' => $activity->retention,
                        'Mesures de sécurité' => $activity->security_measures ?? '—',
                        'Transferts hors d\'Algérie' => $activity->transfers ?? '—',
                    ],
                ])->all(),
            ])->render();
        });
    }

    public function filename(): string
    {
        return 'registre-des-traitements.pdf';
    }
}
