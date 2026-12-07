<div class="space-y-2 text-sm">
    @if ($error !== null)
        <p role="alert">{{ $error }}</p>
    @else
        <p>{{ __('backups.restore.source', ['name' => $preview['name'], 'date' => $preview['date']]) }}</p>

        @if ($preview['documents'] === [] && $preview['payments'] === 0)
            <p>{{ __('backups.restore.no_loss') }}</p>
        @else
            <p>{{ __('backups.restore.losses', ['payments' => $preview['payments'], 'documents' => count($preview['documents'])]) }}</p>
            @if ($preview['documents'] !== [])
                <p class="font-medium">{{ implode(', ', $preview['documents']) }}</p>
                <p>{{ __('backups.restore.reenter') }}</p>
            @endif
        @endif
    @endif
</div>
