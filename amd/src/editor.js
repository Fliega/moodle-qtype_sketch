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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Sketchpad from 'qtype_sketch/sketchpad';
import {parse, serialise} from 'qtype_sketch/model';
import {setup as setupView} from 'qtype_sketch/view';
import * as drafts from 'qtype_sketch/drafts';
import {getStrings} from 'core/str';
import Pending from 'core/pending';

/**
 * Fingerprint of a drawing. A shape never changes once it was drawn, so the ids are enough.
 *
 * @param {Array} items
 * @returns {string}
 */
const fingerprint = (items) => drafts.hash(items.map((item) => item.id).join(' '));

/** @type {number} How many earlier states of a drawing a draft remembers. */
const KNOWN = 1000;

/**
 * An answer of the server has to be this much newer than the copy in the browser to replace it, in ms. A slow server may
 * date an answer later than the strokes that were drawn while it was on its way.
 *
 * @type {number}
 */
const MARGIN = 30000;

/**
 * Difference between the clocks of the server and of this device, in ms.
 *
 * @param {number} now Time of the server when it made the page, in seconds.
 * @returns {number|null} Null when the page comes from the cache of the browser and tells an old time.
 */
const clockDifference = (now) => {
    const entry = window.performance.getEntriesByType('navigation')[0];
    if (!now || !entry || entry.transferSize === 0 || (entry.transferSize === undefined && entry.type === 'back_forward')) {
        return null;
    }
    // Counted from the request: rather too late than too early, a copy must not look older than it is.
    return now * 1000 - (window.performance.timeOrigin + entry.requestStart);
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

    // Recover an unsent draft. It is newer than the drawing on the server when it went through that state: the autosave
    // of the quiz may have stored some of the strokes in between. An answer that was stored long after the last stroke here
    // comes from another device, where strokes may have been deleted.
    const draft = config.draftkey ? await drafts.read(config.draftkey) : null;
    const stored = input.value;
    let items = parse(stored);
    let known = [fingerprint(items)];
    const drafted = parse(draft?.json);
    const outdated = draft?.changed && config.answertime * 1000 > draft.changed + MARGIN;
    const isnewer = !outdated && Array.isArray(draft?.known) && draft.known.includes(known[0]) && fingerprint(drafted) !== known[0];
    if (isnewer && drafted.length) {
        items = drafted;
        known = draft.known;
        input.value = draft.json;
        say(strDraftRestored, 'restored');
    } else if (draft) {
        drafts.remove(config.draftkey);
    }

    const difference = clockDifference(config.now);
    // A drawing from the time before the limit was lowered may still be changed, as on the server.
    const bytes = (text) => new window.TextEncoder().encode(text).length;
    const maxbytes = Math.max(config.maxbytes, bytes(stored));
    let draftTimer = null;
    let changed = false;
    let lastChange = null;
    const writeDraft = (sent = false) => {
        window.clearTimeout(draftTimer);
        return changed && drafts.write(config.draftkey, {known, json: input.value, time: Date.now(), changed: lastChange}, sent);
    };
    const saveDraft = () => {
        if (!config.draftkey || !config.draftinterval) {
            return;
        }
        changed = true;
        lastChange = difference === null ? null : Date.now() + difference;
        window.clearTimeout(draftTimer);
        draftTimer = window.setTimeout(() => {
            if (writeDraft()) {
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
        onChange: (current) => {
            const json = serialise(current);
            if (current.length > config.maxitems || bytes(json) > maxbytes) {
                pad.reject();
                say(strTooLarge, 'error');
                return;
            }
            input.value = json;
            known = [...known.slice(1 - KNOWN), fingerprint(current)];
            // The quiz autosave also polls hidden fields; the events make other listeners notice at once.
            input.dispatchEvent(new window.Event('input', {bubbles: true}));
            input.dispatchEvent(new window.Event('change', {bubbles: true}));
            undoButton.disabled = !pad.undoStack.length;
            redoButton.disabled = !pad.redoStack.length;
            saveDraft();
            view?.refresh();
        },
    });

    const {select} = bindToolbar(toolbar, () => pad);
    bindKeys(root, () => pad);
    view = setupView(root, svg, width, height, {onGesture: () => pad.cancel()});
    select(toolbar.querySelector('[data-tool]'));
    pad.enable();

    let sent = false;
    input.form?.addEventListener('submit', () => {
        sent = true;
        writeDraft(true);
    });
    // A reload or a closed tab does not wait for the timer.
    window.addEventListener('pagehide', () => writeDraft(sent));
    pending.resolve();
};
