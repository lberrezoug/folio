{{-- Minutes of a meeting: every value is escaped here, the result is used as is by the PDF. --}}
<p>{{ __('client_documents.meeting.held_on', ['date' => $heldOn, 'contact' => $contact, 'company' => $company]) }}</p>

@if (! empty($minutes['participants']))
    <p><strong>{{ __('client_documents.meeting.participants') }}</strong></p>
    <ul>
        @foreach ($minutes['participants'] as $row)
            <li>{{ $row['name'] }}@if (! empty($row['role'])) ({{ $row['role'] }})@endif</li>
        @endforeach
    </ul>
@endif

@foreach (['context', 'need', 'goal', 'constraints', 'next_step'] as $key)
    @if (! empty($minutes[$key]))
        <p><strong>{{ __('client_documents.meeting.'.$key) }}</strong><br>{!! nl2br(e($minutes[$key])) !!}</p>
    @endif
@endforeach

@if (! empty($minutes['decisions']))
    <p><strong>{{ __('client_documents.meeting.decisions') }}</strong></p>
    <ul>
        @foreach ($minutes['decisions'] as $row)
            <li>{{ $row['text'] }}</li>
        @endforeach
    </ul>
@endif

@if (! empty($minutes['actions']))
    <p><strong>{{ __('client_documents.meeting.actions') }}</strong></p>
    <ul>
        @foreach ($minutes['actions'] as $row)
            <li>{{ $row['what'] }}@if (! empty($row['owner'])) - {{ $row['owner'] }}@endif @if (! empty($row['due_on'])) - {{ \Carbon\CarbonImmutable::parse($row['due_on'])->format('d/m/Y') }}@endif</li>
        @endforeach
    </ul>
@endif
