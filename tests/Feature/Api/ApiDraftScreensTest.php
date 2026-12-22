<?php

use App\Filament\Resources\Missions\Pages\ViewMission;
use App\Filament\Resources\Quotes\Pages\ListQuotes;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\Mission;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => $this->actingAs(missionOwner()));

/** Quote created by the API, with its prepared mission. */
function screenQuote(bool $accepted = false): SalesDocument
{
    $quote = SalesDocument::factory()->hasLines(1);
    $quote = ($accepted ? $quote->accepted() : $quote)->create(['subject' => '<b>Subject</b>']);
    SalesDocument::query()->whereKey($quote->id)->update(['api_token_name' => 'Other <i>program</i>']);
    PreparedMission::factory()->for($quote, 'quote')->create(['title' => '<script>x</script>', 'tasks' => [['id' => (string) Str::uuid(), 'title' => 'Task <u>one</u>']]]);

    return $quote->fresh();
}

function preparedAction(string $name): TestAction
{
    return TestAction::make($name)->schemaComponent('prepared-mission', schema: 'infolist');
}

it('shows where a draft comes from, always escaped', function () {
    $quote = screenQuote();

    Livewire::test(ListQuotes::class)->assertSee('Other <i>program</i>')->assertDontSeeHtml('<i>program</i>');
    Livewire::test(ViewQuote::class, ['record' => $quote->id])
        ->assertSee(__('api.origin.label'))->assertSee('Other <i>program</i>')->assertSee('Task <u>one</u>')
        ->assertDontSeeHtml('<i>program</i>')->assertDontSeeHtml('<script>x</script>')->assertDontSeeHtml('<u>one</u>');
});

it('says nothing on a quote or a mission created by hand', function () {
    Livewire::test(ViewQuote::class, ['record' => SalesDocument::factory()->create()->id])
        ->assertDontSee(__('api.origin.label'))->assertDontSee(__('sales.prepared_mission.section'));
    Livewire::test(ViewMission::class, ['record' => Mission::factory()->create()->id])->assertDontSee(__('api.origin.label'));
});

it('shows the token on a mission', function () {
    $mission = Mission::factory()->create();
    $mission->forceFill(['api_token_name' => 'Other program'])->save();

    Livewire::test(ViewMission::class, ['record' => $mission->id])->assertSee('Other program');
});

it('creates the waiting mission from the quote page', function () {
    $quote = screenQuote(accepted: true);
    Mission::factory()->for($quote->company)->for($quote, 'quote')->create();

    Livewire::test(ViewQuote::class, ['record' => $quote->id])->callAction(preparedAction('createPreparedMission'));

    expect(Mission::query()->where('title', '<script>x</script>')->sole()->tasks)->toHaveCount(1)
        ->and(PreparedMission::query()->count())->toBe(0);
});

it('deletes a preparation, not the quote', function () {
    $quote = screenQuote();

    Livewire::test(ViewQuote::class, ['record' => $quote->id])->callAction(preparedAction('deletePreparedMission'));

    expect(PreparedMission::query()->count())->toBe(0)
        ->and($quote->fresh())->not->toBeNull()
        ->and(Activity::query()->where('event', 'prepared mission deleted')->count())->toBe(1);
});

it('hides the actions from those who may not use them', function () {
    $quote = screenQuote();
    Livewire::test(ViewQuote::class, ['record' => $quote->id])->assertDontSee(__('sales.prepared_mission.create'))->assertSee(__('sales.prepared_mission.delete'));

    // Sales: writes quotes, only reads missions.
    $this->actingAs(User::factory()->sales()->withAppAuthentication()->create());
    Livewire::test(ViewQuote::class, ['record' => screenQuote(accepted: true)->id])
        ->assertDontSee(__('sales.prepared_mission.create'))->assertSee(__('sales.prepared_mission.delete'));

    $this->actingAs(User::factory()->readOnlyAdmin()->withAppAuthentication()->create());
    Livewire::test(ViewQuote::class, ['record' => $quote->id])->assertSee(__('sales.prepared_mission.section'))->assertDontSee(__('sales.prepared_mission.delete'));
});
