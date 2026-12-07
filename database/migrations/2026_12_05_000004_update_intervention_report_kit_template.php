<?php

use App\Actions\Templates\SaveTemplate;
use App\Models\Template;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The intervention report kit text now prints the materials used (rapport.materiel). Only a template still at
     * version 1 (never modified) is replaced; the history keeps the old text.
     */
    public function up(): void
    {
        foreach (['fr', 'en'] as $locale) {
            $this->refresh('rapport-intervention', $locale);
        }
    }

    private function refresh(string $key, string $locale): void
    {
        $file = resource_path('templates/kit/'.$locale.'/'.$key.'.twig');
        /** @var list<array{key: string, subject: string|null}> $manifest */
        $manifest = require resource_path('templates/kit/'.$locale.'/manifest.php');
        $subject = collect($manifest)->firstWhere('key', $key)['subject'] ?? null;
        $template = Template::query()->where('key', $key)->where('locale', $locale)->first();

        if ($template === null || $template->version !== 1 || ! is_file($file)) {
            return;
        }

        app(SaveTemplate::class)->handle($template, [
            'name' => $template->name,
            'subject' => $subject,
            'body' => rtrim((string) file_get_contents($file)),
            'is_active' => $template->is_active,
        ]);
    }

    public function down(): void
    {
        // Nothing: previous versions stay in the history and can be restored from the interface.
    }
};
