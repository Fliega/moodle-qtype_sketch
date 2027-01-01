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
 * A page with a drawing, for the tests. One pixel of the page is one pixel of the drawing.
 *
 * @module     qtype_sketch/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {page, send, settle, stub, template, texts} from './kit/moodle.mjs';

const NS = 'http://www.w3.org/2000/svg';

/** What the page needs to find a place in the drawing. */
class Point {
    constructor(x, y) {
        Object.assign(this, {x, y});
    }
    matrixTransform() {
        return this;
    }
}

/** Storage whose entries are its own keys, as in a browser. */
const storage = () => Object.create({
    getItem(name) {
        return this[name] ?? null;
    },
    setItem(name, value) {
        this[name] = String(value);
    },
    removeItem(name) {
        delete this[name];
    },
});

export const TOOLS = ['pen', 'highlighter', 'rubber_eraser', 'object_eraser', 'line', 'arrow', 'rect', 'ellipse', 'text', 'stamps', 'pin'];

/** A line, as it is stored. */
export const line = (id, x = 10) => ({id, k: 'line', t: 1, x1: x, y1: 10, x2: x + 50, y2: 60, c: '#1d4ed8', sw: 4});

/** A drawing, as it is stored. */
export const stored = (...items) => JSON.stringify({v: 1, items});

/**
 * Prints the widget like the server.
 *
 * @param {Object} context Values of the template.
 * @param {Object} config Values for the script.
 * @returns {Object}
 */
export const paper = (context, config = {}) => {
    const layers = (context.passes ?? []).map((pass) => `<g class="qtype-sketch-annotation" data-annotation-id="${pass.id}"></g>`);
    page(`<form id="responseform">${template('editor', {
        uniqid: 'sketch', width: 900, height: 600, inputname: 'q1:1_answer', answer: stored(),
        svg: `<svg xmlns="${NS}"><g class="qtype-sketch-student"></g>${layers.join('')}</svg>`,
        config: JSON.stringify({maxbytes: 524288, maxitems: 5000, draftinterval: 2, draftkey: 'qtype_sketch:3:7:1', now: 0,
            answertime: 0, grid: 25, qaid: 12, userid: 3, ...config}),
        ...context,
    })}</form>`);
    const proto = window.Element.prototype;
    proto.getScreenCTM = () => ({inverse: () => null});
    window.DOMPoint = Point;
    window.TextEncoder = TextEncoder;
    window.localStorage = storage();
    window.sessionStorage = storage();
    window.performance = {now: () => performance.now(), timeOrigin: performance.timeOrigin, getEntriesByType: () => []};
    window.matchMedia = () => ({matches: false, addEventListener: () => undefined});
    // Texts with a place for a number are filled in by the module itself.
    const own = (key) => (key in texts ? texts[key] : key);
    stub('core/str', {getString: async(key) => own(key), getStrings: async(list) => list.map(({key}) => own(key))});
    const root = document.querySelector('.qtype-sketch');
    root.id = 'sketch';
    const svg = root.querySelector('[data-region="viewport"] svg');
    const pointer = (type, x, y, options) => send(svg, type, {clientX: x, clientY: y, ...options});
    return {
        root, svg, pointer,
        viewport: root.querySelector('[data-region="viewport"]'),
        answer: () => JSON.parse(root.querySelector('[data-region="answer"]').value).items,
        status: () => root.querySelector('[data-region="status"]').textContent,
        tool: (name) => root.querySelector(`[data-tool="${name}"]`).click(),
        press: async(name) => {
            root.querySelector(`[data-action="${name}"]`).click();
            await settle();
        },
        click: (x, y, options) => {
            pointer('pointerdown', x, y, options);
            pointer('pointerup', x, y, options);
        },
        stroke: (x, y, options) => {
            pointer('pointerdown', x, y, options);
            pointer('pointermove', x + 40, y + 30, options);
            pointer('pointerup', x + 40, y + 30, options);
        },
    };
};
