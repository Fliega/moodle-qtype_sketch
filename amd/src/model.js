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
 * Vector model rendering, the browser twin of classes/local/svg_renderer.php.
 *
 * Drawings are lists of shapes in drawing order. Rubber strokes become luminance masks around everything drawn
 * before them, so they cut through earlier ink but never through later strokes.
 *
 * @module     qtype_sketch/model
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const NS = 'http://www.w3.org/2000/svg';

/** @type {number} Model format version. */
export const VERSION = 1;

/**
 * Creates an SVG element with attributes.
 *
 * @param {string} name
 * @param {Object} attrs
 * @returns {SVGElement}
 */
export const svgEl = (name, attrs = {}) => {
    const el = document.createElementNS(NS, name);
    Object.entries(attrs).forEach(([key, value]) => {
        if (value !== undefined && value !== null) {
            el.setAttribute(key, String(value));
        }
    });
    return el;
};

/**
 * Number with at most one decimal, as the server writes it.
 *
 * @param {number} value
 * @returns {string}
 */
export const n = (value) => {
    const text = (Math.round(value * 10) / 10).toFixed(1);
    return text.endsWith('.0') ? text.slice(0, -2) : text;
};

/**
 * Parses stored JSON into a list of items; anything unexpected gives an empty drawing.
 *
 * @param {string} json
 * @returns {Array}
 */
export const parse = (json) => {
    try {
        const data = JSON.parse(json || '');
        return data && data.v === VERSION && Array.isArray(data.items) ? data.items : [];
    } catch {
        return [];
    }
};

/**
 * Serialises items.
 *
 * @param {Array} items
 * @returns {string}
 */
export const serialise = (items) => JSON.stringify({v: VERSION, items});

let counter = 0;

/**
 * A new short item id, unique within a drawing.
 *
 * @returns {string}
 */
export const newId = () => (Date.now().toString(36) + (counter++).toString(36)).slice(-12);

/**
 * Arrowhead path at the end of a line.
 *
 * @param {Object} item
 * @returns {string}
 */
export const arrowhead = (item) => {
    const angle = Math.atan2(item.y2 - item.y1, item.x2 - item.x1);
    const size = Math.max(10, item.sw * 4);
    const spread = Math.PI / 7;
    const p1 = [item.x2 - size * Math.cos(angle - spread), item.y2 - size * Math.sin(angle - spread)];
    const p2 = [item.x2 - size * Math.cos(angle + spread), item.y2 - size * Math.sin(angle + spread)];
    return `M${n(item.x2)} ${n(item.y2)}L${n(p1[0])} ${n(p1[1])}L${n(p2[0])} ${n(p2[1])}Z`;
};

/**
 * One shape as an SVG element.
 *
 * @param {Object} item
 * @param {string} [passColour] Colour of pins.
 * @returns {SVGElement|null}
 */
export const itemElement = (item, passColour) => {
    const stroke = {fill: 'none', stroke: item.c, 'stroke-width': n(item.sw || 1), 'stroke-linecap': 'round',
        'stroke-linejoin': 'round'};
    let el = null;
    switch (item.k) {
        case 'ink':
            el = svgEl('path', {d: item.d, fill: item.c});
            break;
        case 'hl':
            el = svgEl('path', {d: item.d, ...stroke, 'stroke-opacity': '0.35'});
            break;
        case 'line':
            el = svgEl('line', {x1: n(item.x1), y1: n(item.y1), x2: n(item.x2), y2: n(item.y2), ...stroke});
            break;
        case 'arrow':
            el = svgEl('g');
            el.append(svgEl('line', {x1: n(item.x1), y1: n(item.y1), x2: n(item.x2), y2: n(item.y2), ...stroke}),
                svgEl('path', {d: arrowhead(item), fill: item.c}));
            break;
        case 'rect':
            el = svgEl('rect', {x: n(item.x), y: n(item.y), width: n(item.w), height: n(item.h), ...stroke});
            break;
        case 'ellipse':
            el = svgEl('ellipse', {cx: n(item.cx), cy: n(item.cy), rx: n(item.rx), ry: n(item.ry), ...stroke});
            break;
        case 'text':
        case 'stamp':
            el = svgEl('text', {x: n(item.x), y: n(item.y), 'font-size': n(item.fs), fill: item.c,
                'class': 'qtype-sketch-label'});
            el.textContent = item.s;
            break;
        case 'pin': {
            el = svgEl('g', {'class': 'qtype-sketch-pin', transform: `translate(${n(item.x)} ${n(item.y)})`});
            const label = svgEl('text', {'text-anchor': 'middle', dy: 5, 'font-size': 13, 'font-weight': 700, fill: '#ffffff'});
            label.textContent = `#${item.n}`;
            el.append(svgEl('circle', {r: 14, fill: passColour || '#d93025'}), label);
            break;
        }
    }
    if (el) {
        el.dataset.id = item.id;
    }
    return el;
};

/**
 * Renders items into a group, replacing its content.
 *
 * @param {SVGGElement} group
 * @param {Array} items
 * @param {Object} opts width, height, prefix (unique id prefix), passColour
 */
export const renderInto = (group, items, opts) => {
    let content = document.createDocumentFragment();
    let erasers = [];
    let masks = 0;
    const flush = () => {
        if (!erasers.length) {
            return;
        }
        const id = `${opts.prefix}-m${++masks}`;
        const mask = svgEl('mask', {id, maskUnits: 'userSpaceOnUse', x: 0, y: 0, width: opts.width, height: opts.height});
        mask.append(svgEl('rect', {x: 0, y: 0, width: opts.width, height: opts.height, fill: '#ffffff'}));
        erasers.forEach((erase) => {
            const path = svgEl('path', {d: erase.d, fill: 'none', stroke: '#000000', 'stroke-width': n(erase.sw),
                'stroke-linecap': 'round', 'stroke-linejoin': 'round'});
            path.dataset.id = erase.id;
            mask.append(path);
        });
        const masked = svgEl('g', {mask: `url(#${id})`});
        masked.append(content);
        content = document.createDocumentFragment();
        content.append(mask, masked);
        erasers = [];
    };
    items.forEach((item) => {
        if (item.k === 'erase') {
            erasers.push(item);
            return;
        }
        flush();
        const el = itemElement(item, opts.passColour);
        if (el) {
            content.append(el);
        }
    });
    flush();
    group.replaceChildren(content);
};
