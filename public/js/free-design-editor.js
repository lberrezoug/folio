/*
 * Canvas editor of the free document layout (Alpine component, no dependency).
 *
 * The design is the JSON of App\Support\Layouts\Free\FreeDesign: millimetres on an A4 page.
 * It is edited here and handed to Livewire when a gesture ends; the server checks it again.
 * Text coming from the design is only ever shown through x-text (never as markup).
 */
(function () {
    'use strict';

    var PAGE_W = 210;
    var PAGE_H = 297;
    var MIN_SIZE = 1;
    var PT_TO_MM = 0.3528;
    var ACCENT = '#2563eb';
    var REQUIRED_TYPES = ['table', 'totals'];

    var DEFAULT_STYLE = {
        font: null, size: 10, bold: false, italic: false, align: 'left',
        color: null, fill: null, border_color: null, border_width: 0, line_height: 1.2,
    };

    function clone(value) {
        return JSON.parse(JSON.stringify(value));
    }

    function round(value) {
        return Math.round(value * 100) / 100;
    }

    function clamp(value, min, max) {
        return Math.min(Math.max(value, min), max);
    }

    function emptyDesign() {
        return { version: 1, margins: { top: 10, right: 10, bottom: 10, left: 10 }, elements: [] };
    }

    window.freeDesignEditor = function (options) {
        return {
            state: options.state,
            config: options.config,
            i18n: options.config.i18n,
            design: emptyDesign(),
            selected: null,
            grid: 1,
            scale: 3,
            status: '',
            issues: [],
            newField: options.config.fields[0].value,
            past: [],
            future: [],
            lastJson: '',
            drag: null,
            lastKey: { id: null, at: 0 },
            initial: null,

            init: function () {
                var self = this;

                this.load(this.state);
                this.initial = clone(this.design);

                this.$watch('state', function (value) {
                    // A change that did not come from this editor (form reset, reload).
                    if (JSON.stringify(value) !== self.lastJson) {
                        self.load(value);
                        self.initial = clone(self.design);
                        self.past = [];
                        self.future = [];
                        self.selected = null;
                    }
                });

                var measure = function () {
                    var page = self.$refs.page;

                    if (page && page.clientWidth > 0) {
                        self.scale = page.clientWidth / PAGE_W;
                    }
                };

                measure();

                if (typeof ResizeObserver === 'function') {
                    new ResizeObserver(measure).observe(this.$refs.page);
                }
            },

            load: function (raw) {
                var design = raw && Array.isArray(raw.elements) && raw.margins ? clone(raw) : emptyDesign();

                design.version = 1;
                this.design = design;
                this.lastJson = JSON.stringify(design);
            },

            // ---- Hand over to Livewire -------------------------------------------------

            commit: function () {
                var copy = clone(this.design);

                this.state = copy;
                this.lastJson = JSON.stringify(copy);
                // The preview and the draft logic listen to change events of the form.
                this.$root.dispatchEvent(new Event('change', { bubbles: true }));
            },

            // ---- History ---------------------------------------------------------------

            snapshot: function () {
                this.past.push(JSON.stringify(this.design));

                if (this.past.length > 100) {
                    this.past.shift();
                }

                this.future = [];
            },

            undo: function () {
                if (this.past.length === 0) {
                    return;
                }

                this.future.push(JSON.stringify(this.design));
                this.design = JSON.parse(this.past.pop());
                this.afterHistory();
            },

            redo: function () {
                if (this.future.length === 0) {
                    return;
                }

                this.past.push(JSON.stringify(this.design));
                this.design = JSON.parse(this.future.pop());
                this.afterHistory();
            },

            afterHistory: function () {
                if (this.selected !== null && !this.find(this.selected)) {
                    this.selected = null;
                }

                this.commit();
            },

            // ---- Elements --------------------------------------------------------------

            find: function (id) {
                return this.design.elements.find(function (el) { return el.id === id; }) || null;
            },

            current: function () {
                return this.selected === null ? null : this.find(this.selected);
            },

            select: function (id, fromFocus) {
                this.selected = id;

                if (id !== null && !fromFocus) {
                    var el = this.find(id);

                    this.say(this.i18n.selected.replace(':name', this.describe(el)));
                }
            },

            // ---- Guard rails (computed by the server, shown here) ----------------------

            setIssues: function (list) {
                this.issues = Array.isArray(list) ? list.filter(function (issue) {
                    return issue && typeof issue.message === 'string' && Array.isArray(issue.elements);
                }) : [];
            },

            hasIssue: function (id) {
                return this.issues.some(function (issue) {
                    return issue.elements.indexOf(id) !== -1;
                });
            },

            selectIssue: function (issue) {
                var id = issue.elements[0];

                if (id && this.design.elements.some(function (el) { return el.id === id; })) {
                    this.select(id);
                    this.focusElement(id);
                }
            },

            focusElement: function (id) {
                var self = this;

                this.$nextTick(function () {
                    var node = self.$refs.page.querySelector('[data-id="' + id + '"]');

                    if (node) {
                        node.focus();
                    }
                });
            },

            say: function (message) {
                this.status = message;
            },

            fieldLabel: function (value) {
                var found = this.config.fields.find(function (f) { return f.value === value; });

                return found ? found.label : value;
            },

            typeLabel: function (el) {
                return this.config.types[el.type] || el.type;
            },

            // Short readable name of an element, for lists, announcements and labels.
            describe: function (el) {
                if (!el) {
                    return '';
                }

                if (el.type === 'field') {
                    return this.fieldLabel(el.field);
                }

                if (el.type === 'text') {
                    var text = (el.text || '').replace(/\s+/g, ' ').trim();

                    return text === '' ? this.typeLabel(el) : this.typeLabel(el) + ': ' + text.slice(0, 30);
                }

                return this.typeLabel(el);
            },

            caption: function (el) {
                if (el.type === 'text') {
                    return el.text || '';
                }

                return el.type === 'field' ? this.fieldLabel(el.field) : this.typeLabel(el);
            },

            // An element the design cannot do without: the table, the totals, the only element
            // printing the number or the legal mentions.
            isRequired: function (el) {
                if (REQUIRED_TYPES.indexOf(el.type) !== -1) {
                    return true;
                }

                if (el.type === 'field' && this.config.required.indexOf(el.field) !== -1) {
                    return this.design.elements.filter(function (other) {
                        return other.type === 'field' && other.field === el.field;
                    }).length === 1;
                }

                return false;
            },

            newId: function (prefix) {
                var n = this.design.elements.length + 1;
                var id = prefix + n;

                while (this.find(id)) {
                    n += 1;
                    id = prefix + n;
                }

                return id;
            },

            add: function (kind) {
                if (this.design.elements.length >= this.config.maxElements) {
                    this.say(this.i18n.too_many);

                    return;
                }

                var m = this.design.margins;
                var offset = (this.design.elements.length % 8) * 4;
                var x = clamp(m.left + offset, 0, PAGE_W - 1);
                var y = clamp(m.top + offset + 4, 0, PAGE_H - 1);
                var el;
                var line = { border_color: '#000000', border_width: 0.3 };

                if (kind === 'text') {
                    el = this.make('text', x, y, 60, 8, {});
                    el.text = this.i18n.sample_text;
                } else if (kind === 'field') {
                    el = this.make('field', x, y, 80, 7, {});
                    el.field = this.newField;
                } else if (kind === 'logo') {
                    el = this.make('logo', x, y, 40, 20, {});
                } else if (kind === 'stamp') {
                    el = this.make('stamp', x, y, 45, 25, {});
                } else if (kind === 'line-h') {
                    el = this.make('line', x, y, 80, 0, line);
                } else if (kind === 'line-v') {
                    el = this.make('line', x, y, 0, 40, line);
                } else {
                    el = this.make('rectangle', x, y, 60, 30, line);
                }

                this.fit(el);
                this.snapshot();
                this.design.elements.push(el);
                this.selected = el.id;
                this.say(this.i18n.added.replace(':name', this.describe(el)));
                this.commit();
                this.focusElement(el.id);
            },

            make: function (type, x, y, w, h, style) {
                var prefix = type === 'rectangle' ? 'rect' : type;

                return {
                    id: this.newId(prefix),
                    type: type,
                    x: round(x), y: round(y), w: w, h: h,
                    style: Object.assign(clone(DEFAULT_STYLE), style),
                };
            },

            // Keeps a box on the page (an element added near the edge).
            fit: function (el) {
                el.x = round(clamp(el.x, 0, PAGE_W - el.w));
                el.y = round(clamp(el.y, 0, PAGE_H - el.h));
            },

            remove: function () {
                var el = this.current();

                if (!el) {
                    return;
                }

                if (this.isRequired(el)) {
                    this.say(this.i18n.cannot_delete);

                    return;
                }

                this.snapshot();
                this.design.elements = this.design.elements.filter(function (other) { return other.id !== el.id; });
                this.selected = null;
                this.say(this.i18n.deleted.replace(':name', this.describe(el)));
                this.commit();
            },

            // Paint order is the order of the list.
            forward: function () {
                this.shift(1);
            },

            backward: function () {
                this.shift(-1);
            },

            shift: function (step) {
                var list = this.design.elements;
                var index = list.findIndex(function (el) { return el.id === this.selected; }, this);
                var target = index + step;

                if (index === -1 || target < 0 || target >= list.length) {
                    return;
                }

                this.snapshot();
                list.splice(target, 0, list.splice(index, 1)[0]);
                this.commit();
            },

            // ---- Typed values ----------------------------------------------------------

            // The zero side of a line cannot be changed: a line is horizontal or vertical.
            isFlat: function (el, key) {
                return el.type === 'line' && el[key] === 0 && (key === 'w' || key === 'h');
            },

            setBox: function (key, raw) {
                var el = this.current();
                var value = parseFloat(String(raw).replace(',', '.'));

                if (!el || !isFinite(value) || this.isFlat(el, key)) {
                    return;
                }

                var next = Object.assign({}, el);
                var min = el.type === 'line' ? 0 : MIN_SIZE;

                if (key === 'x') {
                    next.x = clamp(value, 0, PAGE_W - el.w);
                } else if (key === 'y') {
                    next.y = clamp(value, 0, PAGE_H - el.h);
                } else if (key === 'w') {
                    next.w = clamp(value, min, PAGE_W - el.x);
                } else {
                    next.h = clamp(value, min, PAGE_H - el.y);
                }

                this.snapshot();
                this.apply(el, next);
                this.commit();
            },

            setText: function (raw) {
                var el = this.current();

                if (!el || el.type !== 'text') {
                    return;
                }

                // Same limits as the server: plain text, no control characters.
                var text = String(raw).replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/g, '').slice(0, this.config.textMax);

                this.snapshot();
                el.text = text;
                this.commit();
            },

            setMargin: function (side, raw) {
                var value = parseFloat(String(raw).replace(',', '.'));

                if (!isFinite(value)) {
                    return;
                }

                this.snapshot();
                this.design.margins[side] = round(clamp(value, 0, this.config.maxMargin));
                this.commit();
            },

            apply: function (el, next) {
                el.x = round(next.x);
                el.y = round(next.y);
                el.w = round(next.w);
                el.h = round(next.h);
            },

            // ---- Look of the selected element ------------------------------------------

            // Properties the renderer applies to each type of element.
            props: function (el) {
                if (!el) {
                    return [];
                }

                var text = ['font', 'size', 'bold', 'italic', 'align', 'line_height', 'color', 'fill', 'border_color', 'border_width'];
                var byType = {
                    text: text,
                    field: text,
                    totals: text,
                    table: ['font', 'size', 'bold', 'italic', 'line_height', 'color', 'fill', 'border_color', 'border_width'],
                    logo: ['fill', 'border_color', 'border_width'],
                    stamp: [],
                    rectangle: ['fill', 'border_color', 'border_width'],
                    line: ['border_color', 'border_width'],
                };

                return byType[el.type] || [];
            },

            kind: function (key) {
                if (key === 'bold' || key === 'italic') {
                    return 'flag';
                }

                if (key === 'size' || key === 'line_height' || key === 'border_width') {
                    return 'number';
                }

                return key === 'font' || key === 'align' ? 'choice' : 'color';
            },

            choices: function (key) {
                if (key === 'align') {
                    return ['left', 'center', 'right'].map(function (v) {
                        return { value: v, label: this.i18n['align_' + v] };
                    }, this);
                }

                return [{ value: '', label: this.i18n.font_default }].concat(this.config.fonts);
            },

            numberBounds: function (key) {
                var l = this.config.limits;
                var el = this.current();

                if (key === 'size') {
                    return { min: l.sizeMin, max: l.sizeMax, step: 0.5 };
                }

                if (key === 'line_height') {
                    return { min: l.lineHeightMin, max: l.lineHeightMax, step: 0.05 };
                }

                return { min: el && el.type === 'line' ? 0.1 : 0, max: l.borderMax, step: 0.1 };
            },

            styleValue: function (key) {
                var el = this.current();

                if (!el) {
                    return '';
                }

                var value = el.style[key];

                return value === null || value === undefined ? '' : value;
            },

            setStyle: function (key, raw) {
                var el = this.current();

                if (!el || this.props(el).indexOf(key) === -1) {
                    return;
                }

                var value = raw;
                var kind = this.kind(key);

                if (kind === 'number') {
                    var b = this.numberBounds(key);

                    value = parseFloat(String(raw).replace(',', '.'));

                    if (!isFinite(value)) {
                        return;
                    }

                    value = round(clamp(value, b.min, b.max));
                } else if (kind === 'flag') {
                    value = raw === true;
                } else if (key === 'align') {
                    if (['left', 'center', 'right'].indexOf(raw) === -1) {
                        return;
                    }
                } else if (key === 'font') {
                    value = raw === '' || raw === null ? null : raw;

                    if (value !== null && !this.config.fonts.some(function (f) { return f.value === value; })) {
                        return;
                    }
                }

                if (el.style[key] === value) {
                    return;
                }

                this.snapshot();
                el.style[key] = value;
                this.commit();
            },

            colorMode: function (key) {
                var el = this.current();
                var value = el ? el.style[key] : null;

                return value === null || value === undefined ? 'none' : (value === 'accent' ? 'accent' : 'custom');
            },

            colorHex: function (key) {
                var el = this.current();
                var value = el ? el.style[key] : null;

                return this.color(value, key === 'fill' ? '#e5e7eb' : '#000000');
            },

            setColorMode: function (key, mode) {
                var el = this.current();

                if (!el) {
                    return;
                }

                if (mode === 'none') {
                    this.setStyle(key, null);
                } else if (mode === 'accent') {
                    this.setStyle(key, 'accent');
                } else {
                    this.setColor(key, this.colorHex(key));
                }
            },

            setColor: function (key, hex) {
                if (typeof hex === 'string' && /^#[0-9a-fA-F]{6}$/.test(hex)) {
                    this.setStyle(key, hex.toLowerCase());
                }
            },

            // Bound field of a field element. The only element printing a required field keeps it.
            setField: function (value) {
                var el = this.current();

                if (!el || el.type !== 'field' || this.isRequired(el)) {
                    return;
                }

                if (!this.config.fields.some(function (f) { return f.value === value; })) {
                    return;
                }

                this.snapshot();
                el.field = value;
                this.commit();
            },

            // Back to the look of a freshly added element (position, size, text and field stay).
            resetStyle: function () {
                var el = this.current();

                if (!el) {
                    return;
                }

                var base = el.type === 'line' || el.type === 'rectangle' ? { border_color: '#000000', border_width: 0.3 } : {};

                this.snapshot();
                el.style = Object.assign(clone(DEFAULT_STYLE), base);
                this.commit();
                this.say(this.i18n.style_reset.replace(':name', this.describe(el)));
            },

            // ---- Starting points and restore -------------------------------------------

            // Replaces the whole page. One step of history, so Ctrl+Z brings the page back.
            applyStarter: function (key) {
                var found = this.config.starters.find(function (s) { return s.key === key; });

                if (!found) {
                    return;
                }

                this.snapshot();
                this.design = clone(found.design);
                this.selected = null;
                this.commit();
                this.say(this.i18n.starter_applied.replace(':name', found.label));
            },

            // Back to the page as it was when the editor opened.
            revert: function () {
                if (!this.initial) {
                    return;
                }

                this.snapshot();
                this.design = clone(this.initial);
                this.selected = null;
                this.commit();
                this.say(this.i18n.reverted);
            },

            // ---- Pointer ---------------------------------------------------------------

            snap: function (value) {
                return this.grid > 0 ? round(Math.round(value / this.grid) * this.grid) : round(value);
            },

            handles: function (el) {
                if (el.type === 'line') {
                    return el.h === 0 ? ['w', 'e'] : ['n', 's'];
                }

                return ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];
            },

            startDrag: function (event, el, mode) {
                if (event.button !== undefined && event.button !== 0) {
                    return;
                }

                var self = this;

                event.preventDefault();
                this.selected = el.id;
                this.drag = {
                    id: el.id, mode: mode, moved: false,
                    startX: event.clientX, startY: event.clientY,
                    orig: { x: el.x, y: el.y, w: el.w, h: el.h },
                    before: JSON.stringify(this.design),
                };

                var move = function (e) { self.onDrag(e); };
                var up = function () {
                    window.removeEventListener('pointermove', move);
                    window.removeEventListener('pointerup', up);
                    window.removeEventListener('pointercancel', up);
                    self.endDrag();
                };

                window.addEventListener('pointermove', move);
                window.addEventListener('pointerup', up);
                window.addEventListener('pointercancel', up);

                var node = this.$refs.page.querySelector('[data-id="' + el.id + '"]');

                if (node) {
                    node.focus({ preventScroll: true });
                }
            },

            onDrag: function (event) {
                var d = this.drag;
                var el = d ? this.find(d.id) : null;

                if (!d || !el) {
                    return;
                }

                var dx = (event.clientX - d.startX) / this.scale;
                var dy = (event.clientY - d.startY) / this.scale;
                var o = d.orig;
                var next = { x: o.x, y: o.y, w: o.w, h: o.h };

                if (d.mode === 'move') {
                    next.x = clamp(this.snap(o.x + dx), 0, PAGE_W - o.w);
                    next.y = clamp(this.snap(o.y + dy), 0, PAGE_H - o.h);
                } else {
                    var min = el.type === 'line' ? 0 : MIN_SIZE;
                    var left = o.x;
                    var top = o.y;
                    var right = o.x + o.w;
                    var bottom = o.y + o.h;

                    if (d.mode.indexOf('w') !== -1) {
                        left = clamp(this.snap(o.x + dx), 0, right - min);
                    }

                    if (d.mode.indexOf('e') !== -1) {
                        right = clamp(this.snap(o.x + o.w + dx), left + min, PAGE_W);
                    }

                    if (d.mode.indexOf('n') !== -1) {
                        top = clamp(this.snap(o.y + dy), 0, bottom - min);
                    }

                    if (d.mode.indexOf('s') !== -1) {
                        bottom = clamp(this.snap(o.y + o.h + dy), top + min, PAGE_H);
                    }

                    next = { x: left, y: top, w: right - left, h: bottom - top };
                }

                if (el.type === 'line') {
                    // A line keeps its direction.
                    if (o.h === 0) { next.h = 0; next.y = o.y; }
                    if (o.w === 0) { next.w = 0; next.x = o.x; }
                }

                d.moved = d.moved || next.x !== el.x || next.y !== el.y || next.w !== el.w || next.h !== el.h;
                this.apply(el, next);
            },

            endDrag: function () {
                var d = this.drag;

                this.drag = null;

                if (!d || !d.moved) {
                    return;
                }

                this.past.push(d.before);
                this.future = [];
                this.commit();
                this.say(this.position(this.find(d.id)));
            },

            position: function (el) {
                return el ? this.describe(el) + ': ' + el.x + ' / ' + el.y + ' mm, ' + el.w + ' x ' + el.h + ' mm' : '';
            },

            // ---- Keyboard --------------------------------------------------------------

            onKey: function (event) {
                var target = event.target;
                var typing = target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT');
                var ctrl = event.ctrlKey || event.metaKey;

                if (ctrl && !typing && (event.key === 'z' || event.key === 'Z')) {
                    event.preventDefault();
                    event.shiftKey ? this.redo() : this.undo();

                    return;
                }

                if (ctrl && !typing && (event.key === 'y' || event.key === 'Y')) {
                    event.preventDefault();
                    this.redo();

                    return;
                }

                if (typing || ctrl) {
                    return;
                }

                if (event.key === 'Escape') {
                    this.selected = null;

                    return;
                }

                var el = this.current();

                if (!el) {
                    return;
                }

                if (event.key === 'Delete' || event.key === 'Backspace') {
                    event.preventDefault();
                    this.remove();

                    return;
                }

                var dirs = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
                var dir = dirs[event.key];

                if (!dir) {
                    return;
                }

                event.preventDefault();

                var step = event.shiftKey ? 5 : (this.grid > 0 ? this.grid : 0.5);
                var next = { x: el.x, y: el.y, w: el.w, h: el.h };

                if (event.altKey) {
                    if (!this.isFlat(el, 'w')) { next.w = clamp(el.w + dir[0] * step, el.type === 'line' ? 0 : MIN_SIZE, PAGE_W - el.x); }
                    if (!this.isFlat(el, 'h')) { next.h = clamp(el.h + dir[1] * step, el.type === 'line' ? 0 : MIN_SIZE, PAGE_H - el.y); }
                } else {
                    next.x = clamp(el.x + dir[0] * step, 0, PAGE_W - el.w);
                    next.y = clamp(el.y + dir[1] * step, 0, PAGE_H - el.h);
                }

                // Several key presses in a row on one element make a single history step.
                var now = Date.now();

                if (this.lastKey.id !== el.id || now - this.lastKey.at > 600) {
                    this.snapshot();
                }

                this.lastKey = { id: el.id, at: now };
                this.apply(el, next);
                this.commit();
                this.say(this.position(el));
            },

            // ---- Look of the canvas ----------------------------------------------------

            marginsStyle: function () {
                var m = this.design.margins;
                var s = this.scale;

                return {
                    left: m.left * s + 'px', top: m.top * s + 'px',
                    right: m.right * s + 'px', bottom: m.bottom * s + 'px',
                };
            },

            color: function (value, fallback) {
                if (value === 'accent') {
                    return ACCENT;
                }

                return typeof value === 'string' && /^#[0-9a-fA-F]{6}$/.test(value) ? value : fallback;
            },

            // Line elements get a larger hit area than their stroke.
            box: function (el) {
                var s = this.scale;
                var b = { left: el.x * s, top: el.y * s, width: el.w * s, height: el.h * s };

                if (el.type === 'line') {
                    if (el.h === 0) {
                        b.top -= 6;
                        b.height = 12;
                    } else {
                        b.left -= 6;
                        b.width = 12;
                    }
                }

                return b;
            },

            elementStyle: function (el) {
                var b = this.box(el);
                var st = el.style || DEFAULT_STYLE;
                var style = {
                    left: b.left + 'px', top: b.top + 'px', width: b.width + 'px', height: b.height + 'px',
                    fontSize: (st.size * PT_TO_MM * this.scale) + 'px',
                    fontWeight: st.bold ? '700' : '400',
                    fontStyle: st.italic ? 'italic' : 'normal',
                    textAlign: st.align,
                    lineHeight: String(st.line_height),
                    color: this.color(st.color, '#111111'),
                };

                if (el.type === 'rectangle' || el.type === 'text' || el.type === 'field' || el.type === 'logo') {
                    if (st.fill) {
                        style.background = this.color(st.fill, 'transparent');
                    }

                    if (st.border_width > 0) {
                        style.border = Math.max(1, st.border_width * this.scale) + 'px solid ' + this.color(st.border_color, '#000000');
                    }
                }

                return style;
            },

            ruleStyle: function (el) {
                var st = el.style || DEFAULT_STYLE;
                var width = Math.max(1, st.border_width * this.scale) + 'px solid ' + this.color(st.border_color, '#000000');

                return el.h === 0
                    ? { left: 0, right: 0, top: '50%', borderTop: width }
                    : { top: 0, bottom: 0, left: '50%', borderLeft: width };
            },

            handleStyle: function (el, h) {
                var b = this.box(el);
                var x = h.indexOf('w') !== -1 ? 0 : (h.indexOf('e') !== -1 ? b.width : b.width / 2);
                var y = h.indexOf('n') !== -1 ? 0 : (h.indexOf('s') !== -1 ? b.height : b.height / 2);
                var cursors = { n: 'ns', s: 'ns', e: 'ew', w: 'ew', nw: 'nwse', se: 'nwse', ne: 'nesw', sw: 'nesw' };

                return { left: x + 'px', top: y + 'px', cursor: cursors[h] + '-resize' };
            },
        };
    };
})();
