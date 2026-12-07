<?php

use App\Actions\Templates\SaveTemplate;
use App\Models\Template;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The kit texts linked to missions now use the variables
     * pv.*, rapport.* and avancement.*. Only a template still at
     * version 1 (never modified) is replaced; the history keeps the old text.
     */
    private const KEYS = ['avancement-hebdo', 'pv-reception', 'rapport-intervention'];

    public function up(): void
    {
        /** @var list<array{key: string, type: string, name: string, subject: string|null, file: string}> $manifest */
        $manifest = require resource_path('templates/kit/fr/manifest.php');

        foreach ($manifest as $entry) {
            if (! in_array($entry['key'], self::KEYS, true)) {
                continue;
            }

            $template = Template::query()->where('key', $entry['key'])->first();

            if ($template === null || $template->version !== 1) {
                continue;
            }

            app(SaveTemplate::class)->handle($template, [
                'name' => $template->name,
                'subject' => $entry['subject'],
                'body' => rtrim((string) file_get_contents(resource_path('templates/kit/fr/'.$entry['file']))),
                'is_active' => $template->is_active,
            ]);
        }
    }

    public function down(): void
    {
        // Nothing: previous versions stay in the history and can be restored from the interface.
    }
};
