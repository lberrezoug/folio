<x-filament-widgets::widget>
    <x-filament::section :heading="__('revenue_book.widget.heading')" :description="__('revenue_book.widget.description')">
        <x-slot name="afterHeader">
            <label class="sr-only" for="revenue-year">{{ __('revenue_book.year') }}</label>
            <x-filament::input.wrapper>
                <x-filament::input.select id="revenue-year" wire:model.live="year">
                    @foreach ($years as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </x-slot>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <caption class="sr-only">{{ __('revenue_book.widget.caption', ['year' => $this->year]) }}</caption>
                <thead>
                    <tr class="text-left">
                        <th scope="col" class="py-2 pe-4 font-medium">{{ __('revenue_book.widget.month') }}</th>
                        <th scope="col" class="py-2 pe-4 text-end font-medium">{{ __('revenue_book.widget.collected') }}</th>
                        <th scope="col" class="py-2 pe-4 text-end font-medium">{{ __('revenue_book.widget.cumulative') }}</th>
                        <th scope="col" class="py-2 pe-4 text-end font-medium">{{ __('revenue_book.widget.ifu', ['rate' => $rate]) }}</th>
                        <th scope="col" class="py-2 text-end font-medium">{{ __('revenue_book.widget.remaining') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr class="border-t border-gray-200 dark:border-white/10">
                            <th scope="row" class="py-2 pe-4 text-left font-normal">{{ $row['label'] }}</th>
                            <td class="py-2 pe-4 text-end tabular-nums">{{ $row['collected'] }}</td>
                            <td class="py-2 pe-4 text-end tabular-nums">{{ $row['cumulative'] }}</td>
                            <td class="py-2 pe-4 text-end tabular-nums">{{ $row['ifu'] }}</td>
                            <td class="py-2 text-end tabular-nums">{{ $row['remaining'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <dl class="mt-4 grid gap-2 text-sm sm:grid-cols-3">
            <div>
                <dt class="text-gray-500 dark:text-gray-400">{{ __('revenue_book.widget.year_total') }}</dt>
                <dd class="font-semibold tabular-nums">{{ $total }}</dd>
            </div>
            <div>
                <dt class="text-gray-500 dark:text-gray-400">{{ __('revenue_book.widget.ifu_due') }}</dt>
                <dd class="font-semibold tabular-nums">{{ $ifuDue }}</dd>
            </div>
            <div>
                <dt class="text-gray-500 dark:text-gray-400">{{ __('revenue_book.widget.remaining_total') }}</dt>
                <dd @class(['font-semibold tabular-nums', 'text-danger-600 dark:text-danger-400' => $ceilingExceeded])>
                    {{ $remaining }}
                    @if ($ceilingExceeded)
                        — {{ __('revenue_book.widget.ceiling_exceeded') }}
                    @endif
                </dd>
            </div>
        </dl>
    </x-filament::section>
</x-filament-widgets::widget>
