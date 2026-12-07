<?php

namespace App\Filament\Resources\ProcessingActivities\Pages;

use App\Filament\Resources\ProcessingActivities\ProcessingActivityResource;
use App\Pdf\ProcessingRegisterPdf;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageProcessingActivities extends ManageRecords
{
    protected static string $resource = ProcessingActivityResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportPdf')->label(__('compliance.processing.export_pdf'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(function (): StreamedResponse {
                    $pdf = app(ProcessingRegisterPdf::class);
                    $content = $pdf->render();

                    return response()->streamDownload(function () use ($content): void {
                        echo $content;
                    }, $pdf->filename(), ['Content-Type' => 'application/pdf']);
                }),
            CreateAction::make(),
        ];
    }
}
