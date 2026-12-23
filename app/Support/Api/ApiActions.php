<?php

namespace App\Support\Api;

use App\Actions\Billing\IssueInvoice;
use App\Actions\Billing\RecordPayment;
use App\Actions\Sales\AcceptQuote;
use App\Actions\Sales\IssueSalesDocument;
use App\Actions\Sales\RefuseQuote;
use App\Actions\Sales\SendSalesDocument;
use App\Enums\InvoiceStatus;
use App\Enums\NumberedDocument;
use App\Enums\PaymentMethod;
use App\Enums\SalesDocumentStatus;
use App\Exceptions\ApiDailyLimitReached;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Exceptions\TemplateRenderException;
use App\Mail\SecurityAlertMail;
use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalesDocument;
use App\Models\User;
use App\Settings\ApiSettings;
use App\Settings\MailSettings;
use App\Support\DocumentNumberer;
use App\Support\Locales;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The actions that commit the business, through the same actions as the panel: issue, refuse,
 * send, accept, collect. Each one counts against the daily limit of the token.
 *
 * Locks are always taken in this order: the document, then the token.
 */
final class ApiActions
{
    public function __construct(
        private readonly ApiSettings $settings,
        private readonly DocumentNumberer $numberer,
        private readonly IssueSalesDocument $issueQuote,
        private readonly IssueInvoice $issueInvoice,
        private readonly RefuseQuote $refuseQuote,
        private readonly SendSalesDocument $sendQuote,
        private readonly AcceptQuote $acceptQuote,
        private readonly RecordPayment $recordPayment,
    ) {}

    /**
     * Runs a request; a token out of actions gets a 429 and the owners are told once a day.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $request
     * @return TResult
     */
    public function run(ApiToken $token, Closure $request): mixed
    {
        try {
            return $request();
        } catch (ApiDailyLimitReached) {
            $this->alertOnce($token);
            ApiResponse::abort(429, 'daily_limit', 'This token has used all its actions of the day.', [
                'Retry-After' => (string) max(1, (int) ceil(now()->diffInSeconds(now()->addDay()->startOfDay()))),
            ]);
        }
    }

    /**
     * A quote already issued is returned as it is.
     */
    public function issueQuote(ApiToken $token, SalesDocument $quote, string $expectedTotal): SalesDocument
    {
        $this->numberer->prepare(NumberedDocument::Quote);

        return DB::transaction(function () use ($token, $quote, $expectedTotal): SalesDocument {
            $current = SalesDocument::query()->lockForUpdate()->findOrFail($quote->id);
            $this->requireTotal($expectedTotal, $current->total);

            if ($current->status !== SalesDocumentStatus::Draft) {
                return $current;
            }

            $this->requirePrices($current);
            $this->count($token);
            $this->issueQuote->handle($current);
            $this->log($token, $current, 'api quote issued', 'Devis émis par l\'API');

            return $current;
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);
    }

    public function issueInvoice(ApiToken $token, Invoice $invoice, string $expectedTotal): Invoice
    {
        $this->numberer->prepare(NumberedDocument::Invoice);

        return DB::transaction(function () use ($token, $invoice, $expectedTotal): Invoice {
            $current = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($current->status === InvoiceStatus::Draft) {
                $this->requirePrices($current);
                $this->count($token);

                try {
                    $this->issueInvoice->handle($current);
                } catch (BillingException) {
                    ApiResponse::abort(409, 'invalid_state', 'Folio cannot issue this invoice: its total must be more than 0, and no deposit invoice of its quote may still be a draft.');
                }

                $this->log($token, $current, 'api invoice issued', 'Facture émise par l\'API');
            }

            // After: a balance deducts the latest deposits when it is issued. A refusal here
            // rolls everything back, the number included.
            $this->requireTotal($expectedTotal, $current->total);

            return $current;
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);
    }

    public function refuse(ApiToken $token, SalesDocument $quote): SalesDocument
    {
        return DB::transaction(function () use ($token, $quote): SalesDocument {
            $current = SalesDocument::query()->lockForUpdate()->findOrFail($quote->id);

            if ($current->status === SalesDocumentStatus::Refused) {
                return $current;
            }

            if ($current->status !== SalesDocumentStatus::Sent) {
                ApiResponse::abort(409, 'invalid_state', 'Only a quote waiting for its answer can be refused.');
            }

            $this->count($token);
            $this->refuseQuote->handle($current);
            $this->log($token, $current, 'api quote refused', 'Devis marqué refusé par l\'API');

            return $current;
        });
    }

    /**
     * Sends the quote to its own contact with the text of the template, never to another address.
     * A draft is issued on the way. To call inside ApiReferences::once().
     */
    public function send(ApiToken $token, SalesDocument $quote, string $expectedTotal): SalesDocument
    {
        $current = SalesDocument::query()->lockForUpdate()->findOrFail($quote->id);

        if (! in_array($current->status, [SalesDocumentStatus::Draft, SalesDocumentStatus::Sent], true)) {
            ApiResponse::abort(409, 'invalid_state', 'Only a draft or a quote waiting for its answer can be sent.');
        }

        $this->requirePrices($current);
        $this->requireTotal($expectedTotal, $current->total);

        // withTrashed on the relation, for the panel: a deleted contact gets no mail.
        $contact = $current->contact_id === null ? null : Contact::query()->whereNull('anonymized_at')->find($current->contact_id);

        if ($contact === null || blank($contact->email)) {
            ApiResponse::abort(409, 'invalid_state', 'This quote has no contact with an e-mail address.');
        }

        if (! $this->canSendMail()) {
            ApiResponse::abort(409, 'invalid_state', 'No e-mail account is set in Folio: nothing can be sent.');
        }

        $this->count($token);

        try {
            $message = $this->sendQuote->defaults($current);
            $this->requirePlainText($message['subject']."\n".$message['body']);
            $this->sendQuote->handle($current, (string) $contact->email, $message['subject'], $message['body']);
        } catch (TemplateRenderException) {
            ApiResponse::abort(409, 'invalid_state', 'The e-mail template of quotes, or the general terms, cannot be used: check them in Folio.');
        }

        $this->log($token, $current, 'api quote sent', 'Devis envoyé par l\'API');

        return $current;
    }

    /**
     * Files the signed quote, which accepts it. The file is kept only if everything succeeds.
     */
    public function accept(ApiToken $token, SalesDocument $quote, UploadedFile $file, string $extension): SalesDocument
    {
        $path = null;

        try {
            return DB::transaction(function () use ($token, $quote, $file, $extension, &$path): SalesDocument {
                $current = SalesDocument::query()->lockForUpdate()->findOrFail($quote->id);

                if ($current->status === SalesDocumentStatus::Accepted) {
                    return $current;
                }

                if (! in_array($current->status, [SalesDocumentStatus::Sent, SalesDocumentStatus::Expired], true)) {
                    ApiResponse::abort(409, 'invalid_state', 'Only an issued quote that was not refused can be accepted.');
                }

                $this->count($token);
                $path = Storage::disk('local')->putFileAs('signed-quotes', $file, Str::uuid().'.'.$extension);

                if ($path === false) {
                    ApiResponse::abort(503, 'storage_unavailable', 'Folio could not store the file. Try again later.');
                }

                try {
                    $this->acceptQuote->handle($current, $path);
                } catch (MissionException) {
                    ApiResponse::abort(409, 'invalid_state', 'Folio cannot create the mission prepared for this quote: check the quote and its contact.');
                }

                $this->log($token, $current, 'api quote accepted', 'Devis signé déposé par l\'API');

                return $current;
            });
        } catch (Throwable $exception) {
            if (is_string($path)) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }
    }

    /**
     * To call inside ApiReferences::once(), which gives the public identifier.
     */
    public function pay(ApiToken $token, string $publicId, Invoice $invoice, CarbonImmutable $paidOn, string $amount, PaymentMethod $method, ?string $reference): Payment
    {
        $current = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

        if (! $current->status->isOpen()) {
            ApiResponse::abort(409, 'invalid_state', 'This invoice does not wait for a payment.');
        }

        $this->count($token);

        try {
            $payment = $this->recordPayment->handle($current, $paidOn, $amount, $method, $reference, origin: [
                'public_id' => $publicId, 'api_token_name' => $token->name,
            ]);
        } catch (BillingException|LockedDocumentException) {
            ApiResponse::abort(409, 'invalid_state', 'The amount is more than what remains to be paid.');
        }

        $this->log($token, $current, 'api payment recorded', 'Paiement enregistré par l\'API');

        return $payment;
    }

    /**
     * One more action today, or ApiDailyLimitReached. In the transaction of the action: one that
     * fails is not counted, and simultaneous ones wait for each other.
     */
    private function count(ApiToken $token): void
    {
        $current = ApiToken::query()->lockForUpdate()->find($token->id);

        if ($current === null || ! $current->isUsable()) {
            ApiResponse::abort(401, 'unauthenticated', 'A valid API token is required.');
        }

        $today = CarbonImmutable::today();
        $count = $current->actions_on?->isSameDay($today) ? $current->actions_count : 0;

        if ($count >= $this->settings->daily_actions) {
            throw new ApiDailyLimitReached;
        }

        ApiToken::query()->whereKey($current->id)->toBase()
            ->update(['actions_on' => $today->toDateString(), 'actions_count' => $count + 1]);
    }

    private function alertOnce(ApiToken $token): void
    {
        $today = CarbonImmutable::today()->toDateString();
        $first = ApiToken::query()->whereKey($token->id)->toBase()
            ->where(fn ($query) => $query->whereNull('limit_alerted_on')->orWhere('limit_alerted_on', '<', $today))
            ->update(['limit_alerted_on' => $today]);

        if ($first === 0) {
            return;
        }

        activity('security')->causedByAnonymous()->event('api limit reached')
            ->withProperties(['token_id' => $token->id, 'name' => $token->name])->log('Plafond quotidien de l\'API atteint');

        User::query()->activeOwners()->each(function (User $owner) use ($token): void {
            [$subject, $lines] = Locales::run($owner->preferredLocale(), fn (): array => [
                __('api.limit_alert.subject'),
                [
                    __('api.limit_alert.reached', ['name' => $token->name, 'count' => $this->settings->daily_actions]),
                    __('api.limit_alert.check'),
                ],
            ]);
            Mail::to($owner->email)->queue(new SecurityAlertMail($subject, $lines));
        });
    }

    private function requirePrices(SalesDocument|Invoice $document): void
    {
        if ($document->hasMissingPrice()) {
            ApiResponse::abort(409, 'invalid_state', 'A line has no price yet: complete it in Folio.');
        }
    }

    /**
     * The message goes through the template engine again when it is sent, to fill in the number and
     * the dates. Any other mark comes from a name or a subject: nobody reads this message first.
     */
    private function requirePlainText(string $message): void
    {
        $rest = preg_replace('/\{\{ devis\.\w+ \}\}/', '', $message);

        if ($rest === null || preg_match('/\{[\{%#]/', $rest) === 1) {
            ApiResponse::abort(409, 'invalid_state', 'The subject of the quote or a name holds template marks ({{, {%, {#): send this quote from Folio.');
        }
    }

    private function requireTotal(string $expected, BigDecimal $total): void
    {
        if (! $total->isEqualTo($expected)) {
            ApiResponse::abort(409, 'total_mismatch', 'The total computed by Folio is not the expected_total you sent. Nothing was done.');
        }
    }

    private function canSendMail(): bool
    {
        // Without an account, a production installation silently drops its mail.
        return app(MailSettings::class)->isConfigured() || ! in_array(config('mail.default'), ['array', 'log'], true);
    }

    private function log(ApiToken $token, Model $subject, string $event, string $description): void
    {
        activity('crm')->performedOn($subject)->causedByAnonymous()->event($event)
            ->withProperties(['token_id' => $token->id, 'token' => $token->name])
            ->log($description);
    }
}
