<?php

use App\Actions\Dunning\DismissDunning;
use App\Actions\Dunning\MarkDunningPosted;
use App\Actions\Dunning\SendDunning;
use App\Enums\DunningChannel;
use App\Enums\DunningDraftStatus;
use App\Exceptions\DunningException;
use App\Mail\DunningMail;
use App\Models\Contact;
use App\Models\DunningDraft;
use App\Models\Interaction;
use App\Models\Invoice;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $contact = Contact::factory()->create();
    $invoice = Invoice::factory()->issued()->create(['company_id' => $contact->company_id, 'contact_id' => $contact->id, 'total' => '1000.00']);
    $this->draft = DunningDraft::factory()->for($invoice)->create();
});

it('sends the validated e-mail, marks the draft sent and notes the interaction', function () {
    app(SendDunning::class)->handle($this->draft, 'client@example.test', 'Objet corrigé', 'Texte corrigé');

    Mail::assertQueued(DunningMail::class, fn (DunningMail $mail): bool => $mail->hasTo('client@example.test') && $mail->body === 'Texte corrigé');
    expect($this->draft->fresh()->status)->toBe(DunningDraftStatus::Sent)
        ->and($this->draft->fresh()->sent_at)->not->toBeNull()
        ->and(Interaction::query()->count())->toBe(1);
});

it('keeps on the draft the text actually sent', function () {
    app(SendDunning::class)->handle($this->draft, 'autre@example.test', "Objet\r\nBcc: x@example.test", 'Texte corrigé');

    $draft = $this->draft->fresh();
    expect($draft->recipient)->toBe('autre@example.test')
        ->and($draft->body)->toBe('Texte corrigé')
        ->and($draft->subject)->toBe('Objet Bcc: x@example.test');
});

it('puts the draft back on hold when the queued send fails', function () {
    app(SendDunning::class)->handle($this->draft, 'client@example.test', 'Objet', 'Texte');
    expect($this->draft->fresh()->status)->toBe(DunningDraftStatus::Sent);

    (new DunningMail('Objet', 'Texte', $this->draft->id))->failed(new RuntimeException('SMTP indisponible'));

    $draft = $this->draft->fresh();
    expect($draft->status)->toBe(DunningDraftStatus::Draft)
        ->and($draft->sent_at)->toBeNull();
});

it('does not touch an already discarded draft when a send fails', function () {
    app(DismissDunning::class)->handle($this->draft);

    (new DunningMail('Objet', 'Texte', $this->draft->id))->failed(new RuntimeException('SMTP indisponible'));

    expect($this->draft->fresh()->status)->toBe(DunningDraftStatus::Dismissed);
});

it('tolerates a message queued before deployment (draftId never initialised)', function () {
    app(SendDunning::class)->handle($this->draft, 'client@example.test', 'Objet', 'Texte');

    $mail = (new ReflectionClass(DunningMail::class))->newInstanceWithoutConstructor();
    $mail->failed(new RuntimeException('SMTP indisponible'));

    expect($this->draft->fresh()->status)->toBe(DunningDraftStatus::Sent);
});

it('refuses an address that is not an e-mail', function () {
    app(SendDunning::class)->handle($this->draft, 'pas-un-email', 'Objet', 'Texte');
})->throws(DunningException::class, 'adresse e-mail valide');

it('refuses a send without a recipient', function () {
    app(SendDunning::class)->handle($this->draft, '', 'Objet', 'Texte');
})->throws(DunningException::class, 'destinataire');

it('refuses to send the same draft twice', function () {
    app(SendDunning::class)->handle($this->draft, 'client@example.test', 'Objet', 'Texte');
    app(SendDunning::class)->handle($this->draft->fresh(), 'client@example.test', 'Objet', 'Texte');
})->throws(DunningException::class, 'déjà');

it('refuses to send the dunning of an invoice that is now settled', function () {
    $this->draft->invoice->forceFill(['paid_total' => '1000.00', 'status' => 'paid'])->save();

    app(SendDunning::class)->handle($this->draft->fresh(), 'client@example.test', 'Objet', 'Texte');
})->throws(DunningException::class, 'soldée');

it('discards a draft', function () {
    app(DismissDunning::class)->handle($this->draft);

    expect($this->draft->fresh()->status)->toBe(DunningDraftStatus::Dismissed);
});

it('does not allow sending a registered letter by e-mail', function () {
    $this->draft->forceFill(['channel' => DunningChannel::Letter])->save();

    app(SendDunning::class)->handle($this->draft->fresh(), 'client@example.test', 'Objet', 'Texte');
})->throws(DunningException::class, 'lettre');

it('marks a letter as posted without sending anything', function () {
    $this->draft->forceFill(['channel' => DunningChannel::Letter])->save();

    app(MarkDunningPosted::class)->handle($this->draft->fresh());

    expect($this->draft->fresh()->status)->toBe(DunningDraftStatus::Sent);
    Mail::assertNothingQueued();
});

it('refuses to mark as posted the letter of an invoice that is now settled', function () {
    $this->draft->forceFill(['channel' => DunningChannel::Letter])->save();
    $this->draft->invoice->forceFill(['paid_total' => '1000.00', 'status' => 'paid'])->save();

    app(MarkDunningPosted::class)->handle($this->draft->fresh());
})->throws(DunningException::class, 'soldée');

it('leaves on hold the draft whose letter is refused because the invoice is settled', function () {
    $this->draft->forceFill(['channel' => DunningChannel::Letter])->save();
    $this->draft->invoice->forceFill(['paid_total' => '1000.00', 'status' => 'paid'])->save();

    expect(fn () => app(MarkDunningPosted::class)->handle($this->draft->fresh()))
        ->toThrow(DunningException::class, 'soldée');

    expect($this->draft->fresh()->status)->toBe(DunningDraftStatus::Draft)
        ->and(Interaction::query()->count())->toBe(0);
});

it('allows discarding the draft of an invoice that is now settled', function () {
    $this->draft->invoice->forceFill(['paid_total' => '1000.00', 'status' => 'paid'])->save();

    app(DismissDunning::class)->handle($this->draft->fresh());

    expect($this->draft->fresh()->status)->toBe(DunningDraftStatus::Dismissed);
});
