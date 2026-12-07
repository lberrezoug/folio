{{-- Glass style: the search moved to the sidebar, the "New" menu stays in the top bar. --}}
@if (\App\Settings\AppearanceSettings::currentStyle() === \App\Enums\InterfaceStyle::Glass)
    @include('filament.new-menu', ['inTopbar' => true])
@endif
