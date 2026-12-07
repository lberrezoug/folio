<?php

use App\Filament\Pages\HelpPage;
use App\Models\User;
use App\Support\Help\HelpCatalog;
use App\Support\Help\UserGuide;
use Filament\Facades\Filament;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function helpOwner(): User
{
    return User::factory()->withAppAuthentication()->create();
}

it('redirects an anonymous visitor to the login', function () {
    $this->get(HelpPage::getUrl())->assertRedirect();
    $this->get(route('help.capture', ['name' => 'connexion.png']))->assertRedirect();
});

it('does not show the help to an account without two-factor authentication', function () {
    $this->actingAs(User::factory()->create())->get(HelpPage::getUrl())->assertRedirect();
});

it('shows the help topics by theme to the owner and the accountant', function (bool $accountant) {
    $user = $accountant ? User::factory()->accountant()->withAppAuthentication()->create() : helpOwner();

    $this->actingAs($user)->get(HelpPage::getUrl())->assertOk()
        ->assertSee('Prospection')
        ->assertSee('Ventes et facturation')
        ->assertSee('Premier lancement')
        ->assertSee(HelpPage::getUrl(['sujet' => 'sales/dunning']), false);
})->with(['owner' => false, 'accountant' => true]);

it('strips raw HTML and dangerous links from the markdown', function () {
    $html = UserGuide::render("## Titre\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))\n\n<b onclick=\"x()\">gras</b>");

    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('javascript:')
        ->and($html)->not->toContain('onclick');
});

it('gives an id to each level 2 heading', function () {
    expect(UserGuide::render("## Premier lancement\n\ntexte"))->toContain('id="premier-lancement"');
});

it('rewrites images to the authenticated screenshots route', function () {
    $html = UserGuide::render('![Connexion](captures/connexion.png)');

    expect($html)->toContain(route('help.capture', ['name' => 'connexion.png'], false));
});

it('leaves external images untouched', function () {
    $html = UserGuide::render('![x](https://exemple.test/a.png)');

    expect($html)->toContain('https://exemple.test/a.png');
});

it('serves an existing screenshot to a fully set up account', function () {
    $this->actingAs(helpOwner())
        ->get(route('help.capture', ['name' => 'connexion.png']))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');
});

it('refuses a screenshot to an account without two-factor authentication', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('help.capture', ['name' => 'connexion.png']))
        ->assertForbidden();
});

it('refuses screenshot names outside the list', function (string $name) {
    $response = $this->actingAs(helpOwner())->get('/aide/captures/'.$name);

    // 404 from the route or fallback redirect (encoded slash): never the file.
    expect($response->getStatusCode())->toBeIn([302, 404]);
})->with(['.env', '..%2F.env', 'guide.md', 'Connexion.PNG', 'a b.png', 'inexistante.png']);

describe('help catalog', function () {
    it('has every written topic in French and English, with the same screenshots', function () {
        $written = 0;

        foreach (HelpCatalog::ids() as $id) {
            $fr = HelpCatalog::path('fr', $id);
            $en = HelpCatalog::path('en', $id);
            expect(is_file($fr))->toBe(is_file($en), "{$id}: French and English must both exist or both be missing");

            if (is_file($fr)) {
                $written++;
                preg_match_all('/\(captures\/([^)]+)\)/', (string) file_get_contents($fr), $frCaptures);
                preg_match_all('/\(captures\/([^)]+)\)/', (string) file_get_contents($en), $enCaptures);
                expect($enCaptures[1])->toBe($frCaptures[1]);

                foreach ($frCaptures[1] as $name) {
                    expect(base_path(UserGuide::CAPTURES.'/'.$name))->toBeFile();
                }
            }
        }

        expect($written)->toBe(23);
    });

    it('has no help file outside the catalog', function () {
        foreach (['fr', 'en'] as $locale) {
            foreach (glob(resource_path("help/{$locale}/*/*.md")) ?: [] as $file) {
                $id = str_replace([resource_path("help/{$locale}/"), '.md'], '', $file);
                expect(HelpCatalog::ids())->toContain($id);
            }
        }
    });

    it('keeps the task template in every French task topic', function () {
        foreach (HelpCatalog::ids() as $id) {
            $markdown = HelpCatalog::markdown($id);

            if ($markdown === null || $id === 'start/glossary') {
                continue;
            }

            expect($markdown)->toContain('**À quoi ça sert**')->toContain('**Étapes**')->toContain('**Pièges**');
        }
    });

    it('labels every topic and theme in French and English', function () {
        foreach (['fr', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach (HelpCatalog::ids() as $id) {
                expect(HelpCatalog::label($id))->not->toStartWith('help.topics.');
            }
        }
    });

    it('links every listed topic, shows none as coming soon, and refuses ids outside the catalog', function () {
        expect(HelpCatalog::exists('sales/catalogue'))->toBeTrue()
            ->and(HelpCatalog::markdown('../../.env'))->toBeNull()
            ->and(HelpCatalog::markdown('sales/../../../.env'))->toBeNull();

        $page = $this->actingAs(helpOwner())->get(HelpPage::getUrl())->assertOk()->assertDontSee(__('help.soon'));

        foreach (HelpCatalog::ids() as $id) {
            $page->assertSee(HelpPage::getUrl(['sujet' => $id]), false);
        }
    });

    it('opens one topic with a link back, in the user language', function () {
        $this->actingAs(helpOwner());

        $this->get(HelpPage::getUrl(['sujet' => 'sales/dunning']))->assertOk()
            ->assertSee('Relances')
            ->assertSee('fo-settings-back', false);

        $this->get(HelpPage::getUrl(['sujet' => 'nope/nope']))->assertOk()->assertSee(__('help.unknown'));

        app()->setLocale('en');
        expect(HelpCatalog::markdown('sales/dunning'))->toBe(file_get_contents(HelpCatalog::path('en', 'sales/dunning')));
        app()->setLocale('de');
        expect(HelpCatalog::markdown('sales/dunning'))->toBe(file_get_contents(HelpCatalog::path('fr', 'sales/dunning')));
    });

    it('ships the help outside docs/, which the production image excludes', function () {
        expect(HelpCatalog::path('fr', 'start/first-steps'))->toStartWith(resource_path())
            ->and(UserGuide::CAPTURES)->not->toStartWith('docs/')
            ->and((string) file_get_contents(base_path('.dockerignore')))->not->toMatch('#^resources#m');
    });
});

it('reaches the help from the user menu, not from the sidebar, for the accountant too', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());

    expect(HelpPage::shouldRegisterNavigation())->toBeFalse();
    $this->get('/app')->assertOk()->assertSee(HelpPage::getUrl(), false)->assertSee(__('help.user_menu'));
});
