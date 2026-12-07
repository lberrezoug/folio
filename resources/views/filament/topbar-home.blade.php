{{-- Glass style: the dashboard is a pill next to the logo instead of a sidebar item. --}}
@if (\App\Settings\AppearanceSettings::currentStyle() === \App\Enums\InterfaceStyle::Glass)
    @php($active = request()->routeIs(\App\Filament\Pages\Dashboard::getRouteName()))
    <a href="{{ \App\Filament\Pages\Dashboard::getUrl() }}" @class(['fo-topbar-home', 'is-active' => $active]) @if ($active) aria-current="page" @endif>
        @svg('folio-home', 'fo-topbar-home-icon')
        <span>{{ \App\Filament\Pages\Dashboard::getNavigationLabel() }}</span>
    </a>
@endif
