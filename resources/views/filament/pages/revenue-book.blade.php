<x-filament-panels::page>
    <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
        <label>
            <span class="fi-fo-field-label-content">{{ __('revenue_book.year') }}</span>
            <select wire:model.live="year" aria-label="{{ __('revenue_book.year') }}" class="fi-select-input">
                @foreach ($years as $option)
                    <option value="{{ $option }}">{{ $option }}</option>
                @endforeach
            </select>
        </label>
        <label>
            <span class="fi-fo-field-label-content">{{ __('revenue_book.month') }}</span>
            <select wire:model.live="month" aria-label="{{ __('revenue_book.month') }}" class="fi-select-input">
                <option value="">{{ __('revenue_book.whole_year') }}</option>
                @foreach (range(1, 12) as $number)
                    <option value="{{ $number }}">{{ __('revenue_book.months.'.$number) }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <x-filament::section>
        <table class="fi-ta-table" style="width: 100%;">
            <thead>
                <tr><th>{{ __('revenue_book.columns.date') }}</th><th>{{ __('revenue_book.columns.invoice') }}</th><th>{{ __('revenue_book.columns.client') }}</th><th>{{ __('revenue_book.columns.method') }}</th><th style="text-align: right;">{{ __('revenue_book.columns.amount') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>{{ $row['date'] }}</td><td>{{ $row['invoice'] }}</td><td>{{ $row['client'] }}</td>
                        <td>{{ $row['method'] }}</td><td style="text-align: right;">{{ $row['amount'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">{{ __('revenue_book.empty') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr><th colspan="4" style="text-align: left;">{{ __('revenue_book.total') }}</th><th style="text-align: right;">{{ $total }}</th></tr>
            </tfoot>
        </table>
    </x-filament::section>
</x-filament-panels::page>
