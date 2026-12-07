<?php

namespace App\Filament\Support;

use App\Models\Document;

/**
 * Data of the PDF preview view (`filament.documents.preview`).
 */
final class DocumentPreview
{
    /**
     * @return array{url: string, autosave: bool, assetVersion: string}
     */
    public static function data(?Document $document, bool $autosave): array
    {
        $script = public_path('js/document-preview.js');

        return [
            'url' => $document !== null ? route('filament.app.documents.preview', ['document' => $document]) : '',
            'autosave' => $autosave,
            // Changes with the file: a browser does not keep an old viewer.
            'assetVersion' => is_file($script) ? (string) filemtime($script) : '0',
        ];
    }
}
