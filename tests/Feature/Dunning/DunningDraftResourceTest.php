<?php

use App\Filament\Resources\DunningDrafts\DunningDraftResource;
use App\Filament\Resources\DunningDrafts\Pages\ListDunningDrafts;
use App\Mail\DunningMail;
use App\Models\DunningDraft;
use App\Models\Invoice;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

it('lists the dunning drafts to validate and allows reviewing then sending', function () {
    Mail::fake();
    $this->actingAs(missionOwner());
    $draft = DunningDraft::factory()->for(Invoice::factory()->issued()->create(['total' => '1000.00']))->create();

    Livewire::test(ListDunningDrafts::class)
        ->assertCanSeeTableRecords([$draft])
        ->callAction(TestAction::make('send')->table($draft), ['to' => 'a@example.test', 'subject' => 'Objet', 'body' => 'Texte'])
        ->assertHasNoActionErrors();

    Mail::assertQueued(DunningMail::class);
});

it('closes dunning to the accountant', function () {
    $this->actingAs(missionOwner(accountant: true));
    $draft = DunningDraft::factory()->for(Invoice::factory()->issued()->create(['total' => '1000.00']))->create();

    $this->get(DunningDraftResource::getUrl('index'))->assertForbidden();
    expect(auth()->user()->can('update', $draft))->toBeFalse();
});

it('shows the number of drafts to validate in the menu', function () {
    $this->actingAs(missionOwner());
    DunningDraft::factory()->for(Invoice::factory()->issued()->create(['total' => '1000.00']))->create();

    expect(DunningDraftResource::getNavigationBadge())->toBe('1');
});
