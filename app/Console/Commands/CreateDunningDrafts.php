<?php

namespace App\Console\Commands;

use App\Actions\Dunning\DismissDunning;
use App\Enums\DunningChannel;
use App\Enums\DunningDraftStatus;
use App\Exceptions\DunningException;
use App\Exceptions\TemplateRenderException;
use App\Models\DunningDraft;
use App\Models\Invoice;
use App\Models\Template;
use App\Settings\DunningSettings;
use App\Support\Locales;
use App\Templates\ContextBuilder;
use App\Templates\TemplateSource;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Run every night after the overdue pass: for each due, unpaid invoice,
 * creates at most one draft, at the most advanced level reached and
 * only if no draft of an equal or higher level already exists.
 * Sends nothing: the owner validates from "Relances a valider".
 */
class CreateDunningDrafts extends Command
{
    protected $signature = 'folio:create-dunning-drafts';

    protected $description = 'Create reminder drafts for overdue invoices (nothing is sent)';

    public function handle(DunningSettings $settings, ContextBuilder $contexts): int
    {
        $this->dismissSettled();

        $today = CarbonImmutable::today();
        // From the most advanced level to the shortest: the first one reached is the right one.
        $steps = array_reverse($settings->sortedSteps());
        $created = 0;
        $failed = 0;

        Invoice::query()->overdueOn($today)->with(['company', 'contact'])->eachById(
            function (Invoice $invoice) use ($today, $steps, $contexts, &$created, &$failed): void {
                if (! $invoice->remaining()->isPositive()) {
                    return;
                }

                $late = (int) $invoice->due_on->diffInDays($today);
                $step = null;

                foreach ($steps as $candidate) {
                    if ($candidate['days'] <= $late) {
                        $step = $candidate;
                        break;
                    }
                }

                if ($step === null) {
                    return;
                }

                $alreadyHandled = DunningDraft::query()
                    ->where('invoice_id', $invoice->id)
                    ->where('step_days', '>=', $step['days'])
                    ->exists();

                if ($alreadyHandled) {
                    return;
                }

                try {
                    $isLetter = $step['channel'] === DunningChannel::Letter->value;
                    // Written in the language of the invoice.
                    [$template, $context, $rendered, $letterSubject] = Locales::forDocuments(function () use ($step, $contexts, $invoice, $today): array {
                        $template = Template::forKey($step['template_key'], $invoice->documentLocale());
                        $context = $contexts->forDunning($invoice, $today);

                        return [$template, $context, $template->render($context), __('client_documents.dunning.letter_subject', ['number' => $invoice->number])];
                    }, $invoice->documentLocale());

                    DB::transaction(function () use ($invoice, $step, $isLetter, $template, $context, $rendered, $today, $letterSubject): void {
                        DunningDraft::query()->create([
                            'invoice_id' => $invoice->id,
                            'step_days' => $step['days'],
                            'channel' => $step['channel'],
                            'template_key' => $step['template_key'],
                            'recipient' => $invoice->contact?->email,
                            'subject' => $isLetter ? $letterSubject : Locales::forDocuments(fn (): string => $template->renderSubject($context), $invoice->documentLocale()),
                            'body' => $isLetter ? $rendered : TemplateSource::toPlainText($rendered),
                            'generated_on' => $today->toDateString(),
                        ]);

                        // A more advanced level replaces lower drafts still pending.
                        // Draft by draft (not in bulk) so the activity log records the dismissal.
                        DunningDraft::query()->pending()
                            ->where('invoice_id', $invoice->id)
                            ->where('step_days', '<', $step['days'])
                            ->lockForUpdate()
                            ->get()
                            ->each(fn (DunningDraft $d) => $d->forceFill(['status' => DunningDraftStatus::Dismissed])->save());
                    }, 3);
                    $created++;
                } catch (UniqueConstraintViolationException) {
                    // Another run (manual launch during the night) created this level: nothing to do.
                } catch (TemplateRenderException $e) {
                    $this->error(__('console.create_dunning_drafts.invoice_error', ['number' => $invoice->number, 'message' => $e->getMessage()]));
                    $failed++;
                }
            },
        );

        $this->info(__('console.create_dunning_drafts.created', ['count' => $created]));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Pending drafts of an invoice that has since been settled (payment, credit note)
     * no longer serve a purpose: they are dismissed so the list and the badge stay accurate.
     */
    private function dismissSettled(): void
    {
        DunningDraft::query()->pending()->with('invoice')->eachById(
            function (DunningDraft $draft): void {
                if (! $draft->invoice->remaining()->isPositive()) {
                    try {
                        // Re-read under lock: a draft that was just sent is not overwritten.
                        app(DismissDunning::class)->handle($draft);
                    } catch (DunningException) {
                        // Already handled in the meantime (sent or dismissed): nothing to do.
                    }
                }
            },
        );
    }
}
