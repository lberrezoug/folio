<?php

namespace App\Actions\Documents;

use App\Documents\Blocks\BlockList;
use App\Documents\Blocks\RenderMode;
use App\Documents\DocumentRenderer;
use App\Enums\DocumentStatus;
use App\Exceptions\DocumentException;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\TemplateRenderException;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Support\DocumentNumberer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Finaliser": renders the final PDF, stores it on the private disk and freezes everything in a
 * new version (blocks, pricing, SHA-256 hash of the file). The document is locked.
 *
 * Refused while `[...]` fields remain to be filled in, or if the linked quote is not issued.
 */
final class FinalizeDocument
{
    public function __construct(private readonly DocumentRenderer $renderer) {}

    /**
     * @throws DocumentException
     * @throws LockedDocumentException
     * @throws TemplateRenderException
     */
    public function handle(Document $document, ?User $by = null): DocumentVersion
    {
        $document->refresh();
        $this->assertDraft($document);

        if ($document->quote !== null && $document->quote->number === null) {
            throw DocumentException::quoteNotIssued();
        }

        $blocks = BlockList::normalize($document->blocks);
        $rendered = $this->renderer->render($document, $blocks, RenderMode::Final);

        if ($rendered->manualFields > 0) {
            throw DocumentException::manualFieldsLeft($rendered->manualFields);
        }

        $bytes = $rendered->pdf->bytes;
        $path = "documents/{$document->id}/".Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $bytes);

        try {
            return DB::transaction(function () use ($document, $blocks, $rendered, $bytes, $path, $by): DocumentVersion {
                $locked = Document::query()->lockForUpdate()->findOrFail($document->id);
                $this->assertDraft($locked);

                // The draft changed between rendering and the lock: this PDF is no longer the right one.
                if (BlockList::normalize($locked->blocks) != $blocks || $locked->title !== $document->title) {
                    throw LockedDocumentException::invalidTransition($locked->label(), __('actions.states.unchanged_during_finalization'));
                }

                $version = new DocumentVersion([
                    'version' => (int) $locked->versions()->reorder()->max('version') + 1,
                    'blocks' => $blocks,
                    'pricing' => $rendered->pricing?->toArray(),
                    'pdf_path' => $path,
                    'pdf_sha256' => hash('sha256', $bytes),
                    'pdf_size' => strlen($bytes),
                    'page_count' => $rendered->pdf->pageCount,
                    'engine' => $rendered->pdf->engine,
                    'finalized_at' => now(),
                    'finalized_by' => $by?->id,
                ]);
                $locked->versions()->save($version);

                $locked->forceFill(['status' => DocumentStatus::Finalized, 'locale' => $locked->documentLocale()])->save();
                $document->refresh();

                return $version;
            }, DocumentNumberer::TRANSACTION_ATTEMPTS);
        } catch (Throwable $e) {
            // No version references this file: it must not remain on disk.
            Storage::disk('local')->delete($path);

            throw $e;
        }
    }

    private function assertDraft(Document $document): void
    {
        if ($document->status !== DocumentStatus::Draft) {
            throw LockedDocumentException::invalidTransition($document->label(), __('actions.states.in_draft'));
        }
    }
}
