{{-- Total, legal mentions (with the amount in words) and payment details. Expects $totalLine and an
     optional $termsView. Beside the total, the payment details stay in the column of the mentions
     when they come first. --}}
@php($termsView ??= null)
@if ($wordsBeside)
    <table class="summary">
        <tr>
            <td class="words">
@if ($termsView && $paymentFirst)
@include($termsView)
@endif
@include('pdf.partials.legal')
            </td>
            <td class="total"><div class="amount">{{ $totalLine }}</div></td>
        </tr>
    </table>
@if ($termsView && ! $paymentFirst)
@include($termsView)
@endif
@else
    <div class="total">{{ $totalLine }}</div>

@if ($termsView && $paymentFirst)
@include($termsView)
@endif
@include('pdf.partials.legal')
@if ($termsView && ! $paymentFirst)
@include($termsView)
@endif
@endif
