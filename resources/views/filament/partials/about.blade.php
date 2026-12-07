@php
    $version = (string) config('folio.version');
@endphp
<div class="fo-about">
    <h2 class="fo-about-title">Folio</h2>
    <p class="fo-about-tagline">{{ __('about.tagline') }}</p>
    <dl class="fo-about-list">
        <dt>{{ __('about.version') }}</dt>
        <dd>{{ $version === 'dev' ? __('about.development') : $version }}</dd>

        <dt>{{ __('about.repository') }}</dt>
        <dd><a href="{{ config('folio.repository') }}" target="_blank" rel="noopener noreferrer">{{ config('folio.repository') }}</a></dd>

        <dt>{{ __('about.license') }}</dt>
        <dd>{{ config('folio.license') }}</dd>

        <dt>{{ __('about.author') }}</dt>
        <dd>{{ config('folio.author.name') }}</dd>

        <dt>{{ __('about.website') }}</dt>
        <dd><a href="{{ config('folio.author.website') }}" target="_blank" rel="noopener noreferrer">{{ config('folio.author.website') }}</a></dd>
    </dl>
</div>
