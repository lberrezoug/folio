<?php

use App\Filament\Pages\Settings\ManageIdentity;
use App\Models\User;
use App\Settings\IdentitySettings;
use App\Support\Activities\ActivityCatalog;
use App\Templates\ContextBuilder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
});

it('offers the 1559 official ANAE service activities in 110 groups and 7 domains, each translated in every language', function () {
    $activities = ActivityCatalog::all();

    expect($activities)->toHaveCount(1559)
        ->and(ActivityCatalog::groups())->toHaveCount(110)
        ->and(ActivityCatalog::domains())->toHaveCount(7)
        ->and(ActivityCatalog::exists('080100'))->toBeFalse();

    foreach (array_keys((array) config('locales.available')) as $locale) {
        foreach ($activities as $code => $activity) {
            expect(trans('activities.codes.'.$code, [], $locale))->not->toBe('activities.codes.'.$code)
                ->and(trans('activities.groups.'.$activity['group'], [], $locale))->not->toBe('activities.groups.'.$activity['group']);
        }

        foreach (ActivityCatalog::domains() as $domain) {
            expect(trans('activities.domains.'.$domain, [], $locale))->not->toBe('activities.domains.'.$domain);
        }
    }
});

it('keeps each activity in its group and each group in its domain', function () {
    foreach (ActivityCatalog::all() as $code => $activity) {
        expect($code)->toMatch('/^\d{6}$/')
            ->and(substr($code, 0, 4))->toBe(substr($activity['group'], 0, 4))
            ->and(substr($activity['group'], 0, 2))->toBe(substr((string) ActivityCatalog::domainOf($code), 0, 2));
    }
});

it('finds the detailed activities by code or by label, accents ignored', function () {
    expect(ActivityCatalog::search('021409'))->toBe(['Services numériques et activités connexes' => ['021409' => "021409 - Consultant en systèmes d'information"]])
        ->and(collect(ActivityCatalog::search('securite informatique'))->flatten()->all())->toContain('021316 - Ingénieur sécurité informatique')
        ->and(ActivityCatalog::label('021002'))->toBe('Architecte de solutions cloud')
        ->and(collect(ActivityCatalog::search('0214'))->flatten()->keys()->all())->not->toContain('010214');

    expect(array_keys(ActivityCatalog::search('0214')))->toBe(['Services numériques et activités connexes']);
});

it('saves one main activity and up to four secondary activities', function () {
    Livewire::test(ManageIdentity::class)
        ->fillForm([
            'main_activity' => '021409',
            'secondary_activities' => ['021915', '021403', '021316', '021002'],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(IdentitySettings::class)->refresh();

    expect($settings->main_activity)->toBe('021409')
        ->and($settings->secondary_activities)->toBe(['021915', '021403', '021316', '021002'])
        ->and($settings->activityCodes())->toBe(['021409', '021915', '021403', '021316', '021002']);
});

it('refuses a fifth secondary activity', function () {
    Livewire::test(ManageIdentity::class)
        ->fillForm([
            'main_activity' => '021409',
            'secondary_activities' => ['021915', '021403', '021316', '021002', '072104'],
        ])
        ->call('save')
        ->assertHasFormErrors(['secondary_activities']);
});

it('refuses an unknown code and the main activity repeated as secondary', function () {
    Livewire::test(ManageIdentity::class)
        ->fillForm(['main_activity' => '021400'])
        ->call('save')
        ->assertHasFormErrors(['main_activity']);

    Livewire::test(ManageIdentity::class)
        ->fillForm(['main_activity' => '021409', 'secondary_activities' => ['021409']])
        ->call('save')
        ->assertHasFormErrors(['secondary_activities']);
});

it('prints the free-text label, or else the official label of the main activity', function () {
    $settings = app(IdentitySettings::class);
    $settings->main_activity = '072104';
    $settings->activity = null;
    $settings->save();

    expect($settings->displayActivity())->toBe('Photographe')
        ->and(app(ContextBuilder::class)->forSettings()['parametres']['activite'] ?? null)->toBe('Photographe')
        ->and(app(ContextBuilder::class)->forSettings()['parametres']['activite_code'] ?? null)->toBe('072104');

    $settings->activity = 'Photographe de mariage';
    $settings->save();

    expect($settings->displayActivity())->toBe('Photographe de mariage');
});

it('keeps the official label in the documents language for an English-speaking user', function () {
    $settings = app(IdentitySettings::class);
    $settings->main_activity = '072104';
    $settings->activity = null;
    $settings->save();

    app()->setLocale('en');

    expect(app(ContextBuilder::class)->forSettings()['parametres']['activite'] ?? null)->toBe('Photographe');
});
