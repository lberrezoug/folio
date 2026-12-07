<?php

namespace App\Filament\Resources\Templates\Pages;

use App\Actions\Templates\SaveTemplate;
use App\Enums\TemplateType;
use App\Exceptions\TemplateRenderException;
use App\Filament\Resources\Templates\Actions;
use App\Filament\Resources\Templates\TemplateResource;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Models\Template;
use App\Templates\ContextBuilder;
use App\Templates\TemplateSource;
use App\Templates\VariableCatalog;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Livewire\Attributes\On;

class EditTemplate extends EditRecord
{
    protected static string $resource = TemplateResource::class;

    /** Preview HTML, already sanitized: displayed in an isolated iframe. */
    public ?string $previewHtml = null;

    public ?string $previewSubject = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label(__('templates.preview.label'))
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->modalHeading(__('templates.preview.heading'))
                // A brochure is previewed from a generated document, as PDF.
                ->visible(fn (): bool => $this->getRecord() instanceof Template && $this->getRecord()->type !== TemplateType::Brochure)
                ->modalSubmitActionLabel(__('templates.preview.submit'))
                ->schema([
                    Select::make('kind')->label(__('templates.preview.data'))
                        ->options([
                            'sample' => __('templates.preview.sample'),
                            'quote' => __('templates.preview.quote'),
                            'invoice' => __('templates.preview.invoice'),
                        ])
                        ->default('sample')
                        ->required()
                        ->live(),
                    Select::make('record')->label(__('templates.preview.document'))
                        ->options(fn (Get $get): array => self::documentOptions((string) $get('kind')))
                        ->searchable()
                        ->required(fn (Get $get): bool => $get('kind') !== 'sample')
                        ->visible(fn (Get $get): bool => $get('kind') !== 'sample'),
                ])
                ->action(function (array $data): void {
                    $this->preview((string) $data['kind'], isset($data['record']) ? (int) $data['record'] : null);
                }),
            Actions::delete()->successRedirectUrl(TemplateResource::getUrl()),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof Template) {
            throw new InvalidArgumentException('A template is expected.');
        }

        try {
            return app(SaveTemplate::class)->handle($record, $data, auth()->user());
        } catch (TemplateRenderException $e) {
            Notification::make()->danger()->title(__('templates.notifications.not_saved'))->body($e->getMessage())->send();

            throw new Halt;
        }
    }

    /**
     * After a restore (Versions tab), the form takes the restored body
     * back: otherwise "Sauvegarder" would re-save the old displayed text.
     */
    #[On('refreshForm')]
    public function refreshAfterRestore(): void
    {
        $this->getRecord()->refresh();
        $this->refreshFormData(['name', 'subject', 'body', 'blocks', 'is_active']);
    }

    private function preview(string $kind, ?int $recordId): void
    {
        $this->previewHtml = $this->previewSubject = null;

        $state = $this->form->getState();
        $template = new Template(['body' => (string) $state['body'], 'subject' => $state['subject'] ?? null]);

        try {
            $context = match ($kind) {
                'quote' => app(ContextBuilder::class)->forSalesDocument(SalesDocument::query()->findOrFail($recordId)),
                'invoice' => app(ContextBuilder::class)->forInvoice(Invoice::query()->findOrFail($recordId)),
                default => VariableCatalog::sample(),
            };

            $this->previewHtml = TemplateSource::sanitizeHtml($template->render($context));
            $this->previewSubject = $template->subject !== null && $template->subject !== ''
                ? $template->renderSubject($context)
                : null;

            // The preview is below the form: without scrolling, it looks like nothing happened.
            $this->js("document.getElementById('template-preview')?.scrollIntoView({ behavior: 'smooth' })");
        } catch (TemplateRenderException $e) {
            Notification::make()->danger()->title(__('templates.notifications.preview_failed'))->body($e->getMessage())->send();
        }
    }

    /**
     * @return array<int, string>
     */
    private static function documentOptions(string $kind): array
    {
        return match ($kind) {
            'quote' => SalesDocument::query()->latest('id')->limit(50)->get()
                ->mapWithKeys(fn (SalesDocument $d): array => [$d->id => $d->label().' — '.$d->subject])->all(),
            'invoice' => Invoice::query()->latest('id')->limit(50)->get()
                ->mapWithKeys(fn (Invoice $i): array => [$i->id => $i->label().' — '.$i->subject])->all(),
            default => [],
        };
    }
}
