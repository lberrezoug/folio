<x-filament-widgets::widget>
    <section class="fo-card" aria-labelledby="fo-collections-title">
        <div class="fo-card-head">
            <div>
                <h2 id="fo-collections-title" class="fo-card-title">{{ __('dashboard.collections.title') }}</h2>
                <span class="fo-card-meta">{{ __('dashboard.collections.meta', ['year' => $year]) }} · <span class="fo-num">{{ $total }}</span></span>
            </div>
            @if ($peak !== null)
                <span class="fo-chip fo-chip-success">@svg('heroicon-m-arrow-trending-up', 'fo-chip-icon'){{ __('dashboard.collections.peak', ['month' => $peak]) }}</span>
            @endif
        </div>
        <div class="fo-bars" aria-hidden="true">
            @foreach ($bars as $bar)
                <div @class(['fo-bar-col', 'is-current' => $bar['current'], 'is-future' => $bar['future']])>
                    <span class="fo-bar-value fo-num">{{ $bar['short'] }}</span>
                    <div class="fo-bar" style="height: {{ $bar['height'] }}%"></div>
                    <span class="fo-bar-month">{{ $bar['initial'] }}</span>
                </div>
            @endforeach
        </div>
        {{-- A hidden table does not clip its rows: the wrapper does. --}}
        <div class="sr-only">
            <table>
                <caption>{{ __('dashboard.collections.caption', ['year' => $year]) }}</caption>
                <tbody>
                    @foreach ($bars as $bar)
                        <tr><th scope="row">{{ $bar['name'] }}</th><td>{{ $bar['amount'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</x-filament-widgets::widget>
