{{-- Marks the page with the interface style before the first paint (no flash). --}}
@if (\App\Settings\AppearanceSettings::currentStyle() === \App\Enums\InterfaceStyle::Glass)
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        document.documentElement.classList.add('fo-glass');
    </script>
@endif
