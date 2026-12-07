<?php

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function aboutWindowHtml(string $locale = 'fr'): string
{
    app()->setLocale($locale);

    return view('filament.partials.about')->render();
}

it('has no About page: it is a window opened from the user menu', function () {
    expect(collect(Route::getRoutes())->contains(fn ($route): bool => str_contains($route->uri(), 'a-propos')))->toBeFalse();
});

it('offers the About window in the user menu of every role, in the language of the user', function (string $state, string $locale, string $label) {
    $user = User::factory()->{$state}()->withAppAuthentication()->create(['locale' => $locale]);

    $this->actingAs($user)->get('/app')->assertOk()->assertSee($label);
})->with(['owner' => 'accountant', 'read-only' => 'readOnlyAdmin', 'sales' => 'sales'])
    ->with([['fr', 'À propos'], ['en', 'About']]);

it('is a window mounted by an action of the user menu, not a link', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    $action = Filament::getPanel('app')->getUserMenuItems()['about'];

    expect($action->getUrl())->toBeNull()
        ->and($action->getSort())->toBe(0);
});

it('shows the version, the repository, the license, the author and the website', function () {
    config(['folio.version' => '1.14.0']);

    $html = aboutWindowHtml();

    expect($html)->toContain('1.14.0')
        ->toContain('https://github.com/lberrezoug/folio')
        ->toContain('MIT')
        ->toContain('Mohamed Lotfi Berrezoug')
        ->toContain('https://berrezoug-itconsulting.dz/');
});

it('says so when it runs a development build', function () {
    config(['folio.version' => 'dev']);

    expect(aboutWindowHtml())->toContain('version de développement')->not->toContain('>dev<')
        ->and(aboutWindowHtml('en'))->toContain('development build');
});

it('opens the links in a new tab without leaking the opener, and only to https addresses', function () {
    preg_match_all('/<a [^>]*>/', aboutWindowHtml(), $links);

    expect($links[0])->toHaveCount(2);

    foreach ($links[0] as $tag) {
        expect($tag)->toContain('target="_blank"')->toContain('rel="noopener noreferrer"')->toContain('href="https://');
    }
});

it('is written in French and in English', function (string $locale, array $texts) {
    $html = aboutWindowHtml($locale);

    foreach ($texts as $text) {
        expect($html)->toContain($text);
    }
})->with([
    ['fr', ['Créé par', 'Dépôt du code', 'Licence', 'Site web']],
    ['en', ['Created by', 'Source code', 'License', 'Website']],
]);

it('does not show anything about the installation', function () {
    $secrets = array_filter([
        (string) config('app.key'),
        (string) config('database.connections.'.config('database.default').'.password'),
        (string) config('mail.mailers.smtp.password'),
        // A real secret is long; a short value such as a development password may be an ordinary word of the page.
    ], fn (string $secret): bool => strlen($secret) >= 16);

    expect($secrets)->not->toBeEmpty();

    foreach ($secrets as $secret) {
        expect(aboutWindowHtml())->not->toContain($secret);
    }
});

it('declares the project information in one configuration file', function () {
    expect(config('folio.repository'))->toBe('https://github.com/lberrezoug/folio')
        ->and(config('folio.author.name'))->toBe('Mohamed Lotfi Berrezoug')
        ->and(config('folio.author.website'))->toBe('https://berrezoug-itconsulting.dz/')
        ->and(config('folio.license'))->toBe('MIT');
});
