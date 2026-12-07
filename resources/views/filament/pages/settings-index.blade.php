<x-filament-panels::page>
    @if ($sections === [])
        <p class="fo-empty">{{ __('settings_menu.empty') }}</p>
    @else
        @include('filament.partials.topic-columns', ['sections' => $sections])
    @endif
</x-filament-panels::page>
