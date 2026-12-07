{{-- Title, dates and client block. Expects $heading, $headingType, $meta, $numberMeta and an
     optional $subtitle. --}}
@php($subtitle ??= null)
@php($title = $showTitleNumber ? $heading : $headingType)
@php($meta = $showTitleNumber ? $meta : [$numberMeta, ...$meta])
@if ($layoutStyle === 'detailed')
    <table class="title">
        <tr>
            @if ($titleAlign !== 'left')
                <td class="rule"><div></div></td>
            @endif
            <td class="heading">{{ $title }}</td>
            @if ($titleAlign !== 'right')
                <td class="rule"><div></div></td>
            @endif
        </tr>
    </table>
    @if ($subtitle)
        <div class="subtitle muted">{{ $subtitle }}</div>
    @endif

    <table class="parties">
        <tr>
            @if ($clientPosition === 'right')
                <td class="dates">
@include('pdf.partials.dates')
                </td>
            @endif
            <td class="party">
@include('pdf.partials.client')
            </td>
            @if ($clientPosition !== 'right')
                <td class="dates">
@include('pdf.partials.dates')
                </td>
            @endif
        </tr>
    </table>
@else
    @if ($titleAlign === 'auto')
        <table class="title">
            <tr>
                <td class="heading">
                    {{ $title }}
                    @if ($subtitle)
                        <div class="muted">{{ $subtitle }}</div>
                    @endif
                </td>
                <td class="dates">
@include('pdf.partials.dates')
                </td>
            </tr>
        </table>
    @else
        <table class="title stacked">
            <tr>
                <td class="heading">
                    {{ $title }}
                    @if ($subtitle)
                        <div class="muted">{{ $subtitle }}</div>
                    @endif
                </td>
            </tr>
            <tr>
                <td class="dates">
@include('pdf.partials.dates')
                </td>
            </tr>
        </table>
    @endif

@include('pdf.partials.client')
@endif
