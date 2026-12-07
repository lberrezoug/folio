{{-- One box of a free layout: everything printed here is escaped, the style string is built from
     bounded numbers, validated colors and enum fonts (App\Pdf\FreeLayoutRenderer). The content
     stays on one line: the box keeps line breaks (pre-line), so template whitespace would show. --}}
<div id="el-{{ $block['id'] }}" class="fe" style="{{ $block['style'] }}">@foreach ($block['lines'] as $line)<div{!! $line['style'] ? ' style="'.e($line['style']).'"' : '' !!}>{{ $line['text'] }}</div>@endforeach @if ($block['image'])<img src="{{ $block['image'] }}" alt="" style="{{ $block['imageStyle'] }}">@endif</div>
