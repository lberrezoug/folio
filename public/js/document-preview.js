// PDF preview of a document, page by page, with self-hosted pdf.js.
// Module loaded from the same origin: compatible with the CSP (script-src 'self').
import * as pdfjs from './pdfjs/pdf.min.js';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('./pdfjs/pdf.worker.min.js', import.meta.url).toString();

const started = new WeakSet();

function start(root) {
    if (started.has(root)) {
        return;
    }
    started.add(root);

    const url = root.dataset.previewUrl;
    // Messages in the user's language, given by the view (lang/<locale>/documents.php, preview.js).
    const messages = JSON.parse(root.dataset.previewI18n || '{}');
    const t = (key, values = {}) => Object.entries(values).reduce(
        (text, [name, value]) => text.replaceAll(':' + name, String(value)),
        messages[key] ?? key,
    );
    const pages = root.querySelector('[data-preview-pages]');
    const status = root.querySelector('[data-preview-status]');
    const fields = root.querySelector('[data-preview-fields]');
    let controller = null;
    let run = 0;

    const say = (text, tone = '') => {
        status.textContent = text;
        status.dataset.tone = tone;
    };

    async function load() {
        const current = ++run;
        controller?.abort();
        controller = new AbortController();
        say(t('updating'));

        try {
            const response = await fetch(url, {
                signal: controller.signal,
                credentials: 'same-origin',
                headers: { Accept: 'application/pdf' },
            });

            if (!response.ok) {
                const message = response.headers.get('X-Preview-Error');
                throw new Error(message ? decodeURIComponent(message) : t('unavailable_status', { status: response.status }));
            }

            const manual = Number(response.headers.get('X-Manual-Fields') || 0);
            const data = await response.arrayBuffer();
            const pdf = await pdfjs.getDocument({ data, isEvalSupported: false }).promise;

            if (current !== run) {
                return;
            }

            // New pages are drawn off screen then swapped in one go: no flicker.
            const fresh = document.createDocumentFragment();
            const width = Math.max(240, pages.clientWidth || root.clientWidth || 480);

            for (let number = 1; number <= pdf.numPages; number++) {
                const page = await pdf.getPage(number);
                const base = page.getViewport({ scale: 1 });
                const ratio = window.devicePixelRatio || 1;
                const viewport = page.getViewport({ scale: (width / base.width) * ratio });
                const canvas = document.createElement('canvas');
                canvas.width = Math.floor(viewport.width);
                canvas.height = Math.floor(viewport.height);
                canvas.className = 'fdp-page';
                canvas.setAttribute('role', 'img');
                canvas.setAttribute('aria-label', t('page_aria', { number, total: pdf.numPages }));
                await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;

                if (current !== run) {
                    return;
                }

                const label = document.createElement('div');
                label.className = 'fdp-label';
                label.textContent = t('page_label', { number, total: pdf.numPages });
                fresh.append(canvas, label);
            }

            const scroll = pages.scrollTop;
            pages.replaceChildren(fresh);
            pages.scrollTop = scroll;

            say(t(pdf.numPages > 1 ? 'pages_many' : 'pages_one', { count: pdf.numPages }), 'ok');
            // A preview without fields to fill in (document layouts) sends no count.
            fields.textContent = !response.headers.has('X-Manual-Fields') ? '' : manual === 0
                ? t('fields_none')
                : t(manual > 1 ? 'fields_many' : 'fields_one', { count: manual });
            fields.dataset.tone = manual === 0 ? 'ok' : 'warn';
        } catch (error) {
            if (error.name !== 'AbortError' && current === run) {
                say(error.message || t('unavailable'), 'error');
            }
        }
    }

    if (root.dataset.autosave === '1') {
        // Any input in the form (typing, choice, block editor button) schedules a
        // draft save 1.5 s later. The server only reloads the preview if the
        // draft has actually changed.
        const scope = root.closest('[wire\\:id]') || document;
        let timer = null;
        const schedule = (event) => {
            if (root.contains(event.target)) {
                return;
            }
            clearTimeout(timer);
            timer = setTimeout(() => root.dispatchEvent(new CustomEvent('fdp-autosave')), 1500);
        };
        scope.addEventListener('input', schedule, true);
        scope.addEventListener('change', schedule, true);
        scope.addEventListener('click', (event) => {
            if (event.target.closest('button')) {
                schedule(event);
            }
        }, true);
    }

    root.addEventListener('fdp-refresh', load);
    window.addEventListener('document-saved', load);
    window.addEventListener('document-save-failed', (event) => say(event.detail?.message || t('draft_not_saved'), 'error'));
    load();
}

function scan() {
    document.querySelectorAll('[data-document-preview]').forEach(start);
}

scan();
document.addEventListener('livewire:navigated', scan);
new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true });
