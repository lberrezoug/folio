@include('documents.blocks.partials.heading')
@if (filled((string) $intro))
<p>{{ $intro }}</p>
@endif
@if ($rows !== [])
<table class="grid">
<thead><tr><th style="width: 24%;">{{ __('client_documents.proposal.phase') }}</th><th>{{ __('client_documents.proposal.content') }}</th><th style="width: 24%;">{{ __('client_documents.proposal.deliverable') }}</th><th class="num" style="width: 12%;">{{ __('client_documents.proposal.duration') }}</th></tr></thead>
<tbody>
@foreach ($rows as $row)
<tr><td class="ph"><span class="phn">{{ $row['number'] }}</span> {{ $row['name'] }}</td><td>{{ $row['content'] }}</td><td>{{ $row['deliverable'] }}</td><td class="num">{{ $row['duration'] }}</td></tr>
@endforeach
</tbody>
</table>
@endif
