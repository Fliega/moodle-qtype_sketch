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
 * The drawing of a student: tools, fingers, keys, limits, and the copy in the browser.
 *
 * @module     qtype_sketch/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {key, load, send, settle, texts} from './kit/moodle.mjs';
import {line, paper, stored, TOOLS} from './paper.mjs';

const KEY = 'qtype_sketch:3:7:1';
const FINGER = {pointerType: 'touch', pointerId: 11, isPrimary: true};
const SECOND = {pointerType: 'touch', pointerId: 12, isPrimary: false};

/** Starts an attempt. */
const draw = async({answer = stored(), config = {}, before = () => undefined} = {}) => {
    const sheet = paper({
        mode: 'attempt', editable: true, hastools: true, answer, hasstamps: true, stamps: [{symbol: 'Ω'}, {symbol: '→'}],
        tools: TOOLS.slice(0, 10).map((name) => ({name, label: name})),
        toggles: ['autobeautify', 'grid_snap'].map((name) => ({name, label: name})),
    }, config);
    before(sheet);
    await (await load('editor')).init('#sketch');
    await settle();
    return sheet;
};

const label = () => document.querySelector('.qtype-sketch-textinput');

test('Each tool leaves its shape in the answer, and undo and redo go through them', async() => {
    const sheet = await draw();
    for (const name of ['pen', 'highlighter', 'line', 'arrow', 'rect', 'ellipse', 'rubber_eraser']) {
        sheet.tool(name);
        sheet.stroke(100, 100);
    }
    const all = ['ink', 'hl', 'line', 'arrow', 'rect', 'ellipse', 'erase'];
    assert.deepEqual(sheet.answer().map((item) => item.k), all);
    await sheet.press('undo');
    await sheet.press('undo');
    assert.deepEqual(sheet.answer().map((item) => item.k), all.slice(0, 5));
    await sheet.press('redo');
    assert.deepEqual(sheet.answer().map((item) => item.k), all.slice(0, 6));
    assert.equal(sheet.root.querySelector('[data-action="redo"]').disabled, false);
    sheet.viewport.focus();
    key(sheet.viewport, 'z', {ctrlKey: true});
    key(sheet.viewport, 'z', {ctrlKey: true, shiftKey: true});
    key(sheet.viewport, 'y', {ctrlKey: true});
    assert.deepEqual(sheet.answer().map((item) => item.k), all);
});

test('A label keeps its signs, and pressing somewhere else starts the next one without losing it', async() => {
    const sheet = await draw();
    sheet.tool('text');
    sheet.click(100, 100);
    label().value = ' R1 <b>& p<0.05 ';
    // Firefox does not tell a field that is taken off the page that it lost the focus.
    sheet.click(300, 200);
    assert.deepEqual(sheet.answer().map((item) => item.s), ['R1 <b>& p<0.05']);
    assert.equal(document.querySelectorAll('.qtype-sketch-textinput').length, 1);
    label().value = 'second';
    key(label(), 'Enter');
    assert.deepEqual(sheet.answer().map((item) => [item.s, item.x]), [['R1 <b>& p<0.05', 100], ['second', 300]]);
    assert.equal(sheet.svg.querySelectorAll('.qtype-sketch-student text')[0].textContent, 'R1 <b>& p<0.05');
    sheet.click(10, 10);
    label().value = 'no';
    key(label(), 'Escape');
    assert.equal(sheet.answer().length, 2);
});

test('The keyboard alone can write a label', async() => {
    const sheet = await draw();
    sheet.tool('text');
    sheet.viewport.focus();
    key(sheet.viewport, 'Enter');
    label().value = 'U = 12 V';
    key(label(), 'Enter');
    assert.equal(sheet.answer()[0].s, 'U = 12 V');
    assert.ok(document.activeElement === sheet.viewport);
});

for (const [name, found] of [['stamps', (sheet) => sheet.answer().length], ['text', () => (label() ? 1 : 0)]]) {
    test(`Two fingers that zoom leave nothing behind (${name})`, async() => {
        const sheet = await draw();
        sheet.tool(name);
        sheet.root.querySelector('[data-stamp]').click();
        sheet.pointer('pointerdown', 100, 100, FINGER);
        sheet.pointer('pointerdown', 200, 100, SECOND);
        sheet.pointer('pointermove', 300, 100, SECOND);
        sheet.pointer('pointerup', 300, 100, SECOND);
        sheet.pointer('pointerup', 100, 100, FINGER);
        assert.equal(found(sheet), 0);
        assert.notEqual(sheet.root.querySelector('[data-region="zoomvalue"]').textContent, '100%');
        // One finger alone still works.
        sheet.click(100, 100, FINGER);
        assert.equal(found(sheet), 1);
    });
}

test('A touch that the system takes away sets no symbol', async() => {
    const sheet = await draw();
    sheet.tool('stamps');
    sheet.root.querySelector('[data-stamp]').click();
    sheet.pointer('pointerdown', 100, 100, FINGER);
    sheet.pointer('pointercancel', 100, 100, FINGER);
    assert.equal(sheet.answer().length, 0);
});

test('A finger that was lifted outside does not turn the next one into a zoom', async() => {
    const sheet = await draw();
    sheet.pointer('pointerdown', 100, 100, FINGER);
    send(document.body, 'pointerup', FINGER);
    sheet.pointer('pointerdown', 200, 200, {...FINGER, pointerId: 13});
    sheet.pointer('pointermove', 260, 200, {...FINGER, pointerId: 13});
    assert.equal(sheet.root.querySelector('[data-region="zoomvalue"]').textContent, '100%');
});

test('A resting palm draws nothing once a pen was used', async() => {
    const sheet = await draw();
    sheet.pointer('pointerdown', 400, 500, FINGER);
    sheet.stroke(100, 100, {pointerType: 'pen', pointerId: 21, pressure: 0.7});
    sheet.stroke(400, 500, FINGER);
    assert.equal(sheet.answer().length, 1);
});

test('The space bar moves the view, does not scroll the page while it is held, and is let go with the window', async() => {
    const sheet = await draw();
    const hold = (repeat) => send(sheet.viewport, 'keydown', {key: ' ', code: 'Space', repeat});
    assert.equal(hold(false), false);
    assert.equal(hold(true), false);
    sheet.stroke(100, 100);
    assert.equal(sheet.answer().length, 0);
    // Another window comes to the front, and the key is lifted there.
    window.dispatchEvent(new window.Event('blur'));
    sheet.stroke(100, 100);
    assert.equal(sheet.answer().length, 1);
});

test('A drawing over the limit is refused with a message, and the one before stays', async() => {
    const sheet = await draw({config: {maxbytes: 400}});
    sheet.tool('line');
    for (let i = 0; i < 9; i++) {
        sheet.stroke(20 * i, 100);
    }
    assert.ok(JSON.stringify({v: 1, items: sheet.answer()}).length <= 400);
    assert.ok(sheet.answer().length > 1);
    assert.equal(sheet.status(), texts.toolarge);
});

test('A drawing from before the limit was lowered can be made smaller', async() => {
    const items = ['a', 'b', 'c', 'd', 'e', 'f'].map((id) => line(id));
    const sheet = await draw({answer: stored(...items), config: {maxbytes: 300}});
    document.elementsFromPoint = () => [sheet.svg.querySelector('[data-id="b"]')];
    sheet.tool('object_eraser');
    sheet.click(20, 20);
    assert.deepEqual(sheet.answer().map((item) => item.id), ['a', 'c', 'd', 'e', 'f']);
    await sheet.press('undo');
    assert.equal(sheet.answer().length, 6);
    sheet.tool('line');
    sheet.stroke(100, 100);
    assert.equal(sheet.answer().length, 6);
    assert.equal(sheet.status(), texts.toolarge);
});

test('What was not sent comes back, but not for the next person at this computer', async() => {
    const sheet = await draw({answer: stored(line('a'))});
    sheet.tool('line');
    sheet.stroke(200, 200);
    window.dispatchEvent(new window.Event('pagehide'));
    const copy = window.localStorage.getItem(KEY);
    assert.equal(JSON.parse(JSON.parse(copy).json).items.length, 2);

    const back = {answer: stored(line('a')), before: () => window.localStorage.setItem(KEY, copy)};
    const again = await draw(back);
    assert.equal(again.answer().length, 2);
    assert.equal(again.status(), texts.draftrestored);

    const other = await draw({...back, config: {draftkey: 'qtype_sketch:4:8:1'}});
    assert.equal(other.answer().length, 1);
    assert.equal(window.localStorage.getItem(KEY), null);

    // The server has an answer this copy never went through.
    const elsewhere = await draw({...back, answer: stored(line('z'))});
    assert.deepEqual(elsewhere.answer().map((item) => item.id), ['z']);
});

test('A browser without storage draws all the same', async() => {
    const sheet = await draw({before: () => {
        Object.defineProperty(window, 'localStorage', {get: () => {
            throw new Error('SecurityError');
        }, configurable: true});
    }});
    sheet.stroke(100, 100);
    send(document.getElementById('responseform'), 'submit');
    assert.equal(sheet.answer().length, 1);
});
