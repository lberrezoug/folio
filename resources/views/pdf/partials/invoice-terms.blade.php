    <div class="terms">
        <div>{{ $paymentLine }}</div>
        @foreach ($bankLines as $line)
            <div>{{ $line }}</div>
        @endforeach
        @if ($number)
            <div>{{ __('client_documents.invoice.transfer_reference', ['number' => $number]) }}</div>
        @endif
        {{-- One line each, as typed: a bullet or a dash is the user's choice. --}}
        @foreach ($paymentTerms as $term)
            <div class="term">{{ $term }}</div>
        @endforeach
    </div>
