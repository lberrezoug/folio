<?php

namespace App\Actions\Templates;

use App\Models\Template;
use App\Models\TemplateVersion;
use App\Models\User;

/**
 * Restoring a version copies it as a new version: history is
 * never rewritten.
 */
final class RestoreTemplateVersion
{
    public function __construct(private readonly SaveTemplate $save) {}

    public function handle(Template $template, TemplateVersion $version, ?User $by = null): Template
    {
        return $this->save->handle($template, [
            'name' => $template->name,
            'subject' => $version->subject,
            'body' => $version->body,
            'blocks' => $version->blocks,
            'is_active' => $template->is_active,
        ], $by);
    }
}
