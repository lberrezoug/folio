{{-- Ring gauge: $percent (0-100, null = no data), $label (centre), $caption (below). --}}
@php($value = $percent === null ? 0 : max(0, min(100, (float) $percent)))
<div class="fo-ring" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $value }}" aria-label="{{ $caption }}">
    <svg viewBox="0 0 120 120" aria-hidden="true">
        <circle class="fo-ring-track" cx="60" cy="60" r="50" pathLength="100"></circle>
        <circle class="fo-ring-fill" cx="60" cy="60" r="50" pathLength="100" stroke-dasharray="{{ $value }} 100"></circle>
    </svg>
    <div class="fo-ring-centre">
        <span class="fo-ring-value fo-num">{{ $label }}</span>
        <span class="fo-ring-caption">{{ $caption }}</span>
    </div>
</div>
