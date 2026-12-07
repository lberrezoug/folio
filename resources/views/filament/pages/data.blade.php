<x-filament-panels::page>
    {{-- Refreshed on its own while a reset is queued or running. --}}
    <div class="space-y-6" @if (($reset['state'] ?? null) === \App\Support\Data\ResetState::PENDING) wire:poll.10s @endif>
        @if ($reset !== null)
            <x-filament::section>
                <p class="text-sm" role="status">{{ __('data.reset.state.'.$reset['state']) }} {{ $reset['message'] }}</p>
            </x-filament::section>
        @endif

        <x-filament::section :heading="__('data.demo.heading')">
            <div class="space-y-2 text-sm">
                <p>{{ __('data.demo.help') }}</p>
                @unless ($available)
                    <p>{{ __('data.demo.not_empty') }}</p>
                @endunless
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('data.reset.heading')">
            <div class="space-y-2 text-sm">
                <p>{{ __('data.reset.erased') }}</p>
                <p>{{ __('data.reset.kept') }}</p>
                <p class="font-medium">{{ __('data.reset.retention') }}</p>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
