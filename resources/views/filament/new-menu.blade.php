{{-- Classic style: next to the search; glass style: before the user menu (new-menu-glass). --}}
@if (\App\Settings\AppearanceSettings::currentStyle() !== \App\Enums\InterfaceStyle::Glass || ($inTopbar ?? false))
@php($items = \App\Filament\Support\NewMenu::items())
@if ($items !== [])
    <x-filament::dropdown placement="bottom-end" teleport class="fo-new-menu">
        <x-slot name="trigger">
            <x-filament::button icon="folio-plus" size="sm">{{ __('navigation.new') }}</x-filament::button>
        </x-slot>

        <x-filament::dropdown.list>
            @foreach ($items as $item)
                <x-filament::dropdown.list.item :href="$item['url']" tag="a">
                    {{ $item['label'] }}
                </x-filament::dropdown.list.item>
            @endforeach
        </x-filament::dropdown.list>
    </x-filament::dropdown>
@endif
@endif
