<x-filament-panels::page>
    <x-filament::section>
        <div class="space-y-3 text-sm">
            <p>{{ __('settings.data_export.page.intro') }}</p>
            <ul class="list-disc ps-6 space-y-1">
                <li><strong>json/</strong> {{ __('settings.data_export.page.json') }}</li>
                <li><strong>csv/</strong> {{ __('settings.data_export.page.csv') }}</li>
                <li><strong>fichiers/</strong> {{ __('settings.data_export.page.files') }}</li>
            </ul>
            <p>{{ __('settings.data_export.page.clear_text') }}</p>
            <p>{{ __('settings.data_export.page.keep') }}</p>
        </div>
    </x-filament::section>
</x-filament-panels::page>
