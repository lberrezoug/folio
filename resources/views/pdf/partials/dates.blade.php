{{-- Dates and references next to the title. Expects $meta. --}}
@if ($datesTable)
    <table class="meta">
        @foreach ($meta as $entry)
            <tr>
                <th>{{ $entry['label'] }}</th>
                <td>{{ $entry['value'] }}</td>
            </tr>
        @endforeach
    </table>
@else
    @foreach ($meta as $entry)
        <div>{{ $entry['line'] }}</div>
    @endforeach
@endif
