<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NumberedDocument;
use App\Enums\PaymentMethod;
use App\Enums\SalesDocumentStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalesDocument;
use App\Support\Api\ApiActions;
use App\Support\Api\ApiInput;
use App\Support\Api\ApiPayload;
use App\Support\Api\ApiReferences;
use App\Support\Api\ApiResponse;
use App\Support\DocumentNumberer;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Actions that cannot be taken back, one permission each.
 */
class ActionController extends WriteController
{
    private const FILE_TYPES = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg'];

    private const FILE_MAX_BYTES = 10 * 1024 * 1024;

    public function __construct(private readonly ApiActions $actions, private readonly ApiReferences $references) {}

    public function issueQuote(Request $request, string $quote): JsonResponse
    {
        $expected = ApiInput::read($request, ['expected_total'])->decimal('expected_total', 12);
        $found = $this->sharedQuote($quote);
        $token = $this->token($request);

        return $found === null ? ApiResponse::notFound()
            : $this->respond(ApiPayload::issuedQuote($this->actions->run($token, fn (): SalesDocument => $this->actions->issueQuote($token, $found, $expected))), 200);
    }

    public function refuseQuote(Request $request, string $quote): JsonResponse
    {
        ApiInput::read($request, []);
        $found = $this->sharedQuote($quote);
        $token = $this->token($request);

        return $found === null ? ApiResponse::notFound()
            : $this->respond(ApiPayload::issuedQuote($this->actions->run($token, fn (): SalesDocument => $this->actions->refuse($token, $found))), 200);
    }

    public function sendQuote(Request $request, string $quote, DocumentNumberer $numberer): JsonResponse
    {
        $input = ApiInput::read($request, ['external_reference', 'expected_total']);
        $reference = $input->reference('external_reference');
        $expected = $input->decimal('expected_total', 12);
        $found = $this->sharedQuote($quote);

        if ($found === null) {
            return ApiResponse::notFound();
        }

        // Before any transaction: see DocumentNumberer::prepare().
        if ($found->status === SalesDocumentStatus::Draft) {
            $numberer->prepare(NumberedDocument::Quote);
        }

        $token = $this->token($request);

        return $this->actions->run($token, fn (): JsonResponse => $this->references->once(
            ApiReferences::SENDING,
            $reference,
            $token,
            fn (string $publicId, ?string $target): JsonResponse => $target === $found->public_id
                ? $this->respond(ApiPayload::issuedQuote($found->refresh()), 200)
                : $this->conflict(),
            fn (string $publicId): JsonResponse => $this->respond(ApiPayload::issuedQuote($this->actions->send($token, $found, $expected)), 201),
            $found->public_id,
        ));
    }

    /**
     * The only route that takes a file: multipart/form-data, field "file".
     */
    public function acceptQuote(Request $request, string $quote): JsonResponse
    {
        $found = $this->sharedQuote($quote);

        if ($found === null) {
            return ApiResponse::notFound();
        }

        [$file, $extension] = $this->signedFile($request);
        $token = $this->token($request);

        return $this->respond(ApiPayload::issuedQuote($this->actions->run($token, fn (): SalesDocument => $this->actions->accept($token, $found, $file, $extension))), 200);
    }

    public function issueInvoice(Request $request, string $invoice): JsonResponse
    {
        $expected = ApiInput::read($request, ['expected_total'])->decimal('expected_total', 12);
        $found = $this->sharedInvoice($invoice);
        $token = $this->token($request);

        return $found === null ? ApiResponse::notFound()
            : $this->respond(ApiPayload::issuedInvoice($this->actions->run($token, fn (): Invoice => $this->actions->issueInvoice($token, $found, $expected))), 200);
    }

    public function payInvoice(Request $request, string $invoice): JsonResponse
    {
        $input = ApiInput::read($request, ['external_reference', 'paid_on', 'amount', 'method', 'reference']);
        $reference = $input->reference('external_reference');
        $paidOn = CarbonImmutable::parse($input->optionalDate('paid_on') ?? $input->invalid('paid_on', 'given'), config('app.timezone'));
        $amount = $input->decimal('amount', 12);
        $method = PaymentMethod::from($input->choice('method', array_column(PaymentMethod::cases(), 'value')));
        $note = $input->optionalLine('reference', 255);

        if (BigDecimal::of($amount)->isZero()) {
            $input->invalid('amount', 'more than 0');
        }

        if ($paidOn->isAfter(CarbonImmutable::today())) {
            $input->invalid('paid_on', 'today or earlier');
        }

        $found = $this->sharedInvoice($invoice);

        if ($found === null) {
            return ApiResponse::notFound();
        }

        $token = $this->token($request);

        return $this->actions->run($token, fn (): JsonResponse => $this->references->once(
            ApiReferences::PAYMENT,
            $reference,
            $token,
            function (string $publicId) use ($found): JsonResponse {
                $payment = Payment::query()->where('public_id', $publicId)->first() ?? $this->deleted();

                return $payment->invoice_id === $found->id ? $this->respond(ApiPayload::paymentReceipt($payment), 200) : $this->conflict();
            },
            fn (string $publicId): JsonResponse => $this->respond(ApiPayload::paymentReceipt(
                $this->actions->pay($token, $publicId, $found, $paidOn, $amount, $method, $note),
            ), 201),
        ));
    }

    private function sharedInvoice(string $publicId): ?Invoice
    {
        return Invoice::query()->where('public_id', $publicId)->whereHas('company', $this->shared(...))->first();
    }

    /**
     * @return array{UploadedFile, string} the file and the extension of its real type
     */
    private function signedFile(Request $request): array
    {
        if (! str_starts_with((string) $request->header('Content-Type'), 'multipart/form-data')) {
            ApiResponse::abort(415, 'unsupported_media_type', 'Send the signed quote as multipart/form-data, in the field "file".');
        }

        $file = $request->file('file');

        if ($request->post() !== [] || array_keys($request->allFiles()) !== ['file'] || ! $file instanceof UploadedFile) {
            // PHP drops a file over its own limit: it then looks missing.
            ApiResponse::abort(422, 'invalid_parameter', 'Send one file of at most 10 MB in the field "file", and nothing else.');
        }

        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file->getSize() > self::FILE_MAX_BYTES) {
            ApiResponse::abort(413, 'payload_too_large', 'The file must not exceed 10 MB.');
        }

        // The type read in the content, never the announced one.
        $extension = $file->isValid() ? self::FILE_TYPES[(string) $file->getMimeType()] ?? null : null;

        return $extension === null
            ? ApiResponse::abort(422, 'invalid_parameter', 'file must be a PDF, a PNG or a JPEG.')
            : [$file, $extension];
    }
}
