<?php

namespace App\Http\Controllers;

use App\Documents\Blocks\RenderMode;
use App\Documents\DocumentRenderer;
use App\Enums\DocumentStatus;
use App\Exceptions\DocumentException;
use App\Exceptions\TemplateRenderException;
use App\Http\Controllers\Concerns\RequiresConfiguredMfa;
use App\Models\Document;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

/**
 * Preview PDF of a document, rendered by the real engine.
 *
 * Draft: the saved draft, `[...]` fields highlighted, with their count in
 * the X-Manual-Fields header. Finalized document: exactly the file of the last version,
 * after checking its fingerprint.
 */
class DocumentPreviewController extends Controller
{
    use RequiresConfiguredMfa;

    private const CACHE_SECONDS = 600;

    public function __invoke(Document $document, DocumentRenderer $renderer): Response
    {
        $this->requireConfiguredMfa();
        Gate::authorize('view', $document);

        return $document->status === DocumentStatus::Draft
            ? $this->draft($document, $renderer)
            : $this->finalized($document);
    }

    private function draft(Document $document, DocumentRenderer $renderer): Response
    {
        try {
            // A single cache entry per document: it is replaced as soon as the draft, the
            // data or the branding change (fingerprint), instead of accumulating.
            $fingerprint = $renderer->fingerprint($document, $document->blocks);
            $key = 'document-preview:'.$document->id;
            $preview = Cache::get($key);

            if (! is_array($preview) || ($preview['fingerprint'] ?? null) !== $fingerprint) {
                $rendered = $renderer->render($document, $document->blocks, RenderMode::Preview);
                $preview = [
                    'fingerprint' => $fingerprint,
                    'bytes' => base64_encode($rendered->pdf->bytes),
                    'manual' => $rendered->manualFields,
                ];
                Cache::put($key, $preview, self::CACHE_SECONDS);
            }
        } catch (TemplateRenderException $e) {
            return response('', 422, self::headers() + ['X-Preview-Error' => rawurlencode($e->getMessage())]);
        }

        return response((string) base64_decode($preview['bytes'], true), 200, self::headers() + [
            'Content-Type' => 'application/pdf',
            'X-Manual-Fields' => (string) $preview['manual'],
        ]);
    }

    private function finalized(Document $document): Response
    {
        $version = $document->latestVersion();
        abort_if($version === null, 404);

        try {
            // The file must be the one that was finalized, to the byte.
            $bytes = $version->readPdf();
        } catch (DocumentException $e) {
            abort($e->getCode() === 404 ? 404 : 409, $e->getMessage());
        }

        return response($bytes, 200, self::headers() + [
            'Content-Type' => 'application/pdf',
            'X-Manual-Fields' => '0',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private static function headers(): array
    {
        return [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}
