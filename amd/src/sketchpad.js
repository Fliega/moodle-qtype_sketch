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
 * Drawing engine for one layer: pointer input, tools, undo and redo.
 *
 * Used for the student's drawing and for each teacher annotation pass. Input comes from Pointer Events, so mouse,
 * touch and pens (with pressure) all work; coalesced events give the full 120 Hz pen rate where the browser has
 * it, and the preview is redrawn at most once per animation frame. Once a pen has been used, touches on the
 * canvas are ignored so a resting palm does not draw.
 *
 * @module     qtype_sketch/sketchpad
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {svgEl, renderInto, itemElement, newId} from 'qtype_sketch/model';
import {simplify, linePath, outline, recognise, snap} from 'qtype_sketch/geometry';

/** @type {number} Undo depth. */
const HISTORY = 200;

/** @type {Object} Text size per stroke width. */
const FONT_SIZES = {"2": 18, "4": 24, "8": 36};

/**
 * One editable layer.
 */
export default class Sketchpad {

    /**
     * Constructor.
     *
     * @param {Object} opts
     * @param {SVGSVGElement} opts.svg The drawing.
     * @param {SVGGElement} opts.layer The group this pad edits.
     * @param {HTMLElement} opts.viewport Scrolling container, for the text input.
     * @param {number} opts.width
     * @param {number} opts.height
     * @param {number} opts.grid
     * @param {string} opts.prefix Unique id prefix for masks.
     * @param {Array} opts.items Initial items.
     * @param {Function} opts.onChange Called with the items after every change.
     * @param {string} [opts.passColour] Pin colour.
     */
    constructor(opts) {
        Object.assign(this, opts);
        // The option width is the drawing width; this.width is the stroke width chosen in the toolbar.
        this.canvasWidth = opts.width;
        this.items = opts.items.slice();
        this.undoStack = [];
        this.redoStack = [];
        this.tool = null;
        this.colour = '#1d4ed8';
        this.width = 4;
        this.stamp = null;
        this.beautify = false;
        this.snapToGrid = false;
        this.enabled = false;
        this.active = null;
        this.penSeen = false;
        this.frame = null;
        this.handlers = {
            down: (e) => this.pointerDown(e),
            move: (e) => this.pointerMove(e),
            up: (e) => this.pointerUp(e),
        };
        this.render();
    }

    /**
     * Starts listening to the drawing surface.
     */
    enable() {
        if (this.enabled) {
            return;
        }
        this.enabled = true;
        this.svg.addEventListener('pointerdown', this.handlers.down);
        this.svg.addEventListener('pointermove', this.handlers.move);
        this.svg.addEventListener('pointerup', this.handlers.up);
        this.svg.addEventListener('pointercancel', this.handlers.up);
        this.svg.classList.add('qtype-sketch-drawing');
    }

    /**
     * Stops listening, finishing any stroke in progress.
     */
    disable() {
        if (!this.enabled) {
            return;
        }
        this.finish();
        this.enabled = false;
        this.svg.removeEventListener('pointerdown', this.handlers.down);
        this.svg.removeEventListener('pointermove', this.handlers.move);
        this.svg.removeEventListener('pointerup', this.handlers.up);
        this.svg.removeEventListener('pointercancel', this.handlers.up);
        this.svg.classList.remove('qtype-sketch-drawing');
    }

    /**
     * Redraws the layer from the items.
     *
     * @param {Array} [items] Defaults to all items; replay passes a prefix.
     */
    render(items = this.items) {
        renderInto(this.layer, items, {width: this.width0(), height: this.height, prefix: this.prefix,
            passColour: this.passColour});
    }

    /**
     * Drawing width (the property name width is the stroke width).
     *
     * @returns {number}
     */
    width0() {
        return this.canvasWidth;
    }

    /**
     * Records the current state for undo and applies a change.
     *
     * @param {Array} items New items.
     */
    commit(items) {
        this.undoStack.push(this.items);
        if (this.undoStack.length > HISTORY) {
            this.undoStack.shift();
        }
        this.redoStack = [];
        this.items = items;
        this.render();
        this.onChange(this.items);
    }

    /**
     * Undo.
     *
     * @returns {boolean} Whether something was undone.
     */
    undo() {
        if (!this.undoStack.length) {
            return false;
        }
        this.redoStack.push(this.items);
        this.items = this.undoStack.pop();
        this.render();
        this.onChange(this.items);
        return true;
    }

    /**
     * Redo.
     *
     * @returns {boolean} Whether something was redone.
     */
    redo() {
        if (!this.redoStack.length) {
            return false;
        }
        this.undoStack.push(this.items);
        this.items = this.redoStack.pop();
        this.render();
        this.onChange(this.items);
        return true;
    }

    /**
     * Undoes the last change without keeping it for redo, for changes the caller refuses (for example too large).
     */
    reject() {
        if (this.undoStack.length) {
            this.items = this.undoStack.pop();
            this.render();
        }
    }

    /**
     * Pointer position in drawing coordinates.
     *
     * @param {PointerEvent} e
     * @returns {{x:number, y:number, p:number}}
     */
    point(e) {
        const matrix = this.svg.getScreenCTM().inverse();
        const pt = new window.DOMPoint(e.clientX, e.clientY).matrixTransform(matrix);
        const pressure = e.pointerType === 'pen' ? (e.pressure || 0.5) : 0.5;
        return {x: Math.max(0, Math.min(this.width0(), pt.x)), y: Math.max(0, Math.min(this.height, pt.y)), p: pressure};
    }

    /**
     * Snaps a point when snapping is on.
     *
     * @param {Object} pt
     * @returns {Object}
     */
    snapped(pt) {
        return this.snapToGrid ? {...pt, x: snap(pt.x, this.grid), y: snap(pt.y, this.grid)} : pt;
    }

    /**
     * Starts a stroke or shape.
     *
     * @param {PointerEvent} e
     */
    pointerDown(e) {
        if (!this.tool || (e.pointerType === 'mouse' && e.button !== 0)
                || this.svg.closest('.qtype-sketch--pan, .qtype-sketch--panning')) {
            return;
        }
        if (e.pointerType === 'pen') {
            this.penSeen = true;
        } else if (e.pointerType === 'touch' && this.penSeen) {
            return;
        }
        if (this.active && this.active.touch && e.pointerType === 'pen') {
            // The palm was on the screen before the pen.
            this.cancel();
        }
        if (this.active) {
            return;
        }
        e.preventDefault();
        // The label before this one is finished. Not every browser tells a field that is taken away that it lost the focus.
        this.closeText?.();
        const pt = this.point(e);
        const touch = e.pointerType === 'touch';
        switch (this.tool) {
            case 'text':
            case 'stamps':
            case 'pin':
                // Set when the finger is lifted: it may be the first one of two that zoom.
                this.active = {tool: this.tool, touch, id: e.pointerId, at: pt};
                return;
            case 'object_eraser':
                this.active = {tool: 'object_eraser', touch, id: e.pointerId, removed: new Set(), before: this.items};
                this.svg.setPointerCapture(e.pointerId);
                this.eraseAt(e);
                return;
        }
        this.svg.setPointerCapture(e.pointerId);
        this.active = {tool: this.tool, touch, id: e.pointerId, points: [pt], start: this.snapped(pt), end: this.snapped(pt)};
        if (this.tool === 'rubber_eraser') {
            // Show the cut live: render once with the new eraser, then only update its mask path.
            this.active.item = {id: newId(), k: 'erase', d: linePath([pt]), sw: this.width * 6, t: Date.now()};
            this.renderWithActiveEraser();
        } else {
            this.active.preview = svgEl('path', {'class': 'qtype-sketch-preview', fill: 'none', stroke: this.colour,
                'stroke-width': this.tool === 'highlighter' ? this.width * 4 : this.width, 'stroke-linecap': 'round',
                'stroke-linejoin': 'round', 'stroke-opacity': this.tool === 'highlighter' ? 0.35 : 1});
            this.layer.append(this.active.preview);
        }
    }

    /**
     * Adds points and schedules a redraw.
     *
     * @param {PointerEvent} e
     */
    pointerMove(e) {
        if (!this.active || this.active.at || e.pointerId !== this.active.id) {
            return;
        }
        if (this.active.tool === 'object_eraser') {
            this.eraseAt(e);
            return;
        }
        const events = typeof e.getCoalescedEvents === 'function' ? e.getCoalescedEvents() : [];
        (events.length ? events : [e]).forEach((ev) => this.active.points.push(this.point(ev)));
        this.active.end = this.snapped(this.point(e));
        if (!this.frame) {
            this.frame = window.requestAnimationFrame(() => {
                this.frame = null;
                this.drawPreview();
            });
        }
    }

    /**
     * Finishes the stroke or shape.
     *
     * @param {PointerEvent} e
     */
    pointerUp(e) {
        if (!this.active || e.pointerId !== this.active.id) {
            return;
        }
        if (this.active.at && e.type === 'pointercancel') {
            this.cancel();
        } else {
            this.finish();
        }
    }

    /**
     * Drops the stroke in progress, for example when a second finger turns the touch into a pan.
     */
    cancel() {
        const a = this.active;
        if (!a) {
            return;
        }
        this.active = null;
        if (this.frame) {
            window.cancelAnimationFrame(this.frame);
            this.frame = null;
        }
        a.preview?.remove();
        try {
            this.svg.releasePointerCapture(a.id);
        } catch {
            // Already released.
        }
        if (a.tool === 'object_eraser' && a.removed.size) {
            this.items = a.before;
        }
        this.render();
    }

    /**
     * Redraws the live preview.
     */
    drawPreview() {
        const a = this.active;
        if (!a) {
            return;
        }
        if (a.tool === 'rubber_eraser') {
            a.item.d = linePath(a.points);
            const path = this.layer.querySelector(`mask [data-id="${a.item.id}"]`);
            if (path) {
                path.setAttribute('d', a.item.d);
            }
            return;
        }
        a.preview.setAttribute('d', this.shapePreview(a));
    }

    /**
     * Preview path data of the current tool.
     *
     * @param {Object} a Active stroke.
     * @returns {string}
     */
    shapePreview(a) {
        const {start: s, end: t} = a;
        switch (a.tool) {
            case 'line':
            case 'arrow':
                return `M${s.x} ${s.y}L${t.x} ${t.y}`;
            case 'rect':
                return `M${s.x} ${s.y}L${t.x} ${s.y}L${t.x} ${t.y}L${s.x} ${t.y}Z`;
            case 'ellipse': {
                const rx = Math.abs(t.x - s.x) / 2;
                const ry = Math.abs(t.y - s.y) / 2;
                const cx = Math.min(s.x, t.x) + rx;
                const cy = Math.min(s.y, t.y) + ry;
                return `M${cx - rx} ${cy}A${rx} ${ry} 0 1 0 ${cx + rx} ${cy}A${rx} ${ry} 0 1 0 ${cx - rx} ${cy}`;
            }
            default:
                return linePath(a.points);
        }
    }

    /**
     * Turns the active stroke into an item.
     */
    finish() {
        const a = this.active;
        if (!a) {
            return;
        }
        this.active = null;
        if (a.at) {
            this.place(a);
            return;
        }
        if (this.frame) {
            window.cancelAnimationFrame(this.frame);
            this.frame = null;
        }
        a.preview?.remove();
        try {
            this.svg.releasePointerCapture(a.id);
        } catch {
            // The pointer may already be gone (pointercancel).
        }
        if (a.tool === 'object_eraser') {
            if (a.removed.size) {
                this.undoStack.push(a.before);
                this.redoStack = [];
                this.onChange(this.items);
            }
            return;
        }
        const item = this.buildItem(a);
        if (item) {
            this.commit([...this.items, item]);
        } else {
            this.render();
        }
    }

    /**
     * Sets a symbol or a pin, or opens the field for a label.
     *
     * @param {Object} a Tool and place.
     */
    place(a) {
        if (a.tool === 'text') {
            this.openText(a.at);
        } else if (a.tool === 'pin') {
            this.commit([...this.items, {id: newId(), k: 'pin', x: Math.round(a.at.x), y: Math.round(a.at.y),
                n: this.items.filter((i) => i.k === 'pin').reduce((max, i) => Math.max(max, i.n), 0) + 1, t: Date.now()}]);
        } else if (this.stamp) {
            this.commit([...this.items, {id: newId(), k: 'stamp', ...this.round(this.snapped(a.at), ['x', 'y']),
                s: this.stamp, fs: FONT_SIZES[this.width] * 1.3, c: this.colour, t: Date.now()}]);
        }
    }

    /**
     * Item for a finished stroke or shape.
     *
     * @param {Object} a
     * @returns {Object|null}
     */
    buildItem(a) {
        const base = {id: a.item?.id ?? newId(), t: Date.now()};
        const sw = this.width;
        const {start: s, end: t} = a;
        if (['line', 'arrow', 'rect', 'ellipse'].includes(a.tool) && Math.hypot(t.x - s.x, t.y - s.y) < 2) {
            return null;
        }
        switch (a.tool) {
            case 'rubber_eraser':
                return {...base, k: 'erase', d: linePath(simplify(a.points, 0.8)), sw: sw * 6};
            case 'highlighter':
                return {...base, k: 'hl', d: linePath(simplify(a.points, 0.8)), c: this.colour, sw: sw * 4};
            case 'line':
            case 'arrow':
                return {...base, k: a.tool, ...this.round({x1: s.x, y1: s.y, x2: t.x, y2: t.y}), c: this.colour, sw};
            case 'rect':
                return {...base, k: 'rect', ...this.round({x: Math.min(s.x, t.x), y: Math.min(s.y, t.y),
                    w: Math.abs(t.x - s.x), h: Math.abs(t.y - s.y)}), c: this.colour, sw};
            case 'ellipse':
                return {...base, k: 'ellipse', ...this.round({cx: (s.x + t.x) / 2, cy: (s.y + t.y) / 2,
                    rx: Math.abs(t.x - s.x) / 2, ry: Math.abs(t.y - s.y) / 2}), c: this.colour, sw};
            case 'pen': {
                if (this.beautify) {
                    const shape = recognise(a.points);
                    if (shape) {
                        const snapped = this.snapToGrid ? this.snapShape(shape) : shape;
                        return {...base, ...this.round(snapped), k: shape.k, c: this.colour, sw};
                    }
                }
                return {...base, k: 'ink', d: outline(simplify(a.points, 0.6), sw), c: this.colour};
            }
        }
        return null;
    }

    /**
     * Snaps the coordinates of a recognised shape.
     *
     * @param {Object} shape
     * @returns {Object}
     */
    snapShape(shape) {
        const g = this.grid;
        const out = {...shape};
        ['x1', 'y1', 'x2', 'y2', 'x', 'y', 'w', 'h', 'cx', 'cy', 'rx', 'ry'].forEach((key) => {
            if (key in out) {
                out[key] = snap(out[key], ['rx', 'ry'].includes(key) ? g / 2 : g);
            }
        });
        return out;
    }

    /**
     * Rounds numeric fields to 0.1 px.
     *
     * @param {Object} obj
     * @param {string[]} [keys] Defaults to every number.
     * @returns {Object}
     */
    round(obj, keys) {
        const out = {};
        Object.entries(obj).forEach(([key, value]) => {
            out[key] = typeof value === 'number' && (!keys || keys.includes(key)) ? Math.round(value * 10) / 10 : value;
        });
        if (keys) {
            return Object.fromEntries(keys.map((k) => [k, out[k]]));
        }
        return out;
    }

    /**
     * Renders the items plus the eraser being drawn.
     */
    renderWithActiveEraser() {
        this.render([...this.items, this.active.item]);
    }

    /**
     * Removes the shape under the pointer (object eraser).
     *
     * @param {PointerEvent} e
     */
    eraseAt(e) {
        const hits = document.elementsFromPoint(e.clientX, e.clientY);
        const hit = hits.find((el) => this.layer.contains(el) && el.closest('[data-id]') && !el.closest('mask'));
        if (!hit) {
            return;
        }
        const id = hit.closest('[data-id]').dataset.id;
        const index = this.items.findIndex((i) => i.id === id && i.k !== 'erase');
        if (index === -1) {
            return;
        }
        this.active.removed.add(id);
        this.items = this.items.filter((_, i) => i !== index);
        this.render();
    }

    /**
     * Shows a text field at a point; Enter or leaving the field adds the label.
     *
     * @param {Object} pt Drawing coordinates.
     */
    openText(pt) {
        this.closeText?.();
        const input = document.createElement('input');
        input.type = 'text';
        input.maxLength = 300;
        input.className = 'form-control form-control-sm qtype-sketch-textinput';
        input.setAttribute('aria-label', this.textLabel || 'Text');
        const screen = new window.DOMPoint(pt.x, pt.y).matrixTransform(this.svg.getScreenCTM());
        const box = this.viewport.getBoundingClientRect();
        input.style.left = `${screen.x - box.left + this.viewport.scrollLeft}px`;
        input.style.top = `${screen.y - box.top + this.viewport.scrollTop - 16}px`;
        input.style.color = this.colour;
        let done = false;
        const commit = (keep) => {
            if (done) {
                return;
            }
            done = true;
            this.closeText = null;
            // Half of an emoji, cut off by the length limit, would make the whole drawing unreadable.
            const text = input.value.replace(/\p{Surrogate}/gu, '').trim();
            input.remove();
            this.viewport.focus({preventScroll: true});
            if (keep && text) {
                const fs = FONT_SIZES[this.width] || 24;
                const at = this.snapped(pt);
                this.commit([...this.items, {id: newId(), k: 'text', x: Math.round(at.x), y: Math.round(at.y + fs * 0.35), s: text,
                    fs, c: this.colour, t: Date.now()}]);
            }
        };
        input.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter') {
                ev.preventDefault();
                commit(true);
            } else if (ev.key === 'Escape') {
                commit(false);
            }
        });
        input.addEventListener('blur', () => commit(true));
        this.closeText = () => commit(true);
        this.viewport.append(input);
        input.focus();
    }

    /**
     * Keyboard alternative for text: a label at the centre of the visible area.
     */
    openTextAtCentre() {
        const box = this.viewport.getBoundingClientRect();
        const centre = new window.DOMPoint(box.left + box.width / 2, box.top + box.height / 2)
            .matrixTransform(this.svg.getScreenCTM().inverse());
        this.openText({x: centre.x, y: centre.y, p: 0.5});
    }

    /**
     * An element for one item, for callers that draw outside the layer.
     *
     * @param {Object} item
     * @returns {SVGElement|null}
     */
    static element(item) {
        return itemElement(item);
    }
}
