<?php

namespace App\Models\Concerns;

use App\Enums\LayoutDocumentType;
use App\Models\DocumentLayout;

/**
 * Layout of a client document: the one chosen on the document, else the default of its
 * type. It changes the presentation only, so it may still be chosen on a locked document.
 *
 * @property int|null $document_layout_id
 */
trait HasDocumentLayout
{
    abstract public function layoutType(): LayoutDocumentType;

    public function resolvedLayout(): ?DocumentLayout
    {
        $chosen = $this->document_layout_id === null ? null : DocumentLayout::query()->find($this->document_layout_id);

        return $chosen ?? DocumentLayout::defaultFor($this->layoutType());
    }

    /**
     * Is the pending change a layout choice and nothing else?
     */
    protected function changesLayoutOnly(): bool
    {
        return $this->isDirty('document_layout_id')
            && array_diff(array_keys($this->getDirty()), ['document_layout_id', 'updated_at']) === [];
    }
}
