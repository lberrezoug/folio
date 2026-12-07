{{-- Topic columns shared by the Settings and Help pages: $sections = list of blocks, each with
     columns {key, label, icon, items: [{label, url|null}]}; an item without url is "coming soon". --}}
@foreach ($sections as $block)
    <section class="fo-topics" aria-labelledby="fo-topics-{{ $block['key'] }}">
        @if (filled($block['label'] ?? null))
            <h2 id="fo-topics-{{ $block['key'] }}" class="fo-topics-title">{{ $block['label'] }}</h2>
        @endif

        <div class="fo-topics-grid">
            @foreach ($block['columns'] as $column)
                <div class="fo-topic fo-theme-{{ $column['key'] }}">
                    <h3 class="fo-topic-head">
                        <x-filament::icon :icon="$column['icon']" class="size-5" aria-hidden="true" />
                        {{ $column['label'] }}
                    </h3>
                    <ul class="fo-topic-links" role="list">
                        @foreach ($column['items'] as $item)
                            <li>
                                @if ($item['url'] !== null)
                                    <a href="{{ $item['url'] }}" class="fo-topic-link">{{ $item['label'] }}</a>
                                @else
                                    <span class="fo-topic-link is-soon" title="{{ __('help.soon_hint') }}">
                                        {{ $item['label'] }}
                                        <span class="fo-topic-soon">{{ __('help.soon') }}</span>
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </section>
@endforeach
