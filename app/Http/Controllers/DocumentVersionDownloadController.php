<?php

namespace App\Http\Controllers;

use App\Exceptions\DocumentException;
use App\Http\Controllers\Concerns\RequiresConfiguredMfa;
use App\Models\DocumentVersion;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Download of the PDF of a finalized version, after checking its fingerprint.
 */
class DocumentVersionDownloadController extends Controller
{
    use RequiresConfiguredMfa;

    public function __invoke(DocumentVersion $version): Response
    {
        $this->requireConfiguredMfa();
        Gate::authorize('view', $version);

        try {
            $bytes = $version->readPdf();
        } catch (DocumentException $e) {
            abort($e->getCode() === 404 ? 404 : 409, $e->getMessage());
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$version->filename().'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
