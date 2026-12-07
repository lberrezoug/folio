{{-- Stamp and signature image of the identity, at the end of the document, where the layout puts it. --}}
@if (filled($stamp) && $stampPosition !== 'none')
    <div class="stamp" style="margin-top: 6mm; text-align: {{ $stampAlign }};"><img class="stamp-image" src="{{ $stamp }}" alt="" style="max-width: {{ $stampBox[0] }}mm; max-height: {{ $stampBox[1] }}mm;"></div>
@endif
