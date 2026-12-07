<x-filament-widgets::widget>
    <section class="fo-card fo-card-list" aria-labelledby="fo-todo-title">
        <div class="fo-card-head">
            <h2 id="fo-todo-title" class="fo-card-title">{{ __('dashboard.todo.title') }}</h2>
            @if ($total > 0)
                <span class="fo-card-meta fo-num">{{ trans_choice('dashboard.todo.count', $total) }}</span>
            @endif
        </div>

        @if ($items === [])
            <p class="fo-empty">{{ __('dashboard.todo.empty') }}</p>
        @else
            <ul class="fo-todo" role="list">
                @foreach ($items as $item)
                    <li>
                        @if ($item['url'])
                            <a href="{{ $item['url'] }}" class="fo-todo-row fo-tone-{{ $item['tone'] }}">
                        @else
                            <div class="fo-todo-row fo-tone-{{ $item['tone'] }}">
                        @endif
                            <span class="fo-todo-icon" aria-hidden="true">
                                <x-filament::icon :icon="$item['icon']" class="size-5" />
                            </span>
                            <span class="fo-todo-text">
                                <span class="fo-todo-title">{{ $item['title'] }}</span>
                                <span class="fo-todo-detail">{{ $item['detail'] }}</span>
                            </span>
                            <span class="fo-todo-badge">{{ $item['badge'] }}</span>
                        @if ($item['url'])
                            </a>
                        @else
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($total > count($items))
                <p class="fo-card-foot">{{ __('dashboard.todo.more', ['count' => $total - count($items)]) }}</p>
            @endif
        @endif
    </section>
</x-filament-widgets::widget>
