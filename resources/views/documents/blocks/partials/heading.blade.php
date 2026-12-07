@if (filled((string) $heading))
<div class="sec"><span class="secn">{{ $sectionNumber ?? '' }}</span></div>
<h1>{{ $heading }}</h1>
@endif
