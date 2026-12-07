<?php

namespace App\Actions\Templates;

use App\Documents\Blocks\BlockList;
use App\Documents\DocumentRenderer;
use App\Enums\TemplateType;
use App\Models\Template;
use App\Models\User;
use App\Support\DocumentNumberer;
use App\Templates\TemplateRenderer;
use App\Templates\TemplateSource;
use App\Templates\VariableCatalog;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Creation and modification of a template. A change of subject or body
 * creates a version; the body must compile with the catalog variables
 * before being saved.
 */
final class SaveTemplate
{
    public function __construct(
        private readonly TemplateRenderer $renderer,
        private readonly DocumentRenderer $documents,
    ) {}

    /**
     * @param  array<string, mixed>  $data  name, subject, body, is_active (+ key and type on creation)
     */
    public function handle(Template $template, array $data, ?User $by = null): Template
    {
        $type = $template->exists ? $template->type : $data['type'] ?? null;
        $brochure = $type === TemplateType::Brochure || $type === TemplateType::Brochure->value;

        // A brochure has no body: its content is the list of its blocks.
        $data['body'] = $brochure ? '' : (string) ($data['body'] ?? '');
        $data['blocks'] = $brochure ? BlockList::normalize($data['blocks'] ?? null) : null;

        $this->assertCompiles((string) ($data['subject'] ?? ''), $data['body'], $data['blocks']);

        DB::transaction(function () use ($template, $data, $by): void {
            if (! $template->exists) {
                $template->fill(Arr::only($data, ['key', 'type', 'name', 'subject', 'body', 'blocks', 'is_active', 'locale', 'activity']))->save();
                $this->snapshot($template, $by);

                return;
            }

            $current = Template::query()->lockForUpdate()->findOrFail($template->id);
            $changed = $current->subject !== ($data['subject'] ?? null)
                || $current->body !== $data['body']
                || ($data['blocks'] !== null && BlockList::normalize($current->blocks) != $data['blocks']);

            $current->fill(Arr::only($data, ['name', 'subject', 'body', 'blocks', 'is_active', 'activity']));

            if ($changed) {
                $current->version++;
            } else {
                // Nothing changed in substance: the saved block list stays as it is.
                $current->blocks = $current->getOriginal('blocks');
            }

            $current->save();

            if ($changed) {
                $this->snapshot($current, $by);
            }
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);

        return $template->refresh();
    }

    private function snapshot(Template $template, ?User $by): void
    {
        $template->versions()->create([
            'version' => $template->version,
            'subject' => $template->subject,
            'body' => $template->body,
            'blocks' => $template->blocks,
            'created_by' => $by?->id,
        ]);
    }

    /**
     * @param  list<mixed>|null  $blocks
     */
    private function assertCompiles(string $subject, string $body, ?array $blocks): void
    {
        if ($blocks !== null) {
            $this->documents->assertRenders($blocks);

            return;
        }

        $sample = VariableCatalog::sample();

        $this->renderer->render(TemplateSource::normalize($body), $sample);

        if ($subject !== '') {
            $this->renderer->render(TemplateSource::normalize($subject), $sample, html: false);
        }
    }
}
