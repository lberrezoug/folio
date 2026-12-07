<?php

use App\Actions\Documents\FinalizeDocument;
use App\Actions\Documents\SaveDocumentDraft;
use App\Support\Data\DemoProposal;
use Illuminate\Support\Facades\Storage;

it('provides a sample proposal ready to finalise, of 5 to 8 pages', function () {
    Storage::fake('local');
    $document = proposalReadyDocument();
    app(SaveDocumentDraft::class)->handle($document, ['title' => DemoProposal::title(), 'blocks' => DemoProposal::blocks()]);

    $version = app(FinalizeDocument::class)->handle($document->refresh());

    expect($version->page_count)->toBeGreaterThanOrEqual(5)->toBeLessThanOrEqual(8)
        ->and($version->pdf_size)->toBeLessThan(400 * 1024);
});
