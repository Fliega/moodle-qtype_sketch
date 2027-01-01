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
 * Grading view: annotation passes, model comparison and stroke replay.
 *
 * Each teacher draws in their own pass. Changes save themselves a moment after the last stroke or keystroke,
 * with the last known modification time, so a pass edited in two places reports the conflict instead of losing
 * work. Other graders' passes appear with Refresh.
 *
 * @module     qtype_sketch/annotations
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Templates from 'core/templates';
import Pending from 'core/pending';
import Prefetch from 'core/prefetch';
import {add as addToast} from 'core/toast';
import {getStrings} from 'core/str';
import Sketchpad from 'qtype_sketch/sketchpad';
import {parse, serialise, svgEl, renderInto} from 'qtype_sketch/model';
import {setup as setupView} from 'qtype_sketch/view';
import {request as call, KEEPALIVE} from 'qtype_sketch/request';
import {bindToolbar, bindKeys} from 'qtype_sketch/editor';

/** @type {string[]} Strings used by the grading view. */
const STRINGS = ['saving', 'saved', 'errorconflict', 'conflicttitle', 'deletepass_confirm', 'deletepass', 'passdeleted',
    'passcreated', 'toolarge', 'notsaved', 'errorsession', 'errorserver', 'replaypause',
    'strokereplay', 'onion_value', 'pinsone', 'pinsmany'];

/** @type {number} Delay before saving after the last change, in ms. */
const SAVE_DELAY = 1200;

/** @type {number} Delay before the next try when the server does not answer, in ms. */
const RETRY_DELAY = 15000;

// When the message is needed, there may be no connection to load its window.
Prefetch.prefetchTemplates(['core/local/modal/alert', 'qtype_sketch/pass_card']);

/** @type {string[]} Error codes of an ended session. */
const SESSION_ERRORS = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'];

/**
 * The grading view of one attempt.
 */
class Grading {

    /**
     * Constructor.
     *
     * @param {HTMLElement} root
     */
    constructor(root) {
        this.root = root;
        this.config = JSON.parse(root.dataset.config || '{}');
        this.qaid = this.config.qaid;
        this.svg = root.querySelector('[data-region="viewport"] svg');
        this.viewport = root.querySelector('[data-region="viewport"]');
        this.width = Number(root.dataset.width);
        this.height = Number(root.dataset.height);
        this.passes = new Map(JSON.parse(root.dataset.passes || '[]').map((p) => [p.id, p]));
        this.studentLayer = this.svg.querySelector('.qtype-sketch-student');
        this.studentItems = [];
        this.editing = null;
        this.pad = null;
        this.timers = new Map();
        this.sleeping = new Set();
        this.loggedout = false;
        this.toolbar = root.querySelector('.qtype-sketch-toolbar--grading');
        this.list = root.querySelector('[data-region="passes"]');
    }

    /**
     * Wires everything up.
     */
    async start() {
        const values = await getStrings(STRINGS.map((key) => ({key, component: 'qtype_sketch'})));
        this.strings = Object.fromEntries(STRINGS.map((key, i) => [key, values[i]]));

        // The student layer was painted by the server; rebuild its item list from the stored answer for replay.
        this.studentItems = parse(this.root.dataset.student || '');
        this.view = setupView(this.root, this.svg, this.width, this.height, {onGesture: () => this.pad?.cancel()});
        const {select} = bindToolbar(this.toolbar, () => this.pad);
        this.selectTool = select;
        bindKeys(this.root, () => this.pad);
        this.setupOnion();
        this.setupReplay();

        this.root.addEventListener('click', (e) => this.click(e));
        this.list.addEventListener('input', (e) => {
            const notes = e.target.closest('[data-region="notes"]');
            if (notes) {
                const id = Number(notes.closest('[data-pass-id]').dataset.passId);
                this.passes.get(id).notes = notes.value;
                this.scheduleSave(id, {notes: true});
            }
        });
        window.addEventListener('beforeunload', (e) => this.leave(e));
        document.addEventListener('visibilitychange', () => this.wake());
        this.root.querySelectorAll('[data-action="newpass"], [data-action="refresh"]').forEach((button) => {
            button.disabled = false;
        });
    }

    /**
     * Sends what is waiting when the page is left, and asks first when that cannot be finished in the background.
     *
     * @param {BeforeUnloadEvent} e
     */
    leave(e) {
        this.timers.forEach((entry, id) => {
            const pass = this.passes.get(id);
            const waiting = entry.what.drawing || entry.what.notes;
            const size = new window.TextEncoder().encode(pass.drawing + pass.notes).length;
            if (entry.failed || this.loggedout || (entry.running && waiting) || size > KEEPALIVE / 2) {
                e.preventDefault();
            } else {
                this.save(id);
            }
        });
    }

    /**
     * Tells what went wrong, in place of the answer of the server.
     *
     * @param {Error|Object} error
     */
    report(error) {
        if (SESSION_ERRORS.includes(error.errorcode)) {
            Notification.alert(this.strings.notsaved, this.strings.errorsession);
        } else if (error.errorcode && error.message) {
            Notification.alert(this.strings.notsaved, error.message);
        } else {
            Notification.alert(this.strings.notsaved, this.strings.errorserver);
        }
    }

    /**
     * Button clicks.
     *
     * @param {MouseEvent} e
     */
    click(e) {
        const button = e.target.closest('[data-action]');
        if (!button || !this.root.contains(button)) {
            return;
        }
        const card = button.closest('[data-pass-id]');
        const id = card ? Number(card.dataset.passId) : null;
        switch (button.dataset.action) {
            case 'newpass':
                this.newPass(button);
                break;
            case 'editpass':
                this.toggleEdit(id);
                break;
            case 'togglepass':
                this.toggleVisible(id, button);
                break;
            case 'deletepass':
                this.deletePass(id);
                break;
            case 'refresh':
                this.refresh();
                break;
            case 'replay':
                this.playReplay();
                break;
        }
    }

    /**
     * The SVG group of a pass, created when missing.
     *
     * @param {Object} pass
     * @returns {SVGGElement}
     */
    group(pass) {
        let group = this.svg.querySelector(`.qtype-sketch-annotation[data-annotation-id="${pass.id}"]`);
        if (!group) {
            group = svgEl('g', {'class': 'qtype-sketch-annotation', 'data-annotation-id': pass.id,
                style: `--qtype-sketch-pass:${pass.color}`});
            this.svg.append(group);
        }
        return group;
    }

    /**
     * Template context of a pass card.
     *
     * @param {Object} pass
     * @returns {Object}
     */
    cardContext(pass) {
        const icons = this.root.querySelector('.qtype-sketch-panel');
        const pins = parse(pass.drawing).filter((i) => i.k === 'pin').length;
        return {...pass, time: pass.timestr, hasnotes: pass.notes.trim() !== '', pins,
            pinslabel: (pins === 1 ? this.strings.pinsone : this.strings.pinsmany).replace('{$a}', String(pins)),
            grader: {qaid: this.qaid},
            iconeye: icons.dataset.iconEye, iconpen: icons.dataset.iconPen, icontrash: icons.dataset.iconTrash};
    }

    /**
     * Adds or replaces a pass card.
     *
     * @param {Object} pass
     */
    async renderCard(pass) {
        const {html, js} = await Templates.renderForPromise('qtype_sketch/pass_card', this.cardContext(pass));
        if (this.passes.get(pass.id) !== pass || this.timers.has(pass.id)) {
            // Somebody has typed into the card meanwhile.
            return;
        }
        const old = this.list.querySelector(`[data-pass-id="${pass.id}"]`);
        if (old) {
            Templates.replaceNode(old, html, js);
        } else {
            Templates.appendNodeContents(this.list, html, js);
        }
        this.showVisible(pass.id, this.group(pass).style.display !== 'none');
        this.root.querySelector('[data-region="nopasses"]').hidden = this.passes.size > 0;
    }

    /**
     * Starts a new pass and opens it for drawing.
     *
     * @param {HTMLButtonElement} button
     */
    async newPass(button) {
        const pending = new Pending('qtype_sketch/annotations:newpass');
        button.disabled = true;
        try {
            const pass = await call('qtype_sketch_save_annotation', {questionattemptid: this.qaid});
            this.passes.set(pass.id, pass);
            this.group(pass);
            await this.renderCard(pass);
            this.toggleEdit(pass.id);
            addToast(this.strings.passcreated);
        } catch (error) {
            this.report(error);
        } finally {
            button.disabled = false;
            pending.resolve();
        }
    }

    /**
     * Opens or closes a pass for drawing.
     *
     * @param {number} id
     */
    toggleEdit(id) {
        const wasEditing = this.editing;
        if (this.pad) {
            this.flush(this.editing);
            this.pad.disable();
            this.pad = null;
            this.editing = null;
        }
        this.list.querySelectorAll('[data-action="editpass"]').forEach((b) => b.setAttribute('aria-pressed', 'false'));
        this.list.querySelectorAll('[data-pass-id]').forEach((c) => c.classList.remove('qtype-sketch-pass--active'));
        const tools = this.toolbar.querySelectorAll('[data-tool]');
        if (wasEditing === id || !this.passes.get(id)?.canedit) {
            tools.forEach((t) => {
                t.disabled = true;
            });
            this.selectTool(null);
            return;
        }
        const pass = this.passes.get(id);
        const group = this.group(pass);
        this.showVisible(id, true);
        this.editing = id;
        this.pad = new Sketchpad({
            svg: this.svg, layer: group, viewport: this.viewport, width: this.width, height: this.height,
            grid: this.config.grid || 25, prefix: `${this.root.id}-a${id}`, items: parse(pass.drawing),
            passColour: pass.color,
            onChange: (items) => {
                const drawing = serialise(items);
                if (items.length > this.config.maxitems
                        || new window.TextEncoder().encode(drawing).length > this.config.maxbytes) {
                    this.pad.reject();
                    addToast(this.strings.toolarge, {type: 'warning'});
                    return;
                }
                pass.drawing = drawing;
                this.view.refresh();
                this.scheduleSave(id, {drawing: true});
            },
        });
        this.pad.colour = pass.color;
        const colour = this.toolbar.querySelector('[data-region="colour"]');
        if (colour) {
            colour.value = pass.color;
        }
        tools.forEach((t) => {
            t.disabled = false;
        });
        this.selectTool(this.toolbar.querySelector('[data-tool="pen"]'));
        this.pad.enable();
        const card = this.list.querySelector(`[data-pass-id="${id}"]`);
        card.classList.add('qtype-sketch-pass--active');
        card.querySelector('[data-action="editpass"]')?.setAttribute('aria-pressed', 'true');
    }

    /**
     * Shows or hides a pass.
     *
     * @param {number} id
     * @param {HTMLButtonElement} button
     */
    toggleVisible(id, button) {
        this.showVisible(id, button.getAttribute('aria-pressed') !== 'true');
    }

    /**
     * Shows or hides the layer of a pass, and says so on its button.
     *
     * @param {number} id
     * @param {boolean} visible
     */
    showVisible(id, visible) {
        this.group(this.passes.get(id)).style.display = visible ? '' : 'none';
        this.list.querySelector(`[data-pass-id="${id}"] [data-action="togglepass"]`)
            ?.setAttribute('aria-pressed', visible ? 'true' : 'false');
    }

    /**
     * Saves a pass a moment after the last change.
     *
     * @param {number} id
     * @param {Object} what {drawing: bool, notes: bool}
     */
    scheduleSave(id, what) {
        const entry = this.timers.get(id) || {what: {}, timer: null, pending: null, running: null, failed: false};
        Object.assign(entry.what, what);
        entry.pending?.resolve();
        entry.pending = new Pending('qtype_sketch/annotations:save');
        this.plan(id, entry, SAVE_DELAY);
        this.timers.set(id, entry);
        this.setSaveState(id, entry.failed ? this.strings.notsaved : this.strings.saving);
    }

    /**
     * Saves a pass after a while. Once the login has ended, a page in the background waits until somebody looks at it again.
     *
     * Its request would meet the login that is just going on in another tab: Moodle answers it with a new empty session,
     * and the cookie of that session ends the new login.
     *
     * @param {number} id
     * @param {Object} entry
     * @param {number} delay In milliseconds.
     */
    plan(id, entry, delay) {
        window.clearTimeout(entry.timer);
        entry.timer = window.setTimeout(() => {
            if (this.loggedout && document.hidden) {
                this.sleeping.add(id);
                entry.pending?.resolve();
            } else {
                this.save(id);
            }
        }, delay);
    }

    /**
     * Saves what has waited in the background.
     */
    wake() {
        if (document.hidden) {
            return;
        }
        const ids = [...this.sleeping].filter((id) => this.timers.has(id));
        this.sleeping.clear();
        ids.forEach((id) => this.save(id));
    }

    /**
     * Saves now if a save is waiting.
     *
     * @param {number|null} id
     */
    async flush(id) {
        if (id !== null && this.timers.has(id)) {
            await this.save(id);
        }
    }

    /**
     * Saves the changed parts of a pass, one request after the other: each one names the time of the last change.
     *
     * @param {number} id
     * @returns {Promise}
     */
    save(id) {
        const entry = this.timers.get(id);
        window.clearTimeout(entry.timer);
        const running = (entry.running ? entry.running.then(() => this.send(id, entry)) : this.send(id, entry)).finally(() => {
            // Another save may be waiting for this one. Then the next has to wait for that.
            if (entry.running === running) {
                entry.running = null;
                entry.pending?.resolve();
            }
        });
        entry.running = running;
        return running;
    }

    /**
     * Sends one request. What could not be saved stays in the entry.
     *
     * @param {number} id
     * @param {Object} entry
     */
    async send(id, entry) {
        const {drawing, notes} = entry.what;
        const pass = this.passes.get(id);
        if (!pass || entry.conflict || (!drawing && !notes)) {
            return;
        }
        const args = {questionattemptid: this.qaid, annotationid: id, expectedmodified: pass.timemodified,
            ...(drawing && {drawing: pass.drawing}), ...(notes && {notes: pass.notes})};
        const whole = {...args, drawing: pass.drawing, notes: pass.notes};
        entry.what = {};
        try {
            if (entry.unanswered) {
                // The server may have stored the last request although no answer came. Sent once more with the whole pass,
                // it either finds everything stored or stores it, and tells the time of the last change.
                const {timemodified} = await call('qtype_sketch_save_annotation', entry.unanswered);
                entry.unanswered = null;
                pass.timemodified = timemodified;
                args.expectedmodified = timemodified;
                whole.expectedmodified = timemodified;
            }
            const saved = await call('qtype_sketch_save_annotation', args);
            this.loggedout = false;
            pass.timemodified = saved.timemodified;
            pass.timestr = saved.timestr;
            entry.failed = false;
            const card = this.list.querySelector(`[data-pass-id="${id}"]`);
            card.querySelector('[data-region="passtime"]').textContent = saved.timestr;
            if (!entry.what.drawing && !entry.what.notes) {
                this.timers.delete(id);
                this.setSaveState(id, this.strings.saved);
            }
        } catch (error) {
            if (!this.passes.has(id)) {
                // The pass was deleted meanwhile.
                return;
            }
            entry.what = {...(drawing && {drawing}), ...(notes && {notes}), ...entry.what};
            entry.unanswered = error.errorcode ? null : (entry.unanswered ?? whole);
            this.failed(id, entry, error);
        }
    }

    /**
     * Keeps a change that was not saved, tells the teacher once, and tries again when the server did not answer.
     *
     * @param {number} id
     * @param {Object} entry
     * @param {Error|Object} error
     */
    failed(id, entry, error) {
        const first = !entry.failed;
        this.loggedout ||= SESSION_ERRORS.includes(error.errorcode);
        entry.failed = true;
        this.setSaveState(id, this.strings.notsaved);
        if (error.errorcode === 'errorconflict') {
            entry.conflict = true;
            Notification.alert(this.strings.conflicttitle, this.strings.errorconflict);
            return;
        }
        if (first) {
            this.report(error);
        }
        if (!error.errorcode) {
            this.plan(id, entry, RETRY_DELAY);
        }
    }

    /**
     * Updates the small save status under a card's notes.
     *
     * @param {number} id
     * @param {string} text
     */
    setSaveState(id, text) {
        const state = this.list.querySelector(`[data-pass-id="${id}"] [data-region="savestate"]`);
        if (state) {
            state.textContent = text;
        }
    }

    /**
     * Deletes a pass after confirmation.
     *
     * @param {number} id
     */
    async deletePass(id) {
        if (this.asking) {
            return;
        }
        // A second click must not open a second question above the first.
        this.asking = true;
        try {
            await Notification.deleteCancel(this.strings.deletepass, this.strings.deletepass_confirm, undefined,
                () => this.removePass(id), () => null);
        } catch (error) {
            this.report(error);
        } finally {
            this.asking = false;
        }
    }

    /**
     * Deletes a pass on the server and then on the page. If that fails, the pass and its unsaved changes stay.
     *
     * @param {number} id
     */
    async removePass(id) {
        const pending = new Pending('qtype_sketch/annotations:delete');
        const entry = this.timers.get(id);
        try {
            window.clearTimeout(entry?.timer);
            await entry?.running;
            // The request that has just ended may have planned the next try.
            window.clearTimeout(entry?.timer);
            try {
                await call('qtype_sketch_delete_annotation', {annotationid: id});
            } catch (error) {
                if (error.errorcode !== 'errornoannotation') {
                    throw error;
                }
                // Somebody else was faster, or the answer to an earlier request was lost.
            }
            const late = this.timers.get(id);
            window.clearTimeout(late?.timer);
            late?.pending?.resolve();
            this.timers.delete(id);
            if (this.editing === id) {
                this.toggleEdit(id);
            }
            this.group(this.passes.get(id)).remove();
            this.list.querySelector(`[data-pass-id="${id}"]`)?.remove();
            this.passes.delete(id);
            this.root.querySelector('[data-region="nopasses"]').hidden = this.passes.size > 0;
            addToast(this.strings.passdeleted);
        } catch (error) {
            if (this.timers.has(id)) {
                this.scheduleSave(id, {});
            }
            this.report(error);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Reloads all passes, keeping the one being edited.
     */
    async refresh() {
        const pending = new Pending('qtype_sketch/annotations:refresh');
        try {
            await Promise.all([...this.timers.keys()].map((id) => this.flush(id)));
            // A pass that was changed in another window is loaded again, as the message has announced.
            [...this.timers].filter(([, entry]) => entry.conflict).forEach(([id]) => {
                this.timers.delete(id);
                if (this.editing === id) {
                    this.toggleEdit(id);
                }
            });
            const result = await call('qtype_sketch_get_annotations', {questionattemptid: this.qaid});
            const ids = new Set(result.passes.map((p) => p.id));
            [...this.passes.keys()].filter((id) => !this.timers.has(id) && !ids.has(id) && id !== this.editing).forEach((id) => {
                this.group(this.passes.get(id)).remove();
                this.list.querySelector(`[data-pass-id="${id}"]`)?.remove();
                this.passes.delete(id);
            });
            for (const pass of result.passes) {
                if (pass.id === this.editing || this.timers.has(pass.id)) {
                    continue;
                }
                this.passes.set(pass.id, pass);
                renderInto(this.group(pass), parse(pass.drawing), {width: this.width, height: this.height,
                    prefix: `${this.root.id}-a${pass.id}`, passColour: pass.color});
                await this.renderCard(pass);
            }
        } catch (error) {
            this.report(error);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Model solution behind the student's work, blended with a slider.
     */
    setupOnion() {
        const slider = this.root.querySelector('[data-region="onion"]');
        const url = this.root.querySelector('.qtype-sketch-panel')?.dataset.modelurl;
        if (!slider || !url) {
            return;
        }
        const image = svgEl('image', {href: url, x: 0, y: 0, width: this.width, height: this.height,
            preserveAspectRatio: 'xMidYMid meet', 'class': 'qtype-sketch-model', opacity: 0});
        this.studentLayer.before(image);
        slider.addEventListener('input', () => {
            const value = Number(slider.value);
            image.setAttribute('opacity', String(1 - value / 100));
            this.studentLayer.setAttribute('opacity', String(Math.max(0.15, value / 100)));
            slider.setAttribute('aria-valuetext', this.strings.onion_value.replace('{$a}', String(value)));
        });
    }

    /**
     * Stroke replay: shows the student's drawing in the order it was made.
     */
    setupReplay() {
        this.replay = this.root.querySelector('[data-region="replay"]');
        if (!this.replay) {
            return;
        }
        this.replay.addEventListener('input', () => {
            this.stopReplay();
            this.showReplay(Number(this.replay.value));
        });
    }

    /**
     * Draws the first part of the student's work.
     *
     * @param {number} percent
     */
    showReplay(percent) {
        const count = Math.round(this.studentItems.length * percent / 100);
        renderInto(this.studentLayer, this.studentItems.slice(0, count), {width: this.width, height: this.height,
            prefix: `${this.root.id}-r`});
    }

    /**
     * Plays the replay from the start, or pauses it.
     */
    playReplay() {
        const label = this.root.querySelector('[data-region="replaylabel"]');
        if (this.playing) {
            this.stopReplay();
            return;
        }
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const duration = Math.min(12000, Math.max(3000, this.studentItems.length * 60));
        const resumeAt = Number(this.replay.value) >= 100 ? 0 : Number(this.replay.value);
        const start = window.performance.now() - resumeAt * duration / 100;
        label.textContent = this.strings.replaypause;
        this.playing = true;
        let lastStep = -1;
        const tick = (now) => {
            if (!this.playing) {
                return;
            }
            let percent = Math.min(100, (now - start) / duration * 100);
            if (reduced) {
                // Without motion: advance in tenths rather than continuously.
                percent = Math.floor(percent / 10) * 10;
            }
            if (percent !== lastStep) {
                lastStep = percent;
                this.replay.value = String(Math.round(percent));
                this.showReplay(percent);
            }
            if (percent >= 100) {
                this.stopReplay();
                return;
            }
            this.frame = window.requestAnimationFrame(tick);
        };
        this.frame = window.requestAnimationFrame(tick);
    }

    /**
     * Stops a running replay.
     */
    stopReplay() {
        this.playing = false;
        window.cancelAnimationFrame(this.frame);
        const label = this.root.querySelector('[data-region="replaylabel"]');
        if (label) {
            label.textContent = this.strings.strokereplay;
        }
    }
}

/**
 * Starts the grading view.
 *
 * @param {string} selector The widget.
 */
export const init = async(selector) => {
    const root = document.querySelector(selector);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    const pending = new Pending('qtype_sketch/annotations:init');
    try {
        await new Grading(root).start();
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};

