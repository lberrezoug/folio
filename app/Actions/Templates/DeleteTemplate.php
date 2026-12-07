<?php

namespace App\Actions\Templates;

use App\Models\Document;
use App\Models\Template;
use Illuminate\Support\Facades\DB;

/**
 * Permanently deletes a template and its history. A template a document was made from is
 * kept: the document still refers to it (it can be deactivated instead).
 */
final class DeleteTemplate
{
    public function handle(Template $template): bool
    {
        return DB::transaction(function () use ($template): bool {
            Template::query()->whereKey($template->getKey())->lockForUpdate()->first();

            if (Document::query()->where('template_id', $template->getKey())->exists()) {
                return false;
            }

            return (bool) $template->delete();
        });
    }
}
