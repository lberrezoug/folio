<?php

use App\Actions\Templates\SaveTemplate;
use App\Models\Template;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The delivery note and closing sheet kit texts now use the variables livraison.* and cloture.*. Only a template still at
     * version 1 (never modified) is replaced; the history keeps the old text.
     */
    public function up(): void
    {
        foreach (['fr', 'en'] as $locale) {
            foreach (['note-livraison', 'cloture-mission'] as $key) {
                $this->refresh($key, $locale);
            }
        }
    }

    private function refresh(string $key, string $locale): void
    {
        $file = resource_path('templates/kit/'.$locale.'/'.$key.'.twig');
        $template = Template::query()->where('key', $key)->where('locale', $locale)->first();

        if ($template === null || $template->version !== 1 || ! is_file($file)) {
            return;
        }

        app(SaveTemplate::class)->handle($template, [
            'name' => $template->name,
            'subject' => $template->subject,
            'body' => rtrim((string) file_get_contents($file)),
            'is_active' => $template->is_active,
        ]);
    }

    public function down(): void
    {
        // Nothing: previous versions stay in the history and can be restored from the interface.
    }
};
