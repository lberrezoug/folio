{{--
    Canvas editor of the free layout. The browser part is public/js/free-design-editor.js (Alpine,
    no dependency): the design lives in the component and goes to Livewire when a gesture ends.
    Every label comes from the server; the script builds no markup from text.
--}}
@php
    $script = public_path('js/free-design-editor.js');
    $version = is_file($script) ? (string) filemtime($script) : '0';
    $config = $field->editorConfig();
    $i = $config['i18n'];
@endphp

@assets
<script src="{{ asset('js/free-design-editor.js') }}?v={{ $version }}"></script>
<style>
    .fde-small-screen { display: none; }
    .fde-root { display: grid; grid-template-columns: minmax(0, 1fr) 19rem; gap: 1rem; align-items: start; }
    @media (max-width: 1023px) {
        .fde-root { display: none; }
        .fde-small-screen { display: block; padding: 1rem; border-radius: .75rem; background: rgb(241 245 249); color: rgb(51 65 85); }
        .dark .fde-small-screen { background: rgb(30 41 59); color: rgb(226 232 240); }
    }
    .fde-stage { padding: .75rem; border-radius: .75rem; background: rgb(226 232 240); }
    .dark .fde-stage { background: rgb(30 41 59); }
    .fde-page { position: relative; width: 100%; max-width: 52rem; margin-inline: auto; aspect-ratio: 210 / 297; background: #fff; box-shadow: 0 1px 4px rgb(0 0 0 / .25); overflow: hidden; touch-action: none; user-select: none; }
    .fde-margins { position: absolute; border: 1px dashed rgb(148 163 184); pointer-events: none; }
    .fde-el { position: absolute; box-sizing: border-box; overflow: hidden; cursor: move; color: #111; outline: 1px dashed rgb(148 163 184); outline-offset: -1px; }
    .fde-el[data-type="line"] { outline: none; overflow: visible; }
    .fde-el[data-type="table"], .fde-el[data-type="totals"] { background: repeating-linear-gradient(135deg, rgb(241 245 249), rgb(241 245 249) 6px, rgb(226 232 240) 6px, rgb(226 232 240) 12px); }
    .fde-el[data-type="logo"] { background: rgb(241 245 249); }
    .fde-el[data-type="stamp"] { background: rgb(241 245 249); border-style: dashed; }
    .fde-el[data-issue="true"] { outline: 2px solid rgb(217 119 6); outline-offset: -1px; }
    .fde-issue { white-space: normal; }
    .fde-issue[data-severity="error"] { color: rgb(185 28 28); }
    .dark .fde-issue[data-severity="error"] { color: rgb(252 165 165); }
    .fde-el[data-selected="true"] { outline: 2px solid rgb(37 99 235); outline-offset: -1px; overflow: visible; z-index: 5; }
    .fde-el:focus-visible { outline: 3px solid rgb(37 99 235); }
    .fde-label { display: block; padding: 0 .15rem; white-space: pre-wrap; overflow: hidden; height: 100%; }
    .fde-field { font-style: italic; opacity: .8; }
    .fde-rule { position: absolute; pointer-events: none; }
    .fde-handle { position: absolute; width: 9px; height: 9px; margin: -4.5px 0 0 -4.5px; background: #fff; border: 2px solid rgb(37 99 235); border-radius: 2px; z-index: 6; touch-action: none; }
    .fde-panel { display: flex; flex-direction: column; gap: .75rem; font-size: .8125rem; }
    .fde-panel h4 { margin: 0 0 .25rem; font-weight: 600; }
    .fde-box { padding: .6rem; border-radius: .75rem; border: 1px solid rgb(203 213 225); }
    .dark .fde-box { border-color: rgb(51 65 85); }
    .fde-btns { display: flex; flex-wrap: wrap; gap: .35rem; }
    .fde-btn { padding: .25rem .55rem; border-radius: .5rem; border: 1px solid rgb(148 163 184); background: transparent; font-size: .8125rem; cursor: pointer; color: inherit; }
    .fde-btn:hover:not(:disabled) { background: rgb(148 163 184 / .2); }
    .fde-btn:disabled { opacity: .45; cursor: not-allowed; }
    .fde-grid4 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .4rem; }
    .fde-grid4 label { display: flex; flex-direction: column; gap: .15rem; }
    .fde-input { width: 100%; padding: .2rem .4rem; border-radius: .4rem; border: 1px solid rgb(148 163 184); background: transparent; color: inherit; }
    .fde-list { margin: 0; padding: 0; list-style: none; max-height: 14rem; overflow-y: auto; }
    .fde-list button { width: 100%; text-align: left; padding: .2rem .4rem; border: 0; border-radius: .4rem; background: transparent; color: inherit; cursor: pointer; }
    .fde-list button[aria-current="true"] { background: rgb(37 99 235 / .18); font-weight: 600; }
    .fde-hint { margin: .5rem 0 0; font-size: .75rem; color: rgb(71 85 105); }
    .dark .fde-hint { color: rgb(203 213 225); }
</style>
@endassets

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <p class="fde-small-screen">{{ __('layouts.free.editor.desktop_only') }}</p>

    <div
        class="fde-root"
        wire:ignore
        data-free-design-editor
        x-data="freeDesignEditor({ state: $wire.$entangle(@js($getStatePath())), config: @js($config) })"
        x-on:keydown="onKey($event)"
        x-on:free-design-issues.window="setIssues($event.detail.issues)"
    >
        <div>
            <div class="fde-stage">
                <div
                    class="fde-page"
                    x-ref="page"
                    role="group"
                    aria-label="{{ $i['canvas'] }}"
                    x-on:pointerdown.self="select(null)"
                >
                    <div class="fde-margins" :style="marginsStyle()"></div>
                    <template x-for="el in design.elements" :key="el.id">
                        <div
                            class="fde-el"
                            :data-type="el.type"
                            :data-id="el.id"
                            :data-selected="selected === el.id ? 'true' : 'false'"
                            :data-issue="hasIssue(el.id) ? 'true' : 'false'"
                            :style="elementStyle(el)"
                            tabindex="0"
                            role="button"
                            :aria-pressed="selected === el.id ? 'true' : 'false'"
                            :aria-label="describe(el)"
                            x-on:pointerdown="startDrag($event, el, 'move')"
                            x-on:focus="select(el.id, true)"
                        >
                            <template x-if="el.type === 'line'">
                                <span class="fde-rule" :style="ruleStyle(el)"></span>
                            </template>
                            <template x-if="el.type !== 'line'">
                                <span class="fde-label" :class="el.type === 'field' ? 'fde-field' : ''" x-text="caption(el)"></span>
                            </template>
                            <template x-if="selected === el.id">
                                <span>
                                    <template x-for="h in handles(el)" :key="h">
                                        <span class="fde-handle" :style="handleStyle(el, h)" :data-handle="h" x-on:pointerdown.stop="startDrag($event, el, h)"></span>
                                    </template>
                                </span>
                            </template>
                        </div>
                    </template>
                </div>
            </div>
            <p class="fde-hint">{{ $i['hint'] }}</p>
            <p class="fde-hint" role="status" aria-live="polite" x-text="status"></p>
        </div>

        <div class="fde-panel">
            <div class="fde-box">
                <h4>{{ $i['toolbar'] }}</h4>
                <div class="fde-btns">
                    <button type="button" class="fde-btn" x-on:click="add('text')">{{ $i['add_text'] }}</button>
                    <button type="button" class="fde-btn" x-on:click="add('logo')">{{ $i['add_logo'] }}</button>
                    <button type="button" class="fde-btn" x-on:click="add('stamp')">{{ $i['add_stamp'] }}</button>
                    <button type="button" class="fde-btn" x-on:click="add('line-h')">{{ $i['add_line_h'] }}</button>
                    <button type="button" class="fde-btn" x-on:click="add('line-v')">{{ $i['add_line_v'] }}</button>
                    <button type="button" class="fde-btn" x-on:click="add('rectangle')">{{ $i['add_rectangle'] }}</button>
                </div>
                <div class="fde-btns" style="margin-top:.5rem">
                    <select class="fde-input" x-model="newField" aria-label="{{ $i['field_to_add'] }}" style="flex:1">
                        @foreach ($config['fields'] as $option)
                            <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                        @endforeach
                    </select>
                    <button type="button" class="fde-btn" x-on:click="add('field')">{{ $i['add_field'] }}</button>
                </div>
            </div>

            <div class="fde-box">
                <h4>{{ $i['starters'] }}</h4>
                <div class="fde-btns">
                    <template x-for="starter in config.starters" :key="starter.key">
                        <button type="button" class="fde-btn" :data-starter="starter.key" x-on:click="applyStarter(starter.key)" x-text="starter.label"></button>
                    </template>
                    <button type="button" class="fde-btn" data-revert x-on:click="revert()">{{ $i['revert'] }}</button>
                </div>
                <p class="fde-hint">{{ $i['starters_hint'] }}</p>
            </div>

            <div class="fde-box">
                <h4>{{ $i['history'] }}</h4>
                <div class="fde-btns">
                    <button type="button" class="fde-btn" x-on:click="undo()" :disabled="past.length === 0">{{ $i['undo'] }}</button>
                    <button type="button" class="fde-btn" x-on:click="redo()" :disabled="future.length === 0">{{ $i['redo'] }}</button>
                    <label style="display:flex;align-items:center;gap:.3rem">{{ $i['grid'] }}
                        <select class="fde-input" x-model.number="grid" style="width:auto">
                            <option value="0">{{ $i['grid_off'] }}</option>
                            <option value="0.5">0,5 mm</option>
                            <option value="1">1 mm</option>
                            <option value="2">2 mm</option>
                            <option value="5">5 mm</option>
                        </select>
                    </label>
                </div>
            </div>

            <div class="fde-box">
                <h4>{{ $i['position'] }}</h4>
                <p x-show="!current()" class="fde-hint">{{ $i['none_selected'] }}</p>
                <div x-show="current()">
                    <div class="fde-grid4">
                        <template x-for="k in ['x', 'y', 'w', 'h']" :key="k">
                            <label>
                                <span x-text="i18n[k]"></span>
                                <input type="number" step="0.5" class="fde-input" :data-box="k" :value="current() ? current()[k] : ''" :disabled="current() && isFlat(current(), k)" x-on:change="setBox(k, $event.target.value)">
                            </label>
                        </template>
                    </div>
                    <label x-show="current() && current().type === 'text'" style="display:flex;flex-direction:column;gap:.15rem;margin-top:.4rem">
                        <span>{{ $i['text'] }}</span>
                        <textarea class="fde-input" rows="3" :maxlength="config.textMax" data-text x-on:change="setText($event.target.value)" :value="current() && current().text !== undefined ? current().text : ''"></textarea>
                    </label>
                    <div class="fde-btns" style="margin-top:.5rem">
                        <button type="button" class="fde-btn" x-on:click="forward()">{{ $i['forward'] }}</button>
                        <button type="button" class="fde-btn" x-on:click="backward()">{{ $i['backward'] }}</button>
                        <button type="button" class="fde-btn" x-on:click="remove()">{{ $i['delete'] }}</button>
                    </div>
                </div>
            </div>

            <div class="fde-box" x-show="current() && props(current()).length > 0">
                <h4>{{ $i['look'] }}</h4>
                <label x-show="current() && current().type === 'field'" style="display:flex;flex-direction:column;gap:.15rem;margin-bottom:.4rem">
                    <span>{{ $i['bound_field'] }}</span>
                    <select class="fde-input" data-bound-field :disabled="current() && isRequired(current())" x-on:change="setField($event.target.value)">
                        @foreach ($config['fields'] as $option)
                            <option value="{{ $option['value'] }}" :selected="current() && current().field === '{{ $option['value'] }}'">{{ $option['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="fde-grid4">
                    <template x-for="key in props(current())" :key="key">
                        <div class="fde-prop" :data-prop="key">
                            <template x-if="kind(key) === 'number'">
                                <label>
                                    <span x-text="i18n.props[key]"></span>
                                    <input type="number" class="fde-input" :data-style="key" :min="numberBounds(key).min" :max="numberBounds(key).max" :step="numberBounds(key).step" :value="styleValue(key)" x-on:change="setStyle(key, $event.target.value)">
                                </label>
                            </template>
                            <template x-if="kind(key) === 'flag'">
                                <label style="flex-direction:row;align-items:center;gap:.35rem;padding-top:1rem">
                                    <input type="checkbox" :data-style="key" :checked="styleValue(key) === true" x-on:change="setStyle(key, $event.target.checked)">
                                    <span x-text="i18n.props[key]"></span>
                                </label>
                            </template>
                            <template x-if="kind(key) === 'choice'">
                                <label>
                                    <span x-text="i18n.props[key]"></span>
                                    <select class="fde-input" :data-style="key" x-on:change="setStyle(key, $event.target.value)">
                                        <template x-for="choice in choices(key)" :key="choice.value">
                                            <option :value="choice.value" :selected="choice.value === styleValue(key)" x-text="choice.label"></option>
                                        </template>
                                    </select>
                                </label>
                            </template>
                            <template x-if="kind(key) === 'color'">
                                <div style="display:flex;flex-direction:column;gap:.15rem">
                                    <span x-text="i18n.props[key]"></span>
                                    <select class="fde-input" :data-style="key" x-on:change="setColorMode(key, $event.target.value)">
                                        <option value="none" :selected="colorMode(key) === 'none'">{{ $i['color_none'] }}</option>
                                        <option value="accent" :selected="colorMode(key) === 'accent'">{{ $i['color_accent'] }}</option>
                                        <option value="custom" :selected="colorMode(key) === 'custom'">{{ $i['color_custom'] }}</option>
                                    </select>
                                    <input type="color" class="fde-input" style="height:1.8rem;padding:.1rem" :data-color="key" x-show="colorMode(key) === 'custom'" :value="colorHex(key)" :aria-label="i18n.props[key]" x-on:change="setColor(key, $event.target.value)">
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
                <div class="fde-btns" style="margin-top:.5rem">
                    <button type="button" class="fde-btn" data-reset-style x-on:click="resetStyle()">{{ $i['reset_style'] }}</button>
                </div>
            </div>

            <div class="fde-box" data-issues>
                <h4>{{ $i['issues'] }}</h4>
                <p class="fde-hint" x-show="issues.length === 0">{{ $i['issues_none'] }}</p>
                <ul class="fde-list" x-show="issues.length > 0" style="max-height:none">
                    <template x-for="(issue, n) in issues" :key="n">
                        <li>
                            <button type="button" class="fde-issue" :data-severity="issue.severity" title="{{ $i['issues_select'] }}" x-on:click="selectIssue(issue)">
                                <strong x-show="issue.severity === 'error'">{{ $i['issues_blocking'] }} : </strong><span x-text="issue.message"></span>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>

            <div class="fde-box">
                <h4>{{ $i['margins'] }}</h4>
                <div class="fde-grid4">
                    <template x-for="side in ['top', 'right', 'bottom', 'left']" :key="side">
                        <label>
                            <span x-text="i18n[side]"></span>
                            <input type="number" step="1" min="0" :max="config.maxMargin" class="fde-input" :data-margin="side" :value="design.margins[side]" x-on:change="setMargin(side, $event.target.value)">
                        </label>
                    </template>
                </div>
            </div>

            <div class="fde-box">
                <h4>{{ $i['elements'] }}</h4>
                <ul class="fde-list">
                    <template x-for="el in design.elements" :key="el.id">
                        <li>
                            <button type="button" :aria-current="selected === el.id ? 'true' : 'false'" :data-list-id="el.id" x-on:click="select(el.id); focusElement(el.id)">
                                <span x-text="describe(el)"></span><span x-show="isRequired(el)"> *</span>
                            </button>
                        </li>
                    </template>
                </ul>
                <p class="fde-hint">* {{ $i['required'] }}</p>
            </div>
        </div>
    </div>
</x-dynamic-component>
