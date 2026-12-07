<?php

namespace App\Actions\Documents;

use App\Documents\Blocks\BlockList;
use App\Documents\DocumentRenderer;
use App\Enums\DocumentStatus;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\TemplateRenderException;
use App\Models\Document;
use App\Support\DocumentNumberer;
use Illuminate\Support\Facades\DB;

/**
 * Saves a document's draft: title and blocks. The blocks must render
 * (known types, texts that compile); remaining `[...]` fields are allowed in a draft.
 */
final class SaveDocumentDraft
{
    public function __construct(private readonly DocumentRenderer $renderer) {}

    /**
     * @param  array<string, mixed>  $data  title, blocks
     *
     * @throws TemplateRenderException
     * @throws LockedDocumentException
     */
    public function handle(Document $document, array $data): Document
    {
        if ($document->status !== DocumentStatus::Draft) {
            throw LockedDocumentException::locked($document->label(), feminine: true);
        }

        $blocks = BlockList::normalize($data['blocks'] ?? null);
        $this->renderer->assertRenders($blocks);

        $title = is_string($data['title'] ?? null) && $data['title'] !== '' ? $data['title'] : $document->title;

        DB::transaction(function () use ($document, $title, $blocks): void {
            // The status is re-read under lock: another tab may have finalized the document in the meantime.
            $current = Document::query()->lockForUpdate()->findOrFail($document->id);

            if ($current->status !== DocumentStatus::Draft) {
                throw LockedDocumentException::locked($current->label(), feminine: true);
            }

            $document->fill(['title' => $title, 'blocks' => $blocks])->save();
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);

        return $document;
    }
}
