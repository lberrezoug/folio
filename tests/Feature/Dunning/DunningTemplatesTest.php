<?php

use App\Models\Contact;
use App\Models\Invoice;
use App\Models\Template;
use App\Templates\ContextBuilder;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->artisan('folio:templates:import')->assertSuccessful();
});

it('renders reminder no. 1 with the invoice and the delay', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $contact = Contact::factory()->create(['first_name' => 'Samir']);
    $invoice = Invoice::factory()->issued()->create([
        'company_id' => $contact->company_id, 'contact_id' => $contact->id, 'total' => '150000.00', 'payment_term_days' => 10,
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-07-01 10:00', 'Africa/Algiers'));

    $context = app(ContextBuilder::class)->forDunning($invoice->fresh(), CarbonImmutable::today());
    $body = Template::forKey('relance-1-j1')->render($context);

    // Due on June 25, reminder on July 1: 6 days late.
    expect($context['relance']['jours_retard'])->toBe('6')
        ->and($body)->toContain('Samir')->toContain($invoice->fresh()->number)->toContain('150')
        ->and($body)->not->toContain('[');
});

it('renders reminder subjects without brackets', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $invoice = Invoice::factory()->issued()->create(['total' => '150000.00', 'payment_term_days' => 10]);
    $context = app(ContextBuilder::class)->forDunning($invoice, CarbonImmutable::today());

    foreach (['relance-1-j1', 'relance-2-j15'] as $key) {
        expect(Template::forKey($key)->renderSubject($context))->not->toContain('[');
    }
});
