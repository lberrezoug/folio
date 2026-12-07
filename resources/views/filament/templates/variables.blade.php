@php
    /**
     * Variable picker: search, collapsible categories, insertion at the cursor.
     * Braces are written by VariableCatalog::snippet(): Blade would read a
     * literal "}}" as the end of an echo.
     *
     * @var list<array{id: string, label: string, items: list<array{key: string, label: string, example: string, snippet: string}>}> $groups
     * @var list<string> $relevant
     */
    $payload = ['groups' => $groups, 'relevant' => $relevant];
@endphp

<style>
    .fvp-mobile-only { display: block; }
    .fvp-sr { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
    .fvp-panel { display: none; flex-direction: column; gap: .75rem; position: fixed; inset: 0; z-index: 45; padding: 1rem; background: #fff; color: var(--gray-900); overflow: hidden; }
    .fvp-panel--open { display: flex; }
    .fvp-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
    .fvp-title { font-size: .95rem; font-weight: 600; margin: 0; }
    .fvp-close { min-height: 2.75rem; min-width: 2.75rem; border-radius: .5rem; border: 1px solid var(--gray-300); background: transparent; color: inherit; cursor: pointer; }
    .fvp-search { width: 100%; min-height: 2.75rem; padding: .5rem .75rem; border-radius: .5rem; border: 1px solid var(--gray-300); background: #fff; color: inherit; font-size: 1rem; }
    .fvp-switch { display: flex; align-items: center; gap: .5rem; min-height: 2.75rem; font-size: .875rem; cursor: pointer; }
    .fvp-list { flex: 1 1 auto; min-height: 0; overflow-y: auto; margin: 0 -.25rem; padding: 0 .25rem; overscroll-behavior: contain; }
    .fvp-group { border-bottom: 1px solid var(--gray-200); }
    .fvp-group-title { margin: 0; font-size: .875rem; }
    .fvp-group-btn { display: flex; width: 100%; align-items: center; justify-content: space-between; gap: .5rem; min-height: 2.75rem; padding: .25rem .25rem; background: transparent; border: 0; color: inherit; font-weight: 600; cursor: pointer; text-align: start; }
    .fvp-count { font-weight: 400; font-size: .75rem; color: var(--gray-500); }
    .fvp-chevron { transition: transform .15s ease; flex: none; }
    .fvp-chevron--open { transform: rotate(90deg); }
    .fvp-items { list-style: none; margin: 0 0 .5rem; padding: 0; }
    .fvp-item { display: block; width: 100%; padding: .5rem .5rem; border: 0; border-radius: .5rem; background: transparent; color: inherit; text-align: start; cursor: pointer; min-height: 2.75rem; }
    .fvp-item:hover { background: var(--gray-100); }
    .fvp-item-label { display: block; font-size: .875rem; }
    .fvp-item-code { display: inline-block; max-width: 100%; margin-top: .125rem; padding: 0 .25rem; border-radius: .25rem; background: var(--gray-100); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .75rem; overflow-wrap: anywhere; }
    .fvp-item-example { display: block; margin-top: .125rem; font-size: .75rem; color: var(--gray-500); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .fvp-empty { font-size: .875rem; color: var(--gray-500); padding: .5rem 0; }
    .fvp-link { background: transparent; border: 0; padding: 0; color: var(--primary-600); text-decoration: underline; cursor: pointer; font: inherit; }
    .fvp button:focus-visible, .fvp input:focus-visible { outline: 2px solid var(--primary-600); outline-offset: 2px; }
    .dark .fvp-panel { background: var(--gray-900); color: #fff; }
    .dark .fvp-search { background: var(--gray-800); border-color: rgb(255 255 255 / .2); }
    .dark .fvp-close { border-color: rgb(255 255 255 / .2); }
    .dark .fvp-group { border-color: rgb(255 255 255 / .1); }
    .dark .fvp-item:hover, .dark .fvp-item-code { background: rgb(255 255 255 / .08); }
    .dark .fvp-count, .dark .fvp-item-example, .dark .fvp-empty { color: var(--gray-400); }
    .dark .fvp-link { color: var(--primary-400); }
    .dark .fvp button:focus-visible, .dark .fvp input:focus-visible { outline-color: var(--primary-400); }
    @media (min-width: 1024px) {
        .fvp-mobile-only { display: none; }
        /* The container creates no box: the panel sticks within the height of the grid cell. */
        .fvp { display: contents; }
        .fvp-panel { display: flex; position: sticky; inset: auto; top: 5rem; z-index: auto; max-height: min(34rem, calc(100vh - 6.5rem)); padding: .75rem; border: 1px solid var(--gray-200); border-radius: .75rem; background: #fff; }
        .dark .fvp-panel { border-color: rgb(255 255 255 / .1); }
        .fvp-close { display: none; }
        /* Taller input area: the panel has room to stay visible while scrolling. */
        [data-rich-editor-key] .tiptap { min-height: 28rem; }
    }
    @media (prefers-reduced-motion: reduce) { .fvp-chevron { transition: none; } }
</style>

<div
    class="fvp"
    wire:key="variable-picker-{{ md5(implode(',', $relevant)) }}"
    x-data="{
        ...@js($payload),
        query: '',
        all: false,
        expanded: {},
        drawer: false,
        desktop: window.matchMedia('(min-width: 1024px)'),
        target: 'body',
        status: '',
        init() {
            this.expanded[this.groups[0]?.id] = true
            this.desktop.addEventListener('change', () => { if (this.desktop.matches) this.drawer = false })
        },
        opener: null,
        openDrawer() {
            if (this.desktop.matches) return
            this.opener = document.activeElement
            this.drawer = true
            this.$nextTick(() => this.$refs.search.focus())
        },
        closeDrawer(restoreFocus = true) {
            this.drawer = false
            if (restoreFocus) this.$nextTick(() => this.opener?.focus?.())
        },
        norm(s) { return String(s).normalize('NFD').replace(/\p{M}/gu, '').toLowerCase() },
        get restricted() { return this.relevant.length < this.groups.length },
        get visible() {
            const q = this.norm(this.query.trim())
            return this.groups
                .filter((g) => this.all || !this.restricted || this.relevant.includes(g.id))
                .map((g) => ({
                    ...g,
                    items: q === '' ? g.items : g.items.filter((i) => this.norm(i.snippet + ' ' + i.label).includes(q)),
                }))
                .filter((g) => g.items.length > 0)
        },
        get total() { return this.visible.reduce((n, g) => n + g.items.length, 0) },
        isOpen(id) { return this.query.trim() !== '' || !!this.expanded[id] },
        toggle(id) { this.expanded[id] = !this.expanded[id] },
        track(e) {
            if (e.target.closest?.('[data-rich-editor-key]')) this.target = 'body'
            else if (e.target.matches?.('input[id$=\'.subject\']')) this.target = 'subject'
        },
        async insert(item) {
            const inserted = this.insertAtCursor(item.snippet)
            if (!inserted) await this.copy(item.snippet)
            if (this.drawer) this.closeDrawer(!inserted)
            this.status = (inserted ? @js(__('templates.picker.inserted')) : @js(__('templates.picker.copied'))).replace(':snippet', () => item.snippet)
        },
        insertAtCursor(text) {
            if (this.target === 'subject') {
                const input = document.querySelector('input[id$=\'.subject\']')
                if (input && !input.disabled && !input.readOnly) {
                    const start = input.selectionStart ?? input.value.length
                    const end = input.selectionEnd ?? start
                    input.value = input.value.slice(0, start) + text + input.value.slice(end)
                    input.dispatchEvent(new Event('input', { bubbles: true }))
                    input.focus()
                    input.setSelectionRange(start + text.length, start + text.length)
                    return true
                }
            }
            const root = document.querySelector('[data-rich-editor-key]')
            const editor = root && window.Alpine ? window.Alpine.$data(root)?.getEditor?.() : null
            if (editor && editor.isEditable) {
                editor.chain().focus().insertContent(text).run()
                return true
            }
            return false
        },
        async copy(text) {
            try { await navigator.clipboard.writeText(text) } catch (e) {
                const area = document.createElement('textarea')
                area.value = text
                area.setAttribute('readonly', '')
                area.style.position = 'fixed'
                area.style.opacity = '0'
                document.body.appendChild(area)
                area.select()
                try { document.execCommand('copy') } catch (e2) {}
                area.remove()
            }
            window.FilamentNotification && new window.FilamentNotification().title(@js(__('templates.picker.copied_title'))).body(text).success().duration(2500).send()
        },
    }"
    x-on:open-variable-picker.window="openDrawer()"
    x-on:focusin.window="track($event)"
    x-on:keydown.escape.window="if (drawer) closeDrawer()"
>
    <div class="fvp-sr" role="status" aria-live="polite" x-text="status"></div>

    <section
        class="fvp-panel"
        x-bind:class="{ 'fvp-panel--open': drawer }"
        aria-labelledby="fvp-title"
        x-bind:role="drawer ? 'dialog' : null"
        x-bind:aria-modal="drawer ? 'true' : null"
        x-trap.noscroll="drawer"
    >
        <div class="fvp-head">
            <h2 id="fvp-title" class="fvp-title">{{ __('templates.picker.title') }}</h2>
            <button type="button" class="fvp-close" x-on:click="closeDrawer()" aria-label="{{ __('templates.picker.close') }}">✕</button>
        </div>

        <p class="fvp-empty" style="margin:0">{{ __('templates.picker.hint') }}</p>

        <div>
            <label for="fvp-search" class="fvp-sr">{{ __('templates.picker.search_label') }}</label>
            <input id="fvp-search" x-ref="search" type="search" class="fvp-search" placeholder="{{ __('templates.picker.search_placeholder') }}" autocomplete="off" x-model="query">
        </div>

        <label class="fvp-switch" x-show="restricted">
            <input type="checkbox" x-model="all">
            {{ __('templates.picker.all') }}
        </label>

        <p class="fvp-sr" role="status" aria-live="polite" x-text="(total > 1 ? @js(__('templates.picker.shown_many')) : @js(__('templates.picker.shown_one'))).replace(':count', total)"></p>

        <div class="fvp-list">
            <template x-for="group in visible" x-bind:key="group.id">
                <div class="fvp-group">
                    <h3 class="fvp-group-title">
                        <button type="button" class="fvp-group-btn" x-on:click="toggle(group.id)" x-bind:aria-expanded="isOpen(group.id) ? 'true' : 'false'" x-bind:aria-controls="'fvp-g-' + group.id">
                            <span>
                                <span x-text="group.label"></span>
                                <span class="fvp-count" x-text="'(' + group.items.length + ')'"></span>
                            </span>
                            <svg class="fvp-chevron" x-bind:class="{ 'fvp-chevron--open': isOpen(group.id) }" width="16" height="16" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd"/></svg>
                        </button>
                    </h3>
                    <ul class="fvp-items" x-bind:id="'fvp-g-' + group.id" x-show="isOpen(group.id)">
                        <template x-for="item in group.items" x-bind:key="item.snippet">
                            <li>
                                <button type="button" class="fvp-item" x-on:click="insert(item)" x-bind:aria-label="@js(__('templates.picker.insert_aria')).replace(':label', () => item.label).replace(':snippet', () => item.snippet)">
                                    <span class="fvp-item-label" x-text="item.label"></span>
                                    <code class="fvp-item-code" x-text="item.snippet"></code>
                                    <span class="fvp-item-example" x-show="item.example !== ''" x-text="@js(__('templates.picker.example')).replace(':example', () => item.example)"></span>
                                </button>
                            </li>
                        </template>
                    </ul>
                </div>
            </template>

            <p class="fvp-empty" x-show="total === 0">
                {{ __('templates.picker.no_match') }}
                <template x-if="restricted && !all">
                    <button type="button" class="fvp-link" x-on:click="all = true">{{ __('templates.picker.search_all') }}</button>
                </template>
            </p>
        </div>
    </section>
</div>
