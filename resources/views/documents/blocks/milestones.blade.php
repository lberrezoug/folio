@include('documents.blocks.partials.heading')
@if ($items !== [])
<table class="steps"><tr>
@foreach ($items as $item)
@if (! $loop->first)
<td class="gap"></td>
@endif
<td><div class="stepd">{{ $item['when'] }}</div>{{ $item['what'] }}</td>
@endforeach
</tr></table>
@endif
