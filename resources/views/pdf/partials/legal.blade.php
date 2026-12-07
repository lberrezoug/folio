{{-- Algerian legal mentions: French text, then its translation on a document in another language. --}}
<div class="mentions">
    @foreach ($legal as $mention)
        <div>{{ $mention['text'] }}</div>
        @if ($mention['translation'])
            <div class="muted">{{ $mention['translation'] }}</div>
        @endif
    @endforeach
</div>
