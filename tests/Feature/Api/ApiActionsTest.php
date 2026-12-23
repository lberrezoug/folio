<?php

use App\Actions\Billing\CreateBalanceInvoice;
use App\Actions\Billing\CreateDepositInvoice;
use App\Actions\Billing\IssueInvoice;
use App\Enums\ApiAbility;
use App\Enums\InvoiceStatus;
use App\Enums\SalesDocumentStatus;
use App\Filament\Pages\Settings\ApiPage;
use App\Mail\SalesDocumentMail;
use App\Mail\SecurityAlertMail;
use App\Models\ApiReference;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Mission;
use App\Models\Payment;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\User;
use App\Settings\ApiSettings;
use App\Settings\MailSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    config(['folio.api.rate_per_minute' => 1000, 'folio.api.writes_per_minute' => 1000]);
    Mail::fake();
    Storage::fake('local');
    apiEnable();
    [$this->token, $plain] = apiToken();
    $this->withToken($plain);
    $this->company = Company::factory()->create(['api_sharing' => 'always']);
    $this->contact = Contact::factory()->for($this->company)->create(['email' => 'client@example.com']);
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

function actionError(TestResponse $response, int $status, string $code): void
{
    $response->assertStatus($status)->assertJsonPath('error.code', $code);
}

/** Draft quote of 1,500.00 for the contact. */
function actionQuote(Contact $contact, ?string $price = '1500.00'): SalesDocument
{
    return SalesDocument::factory()->for($contact->company)->for($contact)
        ->has(SalesDocumentLine::factory()->state(['unit_price' => $price]), 'lines')->create()->fresh();
}

function actionInvoice(Company $company, ?string $price = '1500.00'): Invoice
{
    return Invoice::factory()->for($company)->has(InvoiceLine::factory()->state(['unit_price' => $price]), 'lines')->create()->fresh();
}

function actionMailAccount(): void
{
    $settings = app(MailSettings::class);
    $settings->host = 'smtp.example.com';
    $settings->from_address = 'me@example.com';
    $settings->save();
}

/** As a real client: Laravel's test client does not announce multipart/form-data. */
function actionUpload(string $url, array $data): TestResponse
{
    return test()->post($url, $data, ['Content-Type' => 'multipart/form-data', 'Accept' => 'application/json']);
}

function actionPdf(string $name = 'signed.pdf'): UploadedFile
{
    return actionFile($name, "%PDF-1.4\n%fake\n%%EOF");
}

/** A real file: the fake ones of Laravel take their type from the name, not from the content. */
function actionFile(string $name, string $content): UploadedFile
{
    $path = (string) tempnam(sys_get_temp_dir(), 'folio-test-');
    file_put_contents($path, $content);
    register_shutdown_function(fn () => @unlink($path));

    return new UploadedFile($path, $name, 'application/pdf', test: true);
}

it('issues a quote once, with its number', function () {
    $quote = actionQuote($this->contact);
    $url = "/api/v1/quotes/{$quote->public_id}/issue";

    $response = $this->postJson($url, ['expected_total' => '1500'])->assertOk()->assertJsonPath('data.status', 'sent');
    expect($response->json('data.number'))->toEndWith('-001')->and($response->getContent())->not->toContain('1500')
        ->and($response->json('data.issued_on'))->toBe(now()->toDateString());

    // Again: the same quote, no other number, no other action counted.
    $this->postJson($url, ['expected_total' => '1500.00'])->assertOk()->assertJsonPath('data.number', $response->json('data.number'));
    expect(DB::table('document_counters')->where('type', 'quote')->value('last_number'))->toEqual(1)
        ->and($this->token->fresh()->actions_count)->toBe(1)
        ->and(Activity::query()->where('event', 'api quote issued')->sole()->properties['token'])->toBe('Test client');
});

it('issues nothing when the total differs or a price is missing', function () {
    $quote = actionQuote($this->contact);
    $unpriced = actionQuote($this->contact, null);
    $invoice = actionInvoice($this->company);
    $empty = actionInvoice($this->company, '0');

    $refused = $this->postJson("/api/v1/quotes/{$quote->public_id}/issue", ['expected_total' => '1500.01']);
    actionError($refused, 409, 'total_mismatch');
    expect($refused->getContent())->not->toContain('1500');
    actionError($this->postJson("/api/v1/quotes/{$unpriced->public_id}/issue", ['expected_total' => '0']), 409, 'invalid_state');
    actionError($this->postJson("/api/v1/invoices/{$invoice->public_id}/issue", ['expected_total' => '1']), 409, 'total_mismatch');
    actionError($this->postJson("/api/v1/invoices/{$empty->public_id}/issue", ['expected_total' => '0']), 409, 'invalid_state');
    actionError($this->postJson("/api/v1/invoices/{$invoice->public_id}/issue", []), 422, 'invalid_parameter');
    actionError($this->postJson("/api/v1/invoices/{$invoice->public_id}/issue", ['expected_total' => 1500]), 422, 'invalid_parameter');

    expect(SalesDocument::query()->whereNotNull('number')->count())->toBe(0)
        ->and(Invoice::query()->whereNotNull('number')->count())->toBe(0)
        ->and((int) DB::table('document_counters')->sum('last_number'))->toBe(0)
        ->and($this->token->fresh()->actions_count)->toBe(0);
});

it('issues an invoice and freezes it', function () {
    $invoice = actionInvoice($this->company);

    $response = $this->postJson("/api/v1/invoices/{$invoice->public_id}/issue", ['expected_total' => '1500.00'])->assertOk();

    expect($response->json('data.number'))->toEndWith('-001')->and($response->json('data.status'))->toBe('issued')
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Issued)
        ->and($invoice->fresh()->client_snapshot)->not->toBeNull();
    $this->postJson("/api/v1/invoices/{$invoice->public_id}/issue", ['expected_total' => '1500.00'])->assertOk();
    expect(DB::table('document_counters')->where('type', 'invoice')->value('last_number'))->toEqual(1);
});

it('compares the total of a balance after its latest deductions', function () {
    $quote = SalesDocument::factory()->for($this->company)->has(SalesDocumentLine::factory()->state(['unit_price' => '1000.00']), 'lines')->accepted()->create();
    $balance = app(CreateBalanceInvoice::class)->handle($quote->fresh());
    $deposit = app(CreateDepositInvoice::class)->handle($quote->fresh(), 40);
    $url = "/api/v1/invoices/{$balance->public_id}/issue";

    actionError($this->postJson($url, ['expected_total' => '1000.00']), 409, 'invalid_state');
    app(IssueInvoice::class)->handle($deposit);
    actionError($this->postJson($url, ['expected_total' => '1000.00']), 409, 'total_mismatch');
    expect($balance->fresh()->number)->toBeNull();

    $this->postJson($url, ['expected_total' => '600.00'])->assertOk();
    expect($balance->fresh()->number)->toEndWith('-002')->and((string) $balance->fresh()->total)->toBe('600.00');
});

it('marks an issued quote as refused, once', function () {
    $quote = actionQuote($this->contact);
    $url = "/api/v1/quotes/{$quote->public_id}/refuse";

    actionError($this->postJson($url), 409, 'invalid_state');
    $this->postJson("/api/v1/quotes/{$quote->public_id}/issue", ['expected_total' => '1500.00']);
    $this->postJson($url)->assertOk()->assertJsonPath('data.status', 'refused');
    $this->postJson($url)->assertOk();

    expect($this->token->fresh()->actions_count)->toBe(2);
});

it('sends a quote to its own contact only, once per reference', function () {
    $this->artisan('folio:templates:import');
    actionMailAccount();
    $quote = actionQuote($this->contact);
    $url = "/api/v1/quotes/{$quote->public_id}/send";
    $body = ['external_reference' => 'S-1', 'expected_total' => '1500.00'];

    actionError($this->postJson($url, [...$body, 'to' => 'other@example.com']), 422, 'invalid_parameter');
    $response = $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.status', 'sent');
    $this->postJson($url, $body)->assertOk();

    expect($response->json('data.number'))->toEndWith('-001')->and($response->getContent())->not->toContain('client@example.com');
    Mail::assertQueued(SalesDocumentMail::class, 1);
    Mail::assertQueued(SalesDocumentMail::class, fn (SalesDocumentMail $mail): bool => $mail->hasTo('client@example.com'));

    // Sent again on purpose, and the same reference on another quote.
    $this->postJson($url, [...$body, 'external_reference' => 'S-2'])->assertCreated();
    Mail::assertQueued(SalesDocumentMail::class, 2);
    actionError($this->postJson('/api/v1/quotes/'.actionQuote($this->contact)->public_id.'/send', $body), 409, 'reference_conflict');
});

it('does not send a text holding template marks, which nobody has read', function () {
    $this->artisan('folio:templates:import');
    actionMailAccount();
    $quote = actionQuote($this->contact);
    $send = fn (string $reference): TestResponse => $this->postJson("/api/v1/quotes/{$quote->public_id}/send", ['external_reference' => $reference, 'expected_total' => '1500.00']);

    foreach (['Work {{ contact.nom }}', 'Work {% if true %}', 'Work {# x #}'] as $i => $subject) {
        $quote->update(['subject' => $subject]);
        actionError($send("S-{$i}"), 409, 'invalid_state');
    }
    $quote->update(['subject' => 'Work { 50 % }']);
    $send('S-9')->assertCreated();

    Mail::assertQueued(SalesDocumentMail::class, 1);
});

it('sends nothing without an account, a contact or the right total', function () {
    $quote = actionQuote($this->contact);
    $body = ['external_reference' => 'S-1', 'expected_total' => '1500.00'];
    $send = fn (SalesDocument $quote, array $change = []): TestResponse => $this->postJson("/api/v1/quotes/{$quote->public_id}/send", [...$body, ...$change]);

    config(['mail.default' => 'array']);
    actionError($send($quote), 409, 'invalid_state');
    actionMailAccount();
    actionError($send($quote, ['expected_total' => '1']), 409, 'total_mismatch');
    $quote->update(['contact_id' => null]);
    actionError($send($quote), 409, 'invalid_state');
    $gone = actionQuote($this->contact);
    $this->contact->delete();
    actionError($send($gone), 409, 'invalid_state');

    Mail::assertNotQueued(SalesDocumentMail::class);
    expect(ApiReference::query()->count())->toBe(0)->and($quote->fresh()->status)->toBe(SalesDocumentStatus::Draft)
        ->and($this->token->fresh()->actions_count)->toBe(0);
});

it('accepts a quote with the signed document and creates its mission', function () {
    $quote = actionQuote($this->contact);
    PreparedMission::factory()->for($quote, 'quote')->create();
    $url = "/api/v1/quotes/{$quote->public_id}/accept";

    actionError(actionUpload($url, ['file' => actionPdf()]), 409, 'invalid_state');
    expect(Storage::disk('local')->allFiles())->toBe([]);

    $this->postJson("/api/v1/quotes/{$quote->public_id}/issue", ['expected_total' => '1500.00']);
    actionUpload($url, ['file' => actionPdf('../../evil.php')])->assertOk()->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.mission.state', 'created');

    $path = $quote->fresh()->signed_file_path;
    expect($path)->toMatch('/^signed-quotes\/[0-9a-f-]{36}\.pdf$/')->and(Storage::disk('local')->exists($path))->toBeTrue()
        ->and(Mission::query()->count())->toBe(1);

    // Again: the first document stays.
    actionUpload($url, ['file' => actionPdf()])->assertOk();
    expect($quote->fresh()->signed_file_path)->toBe($path)->and(Storage::disk('local')->allFiles())->toHaveCount(1);
});

it('checks the signed document', function () {
    $quote = actionQuote($this->contact);
    $this->postJson("/api/v1/quotes/{$quote->public_id}/issue", ['expected_total' => '1500.00']);
    $url = "/api/v1/quotes/{$quote->public_id}/accept";

    actionError($this->postJson($url, ['file' => 'signed-quotes/x.pdf']), 415, 'unsupported_media_type');
    actionError(actionUpload($url, ['file' => 'signed-quotes/x.pdf'], ['Content-Type' => 'multipart/form-data']), 422, 'invalid_parameter');
    actionError(actionUpload($url, ['file' => actionFile('signed.pdf', '<?php echo 1;')]), 422, 'invalid_parameter');
    actionError(actionUpload($url, ['file' => actionPdf(), 'status' => 'accepted']), 422, 'invalid_parameter');
    actionError(actionUpload($url, ['file' => actionPdf(), 'other' => actionPdf()]), 422, 'invalid_parameter');
    actionError(actionUpload($url, ['file' => actionFile('big.pdf', '%PDF-1.4'.str_repeat(' ', 10 * 1024 * 1024))]), 413, 'payload_too_large');

    expect($quote->fresh()->status)->toBe(SalesDocumentStatus::Sent)->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('keeps no file when the acceptance fails', function () {
    $quote = actionQuote($this->contact);
    PreparedMission::factory()->for($quote, 'quote')->create();
    $this->postJson("/api/v1/quotes/{$quote->public_id}/issue", ['expected_total' => '1500.00']);
    // The contact left for another company: the mission cannot be created.
    $this->contact->update(['company_id' => Company::factory()->create()->id]);

    actionError(actionUpload("/api/v1/quotes/{$quote->public_id}/accept", ['file' => actionPdf()]), 409, 'invalid_state');

    expect($quote->fresh()->status)->toBe(SalesDocumentStatus::Sent)->and(Storage::disk('local')->allFiles())->toBe([])
        ->and($this->token->fresh()->actions_count)->toBe(1);
});

it('records a payment once, never more than what remains', function () {
    $invoice = actionInvoice($this->company);
    $url = "/api/v1/invoices/{$invoice->public_id}/payments";
    $body = ['external_reference' => 'PAY-1', 'paid_on' => now()->toDateString(), 'amount' => '1000.00', 'method' => 'transfer', 'reference' => 'VIR-1'];

    actionError($this->postJson($url, $body), 409, 'invalid_state');
    $this->postJson("/api/v1/invoices/{$invoice->public_id}/issue", ['expected_total' => '1500.00']);
    $id = $this->postJson($url, $body)->assertCreated()->json('data.id');
    $this->postJson($url, $body)->assertOk()->assertJsonPath('data.id', $id);
    $refused = $this->postJson($url, [...$body, 'external_reference' => 'PAY-2', 'amount' => '500.01']);
    actionError($refused, 409, 'invalid_state');
    expect($refused->getContent())->not->toContain('500');

    $payment = Payment::query()->sole();
    expect($payment->public_id)->toBe($id)->and($payment->api_token_name)->toBe('Test client')->and($payment->reference)->toBe('VIR-1')
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::PartiallyPaid);
    $this->getJson('/api/v1/payments')->assertJsonPath('data.0.external_reference', 'PAY-1');

    $this->postJson($url, [...$body, 'external_reference' => 'PAY-2', 'amount' => '500.00'])->assertCreated();
    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Paid);

    foreach ([['paid_on' => now()->addDay()->toDateString()], ['paid_on' => null], ['amount' => '0.00'], ['amount' => '-5'], ['method' => 'card']] as $change) {
        actionError($this->postJson($url, [...$body, 'external_reference' => 'PAY-3', ...$change]), 422, 'invalid_parameter');
    }
});

it('stops a token at its daily limit and tells the owners once', function () {
    $settings = app(ApiSettings::class);
    $settings->daily_actions = 2;
    $settings->save();
    $quotes = [actionQuote($this->contact), actionQuote($this->contact), actionQuote($this->contact)];
    $issue = fn (SalesDocument $quote): TestResponse => $this->postJson("/api/v1/quotes/{$quote->public_id}/issue", ['expected_total' => '1500.00']);
    Mail::fake();

    $issue($quotes[0])->assertOk();
    $issue($quotes[1])->assertOk();
    $limited = $issue($quotes[2]);
    actionError($limited, 429, 'daily_limit');
    actionError($issue($quotes[2]), 429, 'daily_limit');

    expect((int) $limited->headers->get('Retry-After'))->toBeGreaterThan(0)->toBeLessThanOrEqual(86400)
        ->and($quotes[2]->fresh()->number)->toBeNull();
    Mail::assertQueued(SecurityAlertMail::class, User::query()->activeOwners()->count());
    // What is already done, the reads and the other tokens go on.
    $issue($quotes[0])->assertOk();
    $this->getJson('/api/v1/quotes')->assertOk();
    [, $other] = apiToken([ApiAbility::QuoteIssue]);
    $this->withToken($other);
    $issue($quotes[2])->assertOk();

    $this->travel(1)->days();
    $this->withToken($other);
    $issue(actionQuote($this->contact))->assertOk();
    expect(ApiToken::query()->latest('id')->first()->actions_count)->toBe(1);
});

it('gives the PDF of quotes and invoices, drafts included', function () {
    $quote = actionQuote($this->contact);
    $invoice = actionInvoice($this->company);

    foreach (["quotes/{$quote->public_id}", "invoices/{$invoice->public_id}"] as $path) {
        $response = $this->get("/api/v1/{$path}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($response->getContent())->toStartWith('%PDF')
            ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment;')
            ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    }
});

it('hides the documents of a company that is not shared', function () {
    $hidden = Company::factory()->create(['api_sharing' => 'never']);
    $quote = actionQuote(Contact::factory()->for($hidden)->create());
    $invoice = actionInvoice($hidden);
    $proforma = SalesDocument::factory()->proforma()->for($this->company)->create();

    foreach ([$quote->public_id, $proforma->public_id] as $id) {
        $this->postJson("/api/v1/quotes/{$id}/issue", ['expected_total' => '1500.00'])->assertNotFound();
        $this->postJson("/api/v1/quotes/{$id}/refuse")->assertNotFound();
        $this->postJson("/api/v1/quotes/{$id}/send", ['external_reference' => 'A', 'expected_total' => '1500.00'])->assertNotFound();
        actionUpload("/api/v1/quotes/{$id}/accept", ['file' => actionPdf()])->assertNotFound();
        $this->get("/api/v1/quotes/{$id}/pdf")->assertNotFound();
    }
    $this->postJson("/api/v1/invoices/{$invoice->public_id}/issue", ['expected_total' => '1500.00'])->assertNotFound();
    $this->postJson("/api/v1/invoices/{$invoice->public_id}/payments", ['external_reference' => 'A', 'paid_on' => now()->toDateString(), 'amount' => '1', 'method' => 'cash'])->assertNotFound();
    $this->get("/api/v1/invoices/{$invoice->public_id}/pdf")->assertNotFound();
});

it('requires the permission of each action, and no other gives it', function () {
    $quote = actionQuote($this->contact)->public_id;
    $invoice = actionInvoice($this->company)->public_id;
    $calls = [
        ['quotes:issue', "quotes/{$quote}/issue"], ['quotes:issue', "quotes/{$quote}/refuse"], ['quotes:send', "quotes/{$quote}/send"],
        ['quotes:accept', "quotes/{$quote}/accept"], ['invoices:issue', "invoices/{$invoice}/issue"], ['payments:write', "invoices/{$invoice}/payments"],
    ];

    foreach (ApiAbility::cases() as $ability) {
        [, $plain] = apiToken([$ability]);

        foreach ($calls as [$needed, $path]) {
            $status = $this->withToken($plain)->postJson('/api/v1/'.$path, ['x' => 1])->status();
            // 415: the route of the signed document does not take JSON.
            expect($status === 403)->toBe($needed !== $ability->value, "{$ability->value} on {$path}: {$status}");
        }

        foreach (["quotes/{$quote}/pdf", "invoices/{$invoice}/pdf"] as $path) {
            expect($this->withToken($plain)->get('/api/v1/'.$path)->status() === 403)->toBe($ability !== ApiAbility::Documents);
        }
    }

    expect(SalesDocument::query()->whereNotNull('number')->count())->toBe(0);
});

it('lets the owner change the daily limit with the password, and warns about final permissions', function () {
    $this->actingAs(missionOwner());

    Livewire::test(ApiPage::class)->callAction('dailyLimit', ['daily_actions' => 5, 'current_password' => 'wrong'])->assertHasActionErrors(['current_password']);
    Livewire::test(ApiPage::class)->callAction('dailyLimit', ['daily_actions' => 0, 'current_password' => 'password'])->assertHasActionErrors(['daily_actions']);
    expect(app(ApiSettings::class)->refresh()->daily_actions)->toBe(50);
    Livewire::test(ApiPage::class)->callAction('dailyLimit', ['daily_actions' => 5, 'current_password' => 'password'])->assertHasNoActionErrors()
        ->assertSee(__('api.daily_limit.state', ['count' => 5]));
    expect(Activity::query()->where('event', 'api limit changed')->sole()->properties->all())->toEqual(['from' => 50, 'to' => 5]);

    Mail::fake();
    apiToken([ApiAbility::InvoiceIssue]);
    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail): bool => in_array(__('api.alert.commits'), $mail->lines, true));
});
