@include('documents.blocks.partials.heading')
@if (filled((string) $intro))
<p>{{ $intro }}</p>
@endif
@if ($pricing !== null && $pricing->lines !== [])
<table class="grid">
<thead><tr><th>{{ __('client_documents.common.col_description') }}</th><th class="num">{{ __('client_documents.common.col_quantity') }}</th><th class="num">{{ __('client_documents.common.col_unit') }}</th><th class="num">{{ __('client_documents.common.col_unit_price') }}</th><th class="num">{{ __('client_documents.common.col_total') }}</th></tr></thead>
<tbody>
@foreach ($pricing->lines as $line)
<tr><td>{{ $line['description'] }}</td><td class="num">{{ $line['quantity'] }}</td><td class="num">{{ $line['unit'] }}</td><td class="num">{{ $line['unit_price'] }}</td><td class="num">{{ $line['total'] }}</td></tr>
@endforeach
</tbody>
</table>
<table class="total"><tr><td>{{ __('client_documents.proposal.total') }}</td><td class="num">{{ $pricing->total }}</td></tr></table>
<p class="small">{{ \Illuminate\Support\Str::ucfirst($pricing->totalInWords) }}.@if ($translatedWords)<br>{{ \Illuminate\Support\Str::ucfirst($translatedWords) }}.@endif<br>{{ $vatMention }}@if ($translatedVat)<br>{{ $translatedVat }}.@endif@if (filled((string) $note)) {{ $note }}@endif</p>
@else
<p class="small">{{ __('client_documents.proposal.prices_in_quote') }}</p>
@endif
