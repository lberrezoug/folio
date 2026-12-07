<?php

namespace App\Providers\Filament;

use App\Enums\InterfaceStyle;
use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\HelpPage;
use App\Filament\Pages\Settings\SettingsIndex;
use App\Filament\Support\GlassNavigation;
use App\Filament\Support\SettingsMenu;
use App\Http\Controllers\DocumentLayoutPreviewController;
use App\Http\Controllers\DocumentPreviewController;
use App\Http\Controllers\DocumentVersionDownloadController;
use App\Http\Middleware\ApplyUserLocale;
use App\Settings\AppearanceSettings;
use App\Support\Auth\FolioEmailAuthentication;
use App\Support\Branding\PanelBranding;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Enums\GlobalSearchPosition;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('app')
            ->path('app')
            ->brandName('Folio')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->login(Login::class)
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable(), FolioEmailAuthentication::make()],
                isRequired: true,
            )
            ->profile(EditProfile::class, isSimple: false)
            // Settings logo (text "Folio" if there is none), read at display time.
            ->brandLogo(fn (): ?string => app(PanelBranding::class)->logoUrl())
            ->darkModeBrandLogo(fn (): ?string => app(PanelBranding::class)->logoUrl(dark: true))
            ->brandLogoHeight('2.25rem')
            ->favicon(fn (): ?string => app(PanelBranding::class)->faviconUrl())
            // Compiled theme (resources/css/filament/app/theme.css) bundling the interface fonts,
            // served by Folio itself (CSP). The owner picks one in Settings > Appearance.
            ->viteTheme('resources/css/filament/app/theme.css')
            ->font(fn (): string => AppearanceSettings::currentFont()->family(), provider: LocalFontProvider::class)
            ->darkMode()
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.interface-style'))
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn (): View => view('filament.topbar-home'))
            // "Nouveau" menu next to the search (creations the user may do).
            // Glass style: search in the sidebar (Ctrl/Cmd K), the "New" menu stays in the top bar.
            ->globalSearch(position: fn (): GlobalSearchPosition => AppearanceSettings::currentStyle() === InterfaceStyle::Glass ? GlobalSearchPosition::Sidebar : GlobalSearchPosition::Topbar)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn (): View => view('filament.new-menu'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): View => view('filament.new-menu-glass'))
            // Read-only accounts are told so at the top of every page.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): View => view('filament.read-only-notice'))
            // Floating tab bar on phones and tablets (hidden from lg up by the theme).
            ->renderHook(PanelsRenderHook::LAYOUT_END, fn (): View => view('filament.mobile-tabs'))
            // Settings screens live outside the sidebar: user menu entry and a link back to the list.
            ->userMenuItems([
                'settings' => Action::make('settings')
                    ->label(fn (): string => __('settings_menu.user_menu'))
                    ->icon('folio-gear')
                    ->url(fn (): string => SettingsIndex::getUrl())
                    // Negative sort: right after Profile, before the theme switcher.
                    ->sort(-2),
                'help' => Action::make('help')
                    ->label(fn (): string => __('help.user_menu'))
                    ->icon('folio-help')
                    ->url(fn (): string => HelpPage::getUrl())
                    ->sort(-1),
                'about' => Action::make('about')
                    ->label(fn (): string => __('about.user_menu'))
                    ->icon('folio-info')
                    // A window, not a page: public information about the software, for every account.
                    ->modalHeading(fn (): string => __('about.title'))
                    ->modalContent(fn (): View => view('filament.partials.about'))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(fn (): string => __('about.close'))
                    ->modalWidth(Width::Large)
                    ->sort(0),
            ])
            ->renderHook(PanelsRenderHook::PAGE_START, fn (): View => view('filament.settings-back'), scopes: SettingsMenu::classes())
            ->sidebarCollapsibleOnDesktop()
            ->collapsibleNavigationGroups()
            ->maxContentWidth(Width::ScreenTwoExtraLarge)
            ->navigationGroups([
                // Client journey: from the request to the payment, then the work delivered. Glass
                // style: each section is an item with an icon. Sections are open by default and
                // stay collapsible by hand.
                NavigationGroup::make(fn (): string => __('themes.prospecting'))
                    ->icon(fn (): ?string => GlassNavigation::isGlass() ? 'folio-target' : null),
                NavigationGroup::make(fn (): string => __('themes.sales'))
                    ->icon(fn (): ?string => GlassNavigation::isGlass() ? 'folio-receipt' : null),
                NavigationGroup::make(fn (): string => __('themes.missions'))
                    ->icon(fn (): ?string => GlassNavigation::isGlass() ? 'folio-briefcase' : null),
            ])
            ->colors([
                // Hand-written scales (Color::hex() regenerates lighter ones). Primary: the accent
                // chosen in Settings > Appearance. Gray: cool ink scale (#14233A text, #F4F6FB page).
                'primary' => AppearanceSettings::currentAccent()->scale(),
                'gray' => [
                    50 => 'rgb(244, 246, 251)',
                    100 => 'rgb(235, 239, 246)',
                    200 => 'rgb(220, 227, 238)',
                    300 => 'rgb(195, 205, 220)',
                    400 => 'rgb(141, 154, 174)',
                    500 => 'rgb(90, 106, 128)',
                    600 => 'rgb(69, 84, 106)',
                    700 => 'rgb(51, 66, 88)',
                    800 => 'rgb(34, 49, 74)',
                    900 => 'rgb(17, 27, 45)',
                    950 => 'rgb(11, 18, 32)',
                ],
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
                'info' => Color::Sky,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            // Interface language of the signed-in user, also on Livewire requests (persistent).
            ->middleware([ApplyUserLocale::class], isPersistent: true)
            // Panel routes outside Filament pages. Filament only enforces two-factor authentication
            // on its pages: these routes get it here, explicitly.
            ->authenticatedRoutes(function (): void {
                Route::middleware(EnsureMultiFactorAuthenticationIsEnabled::class)->group(function (): void {
                    Route::get('/documents/{document}/apercu.pdf', DocumentPreviewController::class)
                        ->name('documents.preview');
                    Route::get('/apercu-modele.pdf', DocumentLayoutPreviewController::class)
                        ->name('layouts.preview');
                    Route::get('/documents/versions/{version}/pdf', DocumentVersionDownloadController::class)
                        ->name('documents.versions.download');
                });
            });
    }
}
