@if ($items !== [])
<table class="kpis"><tr>
@foreach ($items as $item)
@if (! $loop->first)
<td class="gap"></td>
@endif
<td><div class="kpi">{{ $item['value'] }}</div><div class="kpil">{{ $item['label'] }}</div></td>
@endforeach
</tr></table>
@endif
