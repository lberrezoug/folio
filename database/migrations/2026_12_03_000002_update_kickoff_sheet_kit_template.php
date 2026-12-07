<?php

use App\Actions\Templates\SaveTemplate;
use App\Models\Template;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The kick-off sheet kit text now uses the variables fiche.*. Only a template still at
     * version 1 (never modified) is replaced; the history keeps the old text.
     */
    public function up(): void
    {
        foreach (['fr', 'en'] as $locale) {
            $file = resource_path('templates/kit/'.$locale.'/fiche-lancement.twig');
            $template = Template::query()->where('key', 'fiche-lancement')->where('locale', $locale)->first();

            if ($template === null || $template->version !== 1 || ! is_file($file)) {
                continue;
            }

            app(SaveTemplate::class)->handle($template, [
                'name' => $template->name,
                'subject' => $template->subject,
                'body' => rtrim((string) file_get_contents($file)),
                'is_active' => $template->is_active,
            ]);
        }
    }

    public function down(): void
    {
        // Nothing: previous versions stay in the history and can be restored from the interface.
    }
};
