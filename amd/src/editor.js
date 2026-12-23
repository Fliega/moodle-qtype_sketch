// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * The student's drawing during an attempt: toolbar, autosave and offline draft recovery.
 *
 * Every change is written to the hidden answer field, which the quiz autosave picks up whenever it can reach the
 * server. In addition each change is kept in this browser's local storage, so a reload or a dropped connection
 * never loses work: an unsent draft is restored when the page opens again, as long as the server still holds
 * the version the draft was based on.
 *
 * @module     qtype_sketch/editor
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-bitwise */

import Sketchpad from 'qtype_sketch/sketchpad';
import {parse, serialise} from 'qtype_sketch/model';
import {setup as setupView} from 'qtype_sketch/view';
import {getStrings} from 'core/str';
import Pending from 'core/pending';

/**
 * Short hash of a string, to tie a draft to the server version it started from.
 *
 * @param {string} text
 * @returns {string}
 */
const hash = (text) => {
    let h = 0x811c9dc5;
    for (let i = 0; i < text.length; i++) {
        h ^= text.charCodeAt(i);
        h = Math.imul(h, 0x01000193);
    }
    return (h >>> 0).toString(36);
};

/**
 * Local storage that never throws (private mode, quota, disabled storage).
 */
const store = {
    get(key) {
        try {
            return JSON.parse(window.localStorage.getItem(key) || 'null');
        } catch {
            return null;
        }
    },
    set(key, value) {
        try {
            window.localStorage.setItem(key, JSON.stringify(value));
            return true;
        } catch {
            return false;
        }
    },
    remove(key) {
        try {
            window.localStorage.removeItem(key);
        } catch {
            // Nothing to do.
        }
    },
};

/**
 * Wires up a toolbar for a Sketchpad. Shared with the grading view.
 *
 * @param {HTMLElement} toolbar
 * @param {function(): Sketchpad|null} pad Returns the pad being edited.
 * @param {Function} [onToolChange]
 */
export const bindToolbar = (toolbar, pad, onToolChange) => {
    const stamps = toolbar.querySelector('[data-region="stamps"]');
    const select = (button) => {
        toolbar.querySelectorAll('[data-tool]').forEach((b) => b.setAttribute('aria-pressed', b === button ? 'true' : 'false'));
        const current = pad();
        if (current) {
            current.tool = button ? button.dataset.tool : null;
        }
        if (stamps) {
            stamps.hidden = !button || button.dataset.tool !== 'stamps';
        }
        if (button) {
            toolbar.dispatchEvent(new window.CustomEvent('qtype-sketch:tool', {bubbles: true}));
        }
        onToolChange?.(button ? button.dataset.tool : null);
    };
    toolbar.addEventListener('click', (e) => {
        const current = pad();
        const tool = e.target.closest('[data-tool]');
        if (tool && !tool.disabled) {
            select(tool);
            return;
        }
        const stamp = e.target.closest('[data-stamp]');
        if (stamp && current) {
            current.stamp = stamp.dataset.stamp;
            stamps.querySelectorAll('[data-stamp]').forEach((b) => b.setAttribute('aria-pressed', b === stamp ? 'true' : 'false'));
            return;
        }
        const toggle = e.target.closest('[data-switch]');
        if (toggle && current) {
            const on = toggle.getAttribute('aria-pressed') !== 'true';
            toggle.setAttribute('aria-pressed', on ? 'true' : 'false');
            if (toggle.dataset.switch === 'autobeautify') {
                current.beautify = on;
            } else {
                current.snapToGrid = on;
            }
            return;
        }
        const action = e.target.closest('[data-action="undo"], [data-action="redo"]');
        if (action && current) {
            current[action.dataset.action]();
        }
    });
    toolbar.querySelector('[data-region="colour"]')?.addEventListener('input', (e) => {
        if (pad()) {
            pad().colour = e.target.value;
        }
    });
    toolbar.querySelector('[data-region="width"]')?.addEventListener('change', (e) => {
        if (pad()) {
            pad().width = Number(e.target.value);
        }
    });
    return {select};
};

/**
 * Undo, redo and text-by-keyboard shortcuts while focus is inside the widget.
 *
 * @param {HTMLElement} root
 * @param {function(): Sketchpad|null} pad
 */
export const bindKeys = (root, pad) => {
    root.addEventListener('keydown', (e) => {
        const current = pad();
        if (!current || e.target.closest('input, textarea, select')) {
            return;
        }
        const key = e.key.toLowerCase();
        if ((e.ctrlKey || e.metaKey) && key === 'z') {
            e.preventDefault();
            if (e.shiftKey) {
                current.redo();
            } else {
                current.undo();
            }
        } else if ((e.ctrlKey || e.metaKey) && key === 'y') {
            e.preventDefault();
            current.redo();
        } else if (key === 'enter' && e.target.dataset.region === 'viewport' && current.tool === 'text') {
            e.preventDefault();
            current.openTextAtCentre();
        }
    });
};

/**
 * Starts the editor.
 *
 * @param {string} selector The widget.
 */
export const init = async(selector) => {
    const root = document.querySelector(selector);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    const pending = new Pending('qtype_sketch/editor:init');
    const config = JSON.parse(root.dataset.config || '{}');
    const input = root.querySelector('[data-region="answer"]');
    const viewport = root.querySelector('[data-region="viewport"]');
    const svg = viewport.querySelector('svg');
    const status = root.querySelector('[data-region="status"]');
    const width = Number(root.dataset.width);
    const height = Number(root.dataset.height);
    const toolbar = root.querySelector('.qtype-sketch-toolbar');
    const [strDraftRestored, strSavedLocally, strTooLarge, strText] = await getStrings([
        {key: 'draftrestored', component: 'qtype_sketch'},
        {key: 'savedlocally', component: 'qtype_sketch'},
        {key: 'toolarge', component: 'qtype_sketch'},
        {key: 'tool_text', component: 'qtype_sketch'},
    ]);
    const say = (text, kind = 'info') => {
        status.textContent = text;
        status.dataset.kind = kind;
    };

    // Recover an unsent draft made on top of what the server still has.
    const serverValue = input.value;
    const base = hash(serverValue);
    const draft = config.draftkey ? store.get(config.draftkey) : null;
    let items = parse(serverValue);
    if (draft && draft.base === base && draft.json !== serverValue && parse(draft.json).length) {
        items = parse(draft.json);
        input.value = draft.json;
        say(strDraftRestored, 'restored');
    } else if (draft) {
        store.remove(config.draftkey);
    }

    let draftTimer = null;
    const saveDraft = (json) => {
        if (!config.draftkey || !config.draftinterval) {
            return;
        }
        window.clearTimeout(draftTimer);
        draftTimer = window.setTimeout(() => {
            if (store.set(config.draftkey, {base, json, time: Date.now()})) {
                say(strSavedLocally);
            }
        }, config.draftinterval * 1000);
    };

    const undoButton = toolbar.querySelector('[data-action="undo"]');
    let view = null;
    const redoButton = toolbar.querySelector('[data-action="redo"]');
    const pad = new Sketchpad({
        svg,
        layer: svg.querySelector('.qtype-sketch-student'),
        viewport,
        width,
        height,
        grid: config.grid || 25,
        prefix: `${root.id}-s`,
        items,
        textLabel: strText,
        onChange: (changed) => {
            const json = serialise(changed);
            if (new window.TextEncoder().encode(json).length > config.maxbytes) {
                pad.reject();
                say(strTooLarge, 'error');
                return;
            }
            input.value = json;
            // The quiz autosave also polls hidden fields; the events make other listeners notice at once.
            input.dispatchEvent(new window.Event('input', {bubbles: true}));
            input.dispatchEvent(new window.Event('change', {bubbles: true}));
            undoButton.disabled = !pad.undoStack.length;
            redoButton.disabled = !pad.redoStack.length;
            saveDraft(json);
            view?.refresh();
        },
    });

    const {select} = bindToolbar(toolbar, () => pad);
    bindKeys(root, () => pad);
    view = setupView(root, svg, width, height, {onGesture: () => pad.cancel()});
    select(toolbar.querySelector('[data-tool]'));
    pad.enable();

    input.form?.addEventListener('submit', () => {
        if (config.draftkey) {
            store.remove(config.draftkey);
        }
    });
    pending.resolve();
};
