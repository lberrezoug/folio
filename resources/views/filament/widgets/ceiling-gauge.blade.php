<x-filament-widgets::widget>
    <section class="fo-card fo-gauge" aria-labelledby="fo-gauge-title">
        <div class="fo-gauge-top">
            <div>
                <h2 id="fo-gauge-title" class="fo-gauge-label">{{ __('dashboard.ceiling.title', ['year' => (int) $year]) }}</h2>
                <p class="fo-gauge-total fo-num">{{ $total }} <span>DA</span>
                    @if ($trend !== null)
                        <span @class(['fo-trend', 'fo-trend-up' => $trend >= 0, 'fo-trend-down' => $trend < 0]) title="{{ __('dashboard.ceiling.trend', ['year' => (int) $year - 1]) }}">{{ $trend >= 0 ? '+' : '' }}{{ $trend }} %</span>
                    @endif
                </p>
                <p class="fo-gauge-note">
                    {{ __('dashboard.ceiling.of_ceiling', ['percent' => $percent, 'ceiling' => $ceiling]) }}
                    @if ($projection !== null)
                        {{ __('dashboard.ceiling.projection_before') }}
                        <span @class(['fo-num', 'fo-tone-text-'.$projectionLevel->getColor() => $projectionLevel !== \App\Enums\CeilingLevel::Ok])>{{ $projection }}</span>
                        {{ __('dashboard.ceiling.projection_after') }}
                    @endif
                </p>
            </div>
            <dl class="fo-gauge-side">
                <div>
                    <dt>{{ __('dashboard.ceiling.remaining') }}</dt>
                    <dd @class(['fo-num', 'fo-tone-text-danger' => $exceeded])>{{ $exceeded ? __('dashboard.ceiling.exceeded') : $remaining }}</dd>
                </div>
                <div>
                    <dt>{{ __('dashboard.ceiling.ifu') }}</dt>
                    <dd class="fo-num">{{ $ifu }}</dd>
                    @if ($ifuIsMinimum)
                        <dd class="fo-gauge-hint">{{ __('dashboard.ceiling.ifu_minimum') }}</dd>
                    @endif
                </div>
            </dl>
        </div>

        <div
            class="fo-gauge-track fo-tone-{{ $level->getColor() }}"
            role="meter"
            aria-label="{{ __('dashboard.ceiling.meter_label') }}"
            aria-valuemin="0"
            aria-valuemax="100"
            aria-valuenow="{{ $fillWidth }}"
            aria-valuetext="{{ __('dashboard.ceiling.meter_text', ['percent' => $percent]) }}"
        >
            @if ($projection !== null)
                <div class="fo-gauge-projection" style="width: {{ $projectionWidth }}%"></div>
            @endif
            <div class="fo-gauge-fill" style="width: {{ $fillWidth }}%"></div>
            <div class="fo-gauge-mark fo-gauge-mark-warning" style="inset-inline-start: {{ $warningPercent }}%" aria-hidden="true"></div>
            <div class="fo-gauge-mark fo-gauge-mark-danger" style="inset-inline-start: {{ $dangerPercent }}%" aria-hidden="true"></div>
        </div>
        <div class="fo-gauge-scale fo-num" aria-hidden="true">
            <span style="inset-inline-start: 0">0</span>
            <span class="fo-gauge-scale-mid" style="inset-inline-start: {{ $warningPercent }}%"><strong class="fo-tone-text-warning">{{ __('dashboard.ceiling.alert', ['percent' => $warningPercent]) }}</strong>{{ $warningAmount }}</span>
            <span class="fo-gauge-scale-end"><strong class="fo-tone-text-danger">{{ __('dashboard.ceiling.alert', ['percent' => $dangerPercent]) }}</strong>{{ $dangerAmount }}</span>
        </div>
    </section>
</x-filament-widgets::widget>
