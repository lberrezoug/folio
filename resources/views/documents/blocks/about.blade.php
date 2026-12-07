@include('documents.blocks.partials.heading')
@if (filled((string) $body))
<div class="body">{{ $body }}</div>
@endif
@if ($points !== [])
<table class="grid">
<tbody>
@foreach ($points as $point)
<tr><td class="ph" style="width: 32%;">{{ $point['title'] }}</td><td>{{ $point['text'] }}</td></tr>
@endforeach
</tbody>
</table>
@endif
@if (filled($contactLine) || filled($legalLine))
<p class="small">{{ $contactLine }}@if (filled($contactLine) && filled($legalLine))<br>@endif{{ $legalLine }}</p>
@endif
