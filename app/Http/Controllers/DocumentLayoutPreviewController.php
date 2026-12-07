<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RequiresConfiguredMfa;
use App\Models\DocumentLayout;
use App\Support\Layouts\LayoutPreview;
use App\Support\Layouts\SampleDocument;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * PDF preview of the layout being edited, on a fictitious document, rendered by the real
 * engine. The choices come from the editor of the same user (LayoutPreview).
 */
class DocumentLayoutPreviewController extends Controller
{
    use RequiresConfiguredMfa;

    public function __invoke(LayoutPreview $preview, SampleDocument $sample): Response
    {
        $user = $this->requireConfiguredMfa();
        Gate::authorize('viewAny', DocumentLayout::class);

        $choices = $preview->recall($user->id);

        return response($sample->pdf($choices['type'], $choices['locale'], $choices['layout']), 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
