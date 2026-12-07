<?php

namespace App\Filament\Resources\DocumentLayouts\Concerns;

use App\Enums\LayoutDocumentType;
use App\Enums\LayoutStyle;
use App\Models\DocumentLayout;
use App\Support\Layouts\Free\FreeDesign;
use App\Support\Layouts\Free\FreeDesignAudit;
use App\Support\Layouts\Free\FreeIssue;
use App\Support\Layouts\LayoutOptions;
use App\Support\Layouts\LayoutPreview;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Shared by the create and edit pages: live preview and saving of a layout with its
 * default document types.
 */
trait EditsDocumentLayout
{
    /**
     * Called by the preview viewer after a pause in the input. Nothing is saved: the
     * current choices are only handed to the preview route.
     */
    public function autosave(): void
    {
        Gate::authorize('viewAny', DocumentLayout::class);

        $state = $this->form->getRawState();
        app(LayoutPreview::class)->remember((int) auth()->id(), $state);

        $this->dispatch('document-saved');
        $this->dispatch('free-design-issues', issues: array_map(fn (FreeIssue $issue): array => $issue->toArray(), $this->freeIssues($state)));
    }

    /**
     * Guard rails of the free editor for the current state of the form (nothing for another
     * style or for a design the server refuses anyway).
     *
     * @param  array<array-key, mixed>  $state
     * @return list<FreeIssue>
     */
    protected function freeIssues(array $state): array
    {
        $style = $state['base_style'] ?? null;
        $design = (string) ($style instanceof LayoutStyle ? $style->value : $style) === LayoutStyle::Free->value ? FreeDesign::tryFrom($state['free_design'] ?? null) : null;

        if ($design === null) {
            return [];
        }

        return app(FreeDesignAudit::class)->issues($design, LayoutOptions::fromArray(is_array($state['options'] ?? null) ? $state['options'] : [])->bodyFont);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function saveLayout(DocumentLayout $layout, array $data): DocumentLayout
    {
        $types = array_values(array_filter(array_map(
            fn (mixed $value): ?LayoutDocumentType => is_string($value) ? LayoutDocumentType::tryFrom($value) : null,
            is_array($data['default_for'] ?? null) ? $data['default_for'] : [],
        )));

        $saved = DB::transaction(function () use ($layout, $data, $types): DocumentLayout {
            $layout->fill([
                'name' => $data['name'],
                'base_style' => $data['base_style'],
                'options' => LayoutOptions::fromArray(is_array($data['options'] ?? null) ? $data['options'] : [])->toArray(),
            ]);

            // Only the free style keeps a design; the cast refuses an invalid one.
            if ($data['base_style'] === LayoutStyle::Free->value) {
                $layout->free_design = FreeDesign::from($data['free_design'] ?? null);
            }

            $layout->save();
            $layout->syncDefaults($types);

            return $layout;
        });

        $this->notifyFreeIssues($saved);

        return $saved;
    }

    /**
     * After a save: what the guard rails found on the saved design, as one notification.
     */
    protected function notifyFreeIssues(DocumentLayout $layout): void
    {
        $design = $layout->base_style === LayoutStyle::Free ? $layout->freeDesign() : null;

        if ($design === null) {
            return;
        }

        $issues = app(FreeDesignAudit::class)->issues($design, $layout->layoutOptions()->bodyFont);

        if ($issues === []) {
            return;
        }

        Notification::make()
            ->warning()
            ->title(trans_choice('layouts.free.editor.issues_title', count($issues), ['count' => count($issues)]))
            ->body(implode("\n", array_map(fn (FreeIssue $issue): string => '- '.$issue->message(), array_slice($issues, 0, 6))))
            ->persistent()
            ->send();
    }
}
