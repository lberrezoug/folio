<x-filament-panels::page>
    @if ($topic !== null)
        <a href="{{ \App\Filament\Pages\HelpPage::getUrl() }}" class="fo-settings-back">
            <x-filament::icon icon="heroicon-m-chevron-left" class="size-4" aria-hidden="true" />
            {{ __('help.back') }}
        </a>

        @if ($this->topicMarkdown() === null)
            <p class="fo-empty">{{ __('help.unknown') }}</p>
        @else
            <article class="fo-card fo-guide">
                {{ $this->getTopicHtml() }}
            </article>
        @endif
    @else
        @include('filament.partials.topic-columns', ['sections' => $this->getSections()])
    @endif
</x-filament-panels::page>
