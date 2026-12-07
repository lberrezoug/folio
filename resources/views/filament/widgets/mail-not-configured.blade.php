<x-filament-widgets::widget>
    <div class="fo-banner fo-tone-warning" role="status">
        <x-filament::icon icon="folio-mail" class="size-5 shrink-0" aria-hidden="true" />
        <span class="fo-banner-text">{{ __('dashboard.mail_not_configured.text') }}</span>
        <a class="fo-banner-link" href="{{ \App\Filament\Pages\Settings\ManageMail::getUrl() }}">{{ __('dashboard.mail_not_configured.link') }}</a>
    </div>
</x-filament-widgets::widget>
