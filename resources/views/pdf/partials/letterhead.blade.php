    @if ($isDraft)
        <div class="draft">{{ __('client_documents.common.draft_watermark') }}</div>
    @endif

    <table class="header">
        @if ($logo && $logoPosition === 'center')
            <tr class="logo-row">
                <td class="logo-cell"><img class="logo" src="{{ $logo }}" alt=""></td>
            </tr>
        @endif
        <tr>
            @if ($logo && $logoPosition === 'left')
                <td class="logo-cell" style="width: 60mm;"><img class="logo" src="{{ $logo }}" alt=""></td>
            @endif
            <td class="identity">
                <div class="identity-name">{{ $identityName }}</div>
                @if (filled($activity))
                    <div>{{ $activity }}</div>
                @endif
                @foreach ([...$contactLines, ...$legalLines] as $line)
                    <div class="muted">{{ $line }}</div>
                @endforeach
            </td>
            @if ($logo && $logoPosition === 'right')
                <td class="logo-cell" style="width: 60mm; text-align: right;"><img class="logo" src="{{ $logo }}" alt=""></td>
            @endif
        </tr>
    </table>
