    <div class="client">
        <div class="client-name">
            {{ match ($clientLabel) {
                'none' => $clientName,
                'client' => __('client_documents.common.client', ['name' => $clientName]),
                default => __('client_documents.client_label.'.$clientLabel, ['name' => $clientName]),
            } }}
        </div>
        @if ($clientAddress)
            <div>{{ $clientAddress }}</div>
        @endif
        @foreach ($clientIdLines as $line)
            <div>{{ $line }}</div>
        @endforeach
        @if ($attention)
            <div>{{ __('client_documents.common.attention', ['name' => $attention]) }}</div>
        @endif
    </div>
