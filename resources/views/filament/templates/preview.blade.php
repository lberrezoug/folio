@if ($html !== null)
    <section id="template-preview" aria-label="{{ __('templates.preview.heading') }}" class="space-y-2">
        <h3 class="text-sm font-semibold">{{ __('templates.preview.label') }}</h3>

        @if ($subject !== null)
            <p class="text-sm"><span class="font-medium">{{ __('templates.preview.subject') }}</span> {{ $subject }}</p>
        @endif

        {{-- Already sanitized HTML (TemplateSource::sanitizeHtml), escaped in the attribute and isolated by sandbox. --}}
        <iframe
            title="{{ __('templates.preview.iframe_title') }}"
            sandbox
            srcdoc="{{ $html }}"
            class="h-96 w-full rounded-lg border border-gray-200 bg-white dark:border-white/10"
        ></iframe>
    </section>
@endif
