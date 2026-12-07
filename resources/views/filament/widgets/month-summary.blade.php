<x-filament-widgets::widget>
    <section class="fo-card" aria-labelledby="fo-month-title">
        <h2 id="fo-month-title" class="fo-card-title">{{ $month }}</h2>
        <div class="fo-kpis">
            @foreach ($kpis as $kpi)
                <div @class(['fo-kpi', 'fo-kpi-with-ring' => array_key_exists('ring', $kpi)])>
                    <p class="fo-kpi-label">{{ $kpi['label'] }}</p>
                    @if (array_key_exists('ring', $kpi))
                        @include('filament.widgets.partials.ring', ['percent' => $kpi['ring'], 'label' => $kpi['value'], 'caption' => $kpi['ring_caption']])
                        <p class="fo-kpi-note">{{ $kpi['note'] }}</p>
                    @else
                        <p class="fo-kpi-value fo-num">{{ $kpi['value'] }}</p>
                        <p @class(['fo-kpi-note', 'fo-tone-text-'.$kpi['tone'] => $kpi['tone'] !== null])>{{ $kpi['note'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    </section>
</x-filament-widgets::widget>
