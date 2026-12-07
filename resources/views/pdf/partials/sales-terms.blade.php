    @if ($paymentTerms || $bankLines)
        <div class="terms">
            <div>{{ __('client_documents.sales.payment_terms') }}</div>
            {{-- One line each, as typed: a bullet or a dash is the user's choice. --}}
            @foreach ($paymentTerms as $term)
                <div class="term">{{ $term }}</div>
            @endforeach
            @foreach ($bankLines as $line)
                <div>{{ $line }}</div>
            @endforeach
        </div>
    @endif
