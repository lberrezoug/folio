<?php

use App\Filament\Pages\Settings\ManageFiscal;
use App\Filament\Widgets\TodoToday;
use App\Settings\FiscalSettings;
use App\Support\FiscalCalendar;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

function setFiscalDeadlines(array $list): void
{
    $settings = app(FiscalSettings::class);
    $settings->deadlines = $list;
    $settings->save();
}

it('has no deadline by default', function () {
    expect(app(FiscalSettings::class)->deadlines)->toBe([])
        ->and(app(FiscalCalendar::class)->upcoming(CarbonImmutable::parse('2026-06-15')))->toBe([]);
});

it('announces a deadline within its notice period, not before, not after', function (string $today, bool $shown) {
    setFiscalDeadlines([['label' => 'Déclaration IFU', 'day' => 20, 'month' => 6, 'notice_days' => 15]]);

    $upcoming = app(FiscalCalendar::class)->upcoming(CarbonImmutable::parse($today));

    expect(count($upcoming) === 1)->toBe($shown);
})->with([
    'the day before the notice period' => ['2026-06-04', false],
    'first day of the notice period' => ['2026-06-05', true],
    'the deadline day' => ['2026-06-20', true],
    'the day after' => ['2026-06-21', false],
]);

it('rolls over to the next year once the deadline has passed', function () {
    setFiscalDeadlines([['label' => 'CASNOS', 'day' => 10, 'month' => 1, 'notice_days' => 30]]);

    $upcoming = app(FiscalCalendar::class)->upcoming(CarbonImmutable::parse('2026-12-20'));

    expect($upcoming[0]['date']->toDateString())->toBe('2027-01-10')
        ->and($upcoming[0]['days_left'])->toBe(21);
});

it('clamps February 30 to the last day of the month', function () {
    setFiscalDeadlines([['label' => 'Test', 'day' => 30, 'month' => 2, 'notice_days' => 10]]);

    $upcoming = app(FiscalCalendar::class)->upcoming(CarbonImmutable::parse('2027-02-20'));

    expect($upcoming[0]['date']->toDateString())->toBe('2027-02-28');
});

it('sorts by date', function () {
    setFiscalDeadlines([
        ['label' => 'B', 'day' => 25, 'month' => 6, 'notice_days' => 30],
        ['label' => 'A', 'day' => 20, 'month' => 6, 'notice_days' => 30],
    ]);

    $labels = array_column(app(FiscalCalendar::class)->upcoming(CarbonImmutable::parse('2026-06-10')), 'label');

    expect($labels)->toBe(['A', 'B']);
});

it('adds upcoming deadlines to the "À faire aujourd\'hui" list', function () {
    $this->actingAs(missionOwner());
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));

    Livewire::test(TodoToday::class)->assertDontSee('Déclaration IFU');

    setFiscalDeadlines([['label' => 'Déclaration IFU', 'day' => 20, 'month' => 6, 'notice_days' => 15]]);

    Livewire::test(TodoToday::class)->assertSee('Déclaration IFU')->assertSee('20/06/2026')->assertSee('Dans 5 j');
});

it('lets the owner enter their deadlines', function () {
    $this->actingAs(missionOwner());

    Livewire::test(ManageFiscal::class)
        ->fillForm(['deadlines' => [['label' => 'CASNOS', 'day' => 31, 'month' => 3, 'notice_days' => 20]]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(FiscalSettings::class)->deadlines[0]['label'])->toBe('CASNOS');
});

it('refuses an out-of-range month or day', function () {
    $this->actingAs(missionOwner());

    Livewire::test(ManageFiscal::class)
        ->fillForm(['deadlines' => [['label' => 'X', 'day' => 32, 'month' => 13, 'notice_days' => 10]]])
        ->call('save')
        ->assertHasFormErrors();
});
