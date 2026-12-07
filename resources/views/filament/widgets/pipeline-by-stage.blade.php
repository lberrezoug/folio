<x-filament-widgets::widget>
    <section class="fo-card" aria-labelledby="fo-pipeline-title">
        <div class="fo-card-head">
            <h2 id="fo-pipeline-title" class="fo-card-title">
                <a href="{{ $boardUrl }}" class="fo-card-title-link">{{ __('dashboard.pipeline.title') }}</a>
            </h2>
            <span class="fo-card-meta fo-num">{{ __('dashboard.pipeline.weighted', ['amount' => $weighted]) }}</span>
        </div>
        @if ($stages === [])
            <p class="fo-empty">{{ __('dashboard.pipeline.empty') }}</p>
        @else
            <div class="fo-pipeline-body">
            <ul class="fo-stages" role="list">
                @foreach ($stages as $stage)
                    <li>
                        <div class="fo-stage-line">
                            <span>{{ $stage['name'] }} <span class="fo-muted">({{ $stage['count'] }})</span></span>
                            <span class="fo-num fo-stage-amount">{{ $stage['amount'] }}</span>
                        </div>
                        <div class="fo-stage-track" aria-hidden="true">
                            <div class="fo-stage-fill" style="width: {{ $stage['width'] }}%; opacity: {{ 0.55 + 0.45 * ($loop->count > 1 ? $loop->index / ($loop->count - 1) : 1) }}"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($chance !== null)
                @include('filament.widgets.partials.ring', ['percent' => $chance, 'label' => $chance.' %', 'caption' => __('dashboard.pipeline.chance')])
                <p class="sr-only">{{ __('dashboard.pipeline.chance_detail', ['amount' => $open]) }}</p>
            @endif
            </div>
        @endif
    </section>
</x-filament-widgets::widget>
