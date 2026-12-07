@auth
    @php($tabs = \App\Filament\Support\MobileTabs::tabs())
    @php($newItems = \App\Filament\Support\NewMenu::items())
    <nav class="fo-tabbar" aria-label="{{ __('navigation.quick') }}">
        @foreach ($tabs as $tab)
            <a href="{{ $tab['url'] }}" @class(['fo-tab', 'is-active' => $tab['active']]) @if ($tab['active']) aria-current="page" @endif>
                <span class="fo-tab-icon">
                    <x-filament::icon :icon="$tab['icon']" class="size-6" aria-hidden="true" />
                    @if (filled($tab['badge']))
                        <span class="fo-tab-badge fo-num">{{ $tab['badge'] }}<span class="sr-only"> {{ __('navigation.pending') }}</span></span>
                    @endif
                </span>
                <span class="fo-tab-label">{{ $tab['label'] }}</span>
            </a>
        @endforeach

        @if ($newItems !== [])
            <x-filament::dropdown placement="top-end" teleport class="fo-tab-dropdown">
                <x-slot name="trigger">
                    <button type="button" class="fo-tab">
                        <span class="fo-tab-icon">
                            <x-filament::icon icon="folio-plus" class="size-6" aria-hidden="true" />
                        </span>
                        <span class="fo-tab-label">{{ __('navigation.new') }}</span>
                    </button>
                </x-slot>

                <x-filament::dropdown.list>
                    @foreach ($newItems as $item)
                        <x-filament::dropdown.list.item :href="$item['url']" tag="a">
                            {{ $item['label'] }}
                        </x-filament::dropdown.list.item>
                    @endforeach
                </x-filament::dropdown.list>
            </x-filament::dropdown>
        @endif
    </nav>
@endauth
