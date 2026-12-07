{{--
    PDF preview of the document, page by page. The PDF comes from the preview route (real
    rendering engine) and is drawn by pdf.js. When editing, the draft is saved 1.5 s after the
    last input (the viewer emits "fdp-autosave"), then the preview reloads.
--}}
@assets
<script type="module" src="{{ asset('js/document-preview.js') }}?v={{ $assetVersion }}"></script>
<style>
    .fdp { position: sticky; top: 5rem; }
    /* Page of a finalized document: the preview does not follow scrolling and keeps a reading width. */
    .fdp-lecture { position: static; max-width: 44rem; margin-inline: auto; }
    .fdp-lecture .fdp-pages { max-height: 80vh; }
    .fdp-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; margin-bottom: .5rem; font-size: .8125rem; }
    .fdp-bar [data-tone="ok"] { color: rgb(4 120 87); }
    .fdp-bar [data-tone="warn"] { color: rgb(180 83 9); font-weight: 600; }
    .fdp-bar [data-tone="error"] { color: rgb(190 18 60); font-weight: 600; }
    .dark .fdp-bar [data-tone="ok"] { color: rgb(110 231 183); }
    .dark .fdp-bar [data-tone="warn"] { color: rgb(252 211 77); }
    .dark .fdp-bar [data-tone="error"] { color: rgb(253 164 175); }
    .fdp-pages { max-height: calc(100vh - 11rem); overflow-y: auto; padding: .75rem; border-radius: .75rem; background: rgb(226 232 240); }
    .dark .fdp-pages { background: rgb(30 41 59); }
    .fdp-page { display: block; width: 100%; height: auto; background: #fff; box-shadow: 0 1px 4px rgb(0 0 0 / .25); }
    .fdp-label { margin: .25rem 0 .75rem; text-align: center; font-size: .75rem; color: rgb(71 85 105); }
    .dark .fdp-label { color: rgb(203 213 225); }
</style>
@endassets

<div
    class="fdp @if (! $autosave) fdp-lecture @endif"
    wire:ignore
    data-document-preview
    data-preview-url="{{ $url }}"
    data-preview-i18n="{{ json_encode(trans('documents.preview.js'), JSON_UNESCAPED_UNICODE) }}"
    @if ($autosave)
    data-autosave="1"
    x-data
    x-on:fdp-autosave="$wire.autosave()"
    @endif
>
    <div class="fdp-bar" aria-live="polite">
        <strong>{{ __('documents.preview.title') }}</strong>
        <span data-preview-status>{{ __('documents.preview.loading') }}</span>
        <span data-preview-fields></span>
    </div>
    <div class="fdp-pages" data-preview-pages tabindex="0" aria-label="{{ __('documents.preview.pages_label') }}"></div>
</div>
