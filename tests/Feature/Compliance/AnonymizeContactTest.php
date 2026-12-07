<?php

use App\Actions\Billing\IssueCreditNote;
use App\Actions\Billing\IssueInvoice;
use App\Actions\Billing\RecordPayment;
use App\Actions\Compliance\AnonymizeContact;
use App\Enums\DunningDraftStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\ComplianceException;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Models\Company;
use App\Models\Contact;
use App\Models\DunningDraft;
use App\Models\Interaction;
use App\Models\Invoice;
use App\Models\User;
use App\Pdf\InvoicePdf;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));

    $this->company = Company::factory()->create(['legal_name' => 'Numidia Pharma SPA']);
    $this->contact = Contact::factory()->for($this->company)->create([
        'first_name' => 'Samia', 'last_name' => 'Haddad', 'job_title' => 'DG',
        'email' => 'samia.haddad@numidia.dz', 'phone' => '0550 11 22 33',
    ]);
    $this->interaction = Interaction::factory()->for($this->contact)->create(['summary' => 'Samia souhaite un audit']);
});

function anonymizeIssuedInvoice(Company $company, Contact $contact): Invoice
{
    $invoice = Invoice::factory()->for($company)->create(['contact_id' => $contact->id]);
    $invoice->lines()->create(['description' => 'Audit', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '90000']);
    app(IssueInvoice::class)->handle($invoice);

    return $invoice->fresh();
}

/**
 * Raw rows of the accounting records, to compare before and after.
 *
 * @return array<string, mixed>
 */
function anonymizeAccountingRows(): array
{
    return [
        'invoices' => DB::table('invoices')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        'invoice_lines' => DB::table('invoice_lines')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        'credit_notes' => DB::table('credit_notes')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        'payments' => DB::table('payments')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
    ];
}

it('erases the personal data of the contact', function () {
    app(AnonymizeContact::class)->handle($this->contact);

    $contact = $this->contact->fresh();

    expect($contact->first_name)->toBeNull()
        ->and($contact->last_name)->toBe("Contact anonymisé n° {$contact->id}")
        ->and($contact->job_title)->toBeNull()
        ->and($contact->email)->toBeNull()
        ->and($contact->phone)->toBeNull()
        ->and($contact->anonymized_at)->not->toBeNull();
});

it('replaces the summary of their interactions', function () {
    app(AnonymizeContact::class)->handle($this->contact);

    expect($this->interaction->fresh()->summary)->toBe('[anonymisé]')
        ->and($this->interaction->fresh()->occurred_at)->not->toBeNull();
});

it('erases the activity log values but keeps the trace of the events', function () {
    $this->contact->update(['first_name' => 'Samira', 'job_title' => 'DG adjointe']);
    $before = Activity::query()->whereMorphedTo('subject', $this->contact)->count();

    app(AnonymizeContact::class)->handle($this->contact);

    $activities = Activity::query()->whereMorphedTo('subject', $this->contact)->orderBy('id')->get();
    $logged = json_encode($activities->map->getAttributes()->all(), JSON_UNESCAPED_UNICODE);

    expect($activities)->toHaveCount($before + 1)
        ->and($activities->pluck('event')->all())->toBe(['created', 'updated', 'anonymized'])
        ->and($logged)->not->toContain('Samia')->not->toContain('Samira')->not->toContain('Haddad')->not->toContain('DG')
        ->and($activities->last()->log_name)->toBe('compliance');
});

it('leaves invoices, credit notes and payments untouched', function () {
    $invoice = anonymizeIssuedInvoice($this->company, $this->contact);
    app(RecordPayment::class)->handle($invoice, CarbonImmutable::today(), '40000', PaymentMethod::Transfer);
    app(IssueCreditNote::class)->handle($invoice->fresh(), '10000', 'Remise');
    $rows = anonymizeAccountingRows();
    $html = app(InvoicePdf::class)->html($invoice->fresh());

    app(AnonymizeContact::class)->handle($this->contact);

    expect(anonymizeAccountingRows())->toBe($rows)
        ->and(app(InvoicePdf::class)->html($invoice->fresh()))->toBe($html)
        ->and($html)->toContain('Samia Haddad');
});

it('discards the pending dunning drafts of the invoices of the contact', function () {
    $invoice = anonymizeIssuedInvoice($this->company, $this->contact);
    $pending = DunningDraft::factory()->for($invoice)->create(['step_days' => 1]);
    $sent = DunningDraft::factory()->for($invoice)->create(['step_days' => 15, 'status' => DunningDraftStatus::Sent, 'sent_at' => now()]);
    $other = DunningDraft::factory()->create(['step_days' => 1]);

    app(AnonymizeContact::class)->handle($this->contact);

    expect($pending->fresh()->status)->toBe(DunningDraftStatus::Dismissed)
        ->and($sent->fresh()->status)->toBe(DunningDraftStatus::Sent)
        ->and($other->fresh()->status)->toBe(DunningDraftStatus::Draft);
});

it('erases recipient and text of discarded dunning drafts, not of sent ones', function () {
    $invoice = anonymizeIssuedInvoice($this->company, $this->contact);
    $pending = DunningDraft::factory()->for($invoice)->create(['step_days' => 1, 'body' => 'Bonjour Samia Haddad']);
    $dismissed = DunningDraft::factory()->for($invoice)->create(['step_days' => 15, 'status' => DunningDraftStatus::Dismissed, 'body' => 'Bonjour Samia']);
    $sent = DunningDraft::factory()->for($invoice)->create(['step_days' => 30, 'status' => DunningDraftStatus::Sent, 'sent_at' => now()]);
    $other = DunningDraft::factory()->create(['step_days' => 1, 'status' => DunningDraftStatus::Dismissed]);

    app(AnonymizeContact::class)->handle($this->contact);

    foreach ([$pending, $dismissed] as $draft) {
        expect($draft->fresh()->recipient)->toBeNull()
            ->and($draft->fresh()->body)->toBe('[anonymisé]');
    }

    expect($sent->fresh()->recipient)->toBe('client@example.test')
        ->and($sent->fresh()->body)->toBe('Bonjour, votre facture est échue.')
        ->and($other->fresh()->recipient)->toBe('client@example.test');
});

it('refuses to anonymise twice', function () {
    app(AnonymizeContact::class)->handle($this->contact);
    app(AnonymizeContact::class)->handle($this->contact->fresh());
})->throws(ComplianceException::class, 'déjà anonymisé');

it('refuses while an issued invoice has no client snapshot', function () {
    $invoice = anonymizeIssuedInvoice($this->company, $this->contact);
    DB::table('invoices')->where('id', $invoice->id)->update(['client_snapshot' => null]);

    expect(fn () => app(AnonymizeContact::class)->handle($this->contact))
        ->toThrow(ComplianceException::class, 'folio:snapshot-issued-invoices');

    expect($this->contact->fresh()->first_name)->toBe('Samia');
});

it('anonymises from the record page after password confirmation', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(EditContact::class, ['record' => $this->contact->getRouteKey()])
        ->callAction('anonymize', ['current_password' => 'password'])
        ->assertHasNoFormErrors()
        ->assertRedirect();

    expect($this->contact->fresh()->anonymized_at)->not->toBeNull();
});

it('refuses anonymisation without the right password', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(EditContact::class, ['record' => $this->contact->getRouteKey()])
        ->callAction('anonymize', ['current_password' => 'mauvais'])
        ->assertHasFormErrors(['current_password']);

    expect($this->contact->fresh()->anonymized_at)->toBeNull();
});

it('no longer allows editing or exporting an anonymised contact', function () {
    $owner = User::factory()->withAppAuthentication()->create();
    app(AnonymizeContact::class)->handle($this->contact);

    expect($owner->can('update', $this->contact->fresh()))->toBeFalse()
        ->and($owner->can('view', $this->contact->fresh()))->toBeTrue();
});
