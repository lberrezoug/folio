<?php

use App\Actions\Templates\SaveTemplate;
use App\Enums\TemplateType;
use App\Models\Template;
use Illuminate\Database\Migrations\Migration;

/**
 * The kit's commercial proposal becomes a block-based brochure, if it has not been
 * modified since the import (version 1). An edited template is left as is.
 */
return new class extends Migration
{
    private const KEY = 'proposition-commerciale';

    public function up(): void
    {
        $template = Template::query()->where('key', self::KEY)->first();

        if ($template === null || $template->version !== 1 || $template->type !== TemplateType::Document) {
            return;
        }

        $template->forceFill(['type' => TemplateType::Brochure])->save();

        app(SaveTemplate::class)->handle($template, [
            'name' => $template->name,
            'subject' => null,
            'body' => '',
            'blocks' => require resource_path('templates/kit/fr/proposition-commerciale.blocks.php'),
            'is_active' => $template->is_active,
        ]);
    }

    public function down(): void
    {
        // No way back: version 1 stays in the template's history.
    }
};
