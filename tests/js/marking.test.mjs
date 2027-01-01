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
 * Notes on a drawing: what is saved, what happens when the server fails, and what deleting leaves behind.
 *
 * @module     qtype_sketch/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {mock, test} from 'node:test';
import {load, refusal, seen, server, settle, stub, texts, type} from './kit/moodle.mjs';
import {line, paper, stored} from './paper.mjs';

const SAVE = 'qtype_sketch_save_annotation';
const DELETE = 'qtype_sketch_delete_annotation';
const LIST = 'qtype_sketch_get_annotations';
const NASTY = '<img src=x onerror=alert(1)> & Co';

const pass = (id, more = {}) => ({id, userid: 3, fullname: 'Lena Weber', color: '#d93025', drawing: stored(), notes: '',
    timecreated: 1, timemodified: 100, timestr: '1 Jan', canedit: true, candelete: true, ...more});

/** Opens the marking page of one attempt. */
const mark = async({passes = [pass(1), pass(2, {fullname: NASTY, canedit: false, notes: NASTY})], before = () => undefined} = {}) => {
    const grader = {qaid: 12, tools: ['pen', 'line', 'pin'].map((name) => ({name, label: name}))};
    const sheet = paper({mode: 'grading', showpasses: true, grader, passes, haspasses: passes.length > 0,
        passesjson: JSON.stringify(passes), answer: stored(line('a'), line('b', 90))});
    let time = 100;
    server.answers({
        [SAVE]: (args) => pass(args.annotationid || 9, {timemodified: ++time, timestr: `saved ${time}`}),
        [DELETE]: {deleted: true},
        [LIST]: () => ({passes, finished: true}),
    });
    before();
    await (await load('annotations')).init('#sketch');
    await settle();
    const card = (id) => sheet.root.querySelector(`[data-pass-id="${id}"]`);
    return {
        ...sheet, card,
        on: async(id, name) => {
            card(id).querySelector(`[data-action="${name}"]`).click();
            await settle();
        },
        note: (id, text) => type(card(id).querySelector('textarea'), text),
        state: (id) => card(id).querySelector('[data-region="savestate"]').textContent,
        pressed: (id, name) => card(id).querySelector(`[data-action="${name}"]`).getAttribute('aria-pressed') === 'true',
        layer: (id) => sheet.svg.querySelector(`[data-annotation-id="${id}"]`),
    };
};

/** Lets time pass. */
const wait = async(ms) => {
    mock.timers.tick(ms);
    await settle();
};

test.beforeEach(() => mock.timers.enable({apis: ['setTimeout']}));
test.afterEach(() => mock.timers.reset());

test('A pass and a note are saved a moment later, each with the time of the last change', async() => {
    const sheet = await mark({passes: []});
    await sheet.press('newpass');
    sheet.tool('pin');
    sheet.click(50, 60);
    sheet.click(90, 60);
    await wait(1200);
    sheet.note(9, 'p<0.05 & <b>n</b>');
    await wait(1200);
    const [, drawn, noted] = server.named(SAVE).map((one) => one.args);
    assert.deepEqual(JSON.parse(drawn.drawing).items.map((item) => item.n), [1, 2]);
    assert.equal(noted.notes, 'p<0.05 & <b>n</b>');
    assert.ok(noted.expectedmodified > drawn.expectedmodified);
    assert.equal(sheet.state(9), texts.saved);
});

test('Names and notes of colleagues stay text, also after a refresh', async() => {
    const sheet = await mark();
    await sheet.press('refresh');
    assert.equal(sheet.card(2).querySelector('.qtype-sketch-pass-author').textContent, NASTY);
    assert.equal(sheet.card(2).querySelector('.qtype-sketch-pass-text').textContent, NASTY);
    assert.equal(sheet.root.querySelector('img'), null);
});

test('A hidden pass is still hidden after a refresh, and its button says so', async() => {
    const sheet = await mark();
    await sheet.on(2, 'togglepass');
    await sheet.press('refresh');
    assert.equal(sheet.layer(2).style.display, 'none');
    assert.equal(sheet.pressed(2, 'togglepass'), false);
    await sheet.on(2, 'togglepass');
    assert.equal(sheet.layer(2).style.display, '');
    // Opening a hidden pass for drawing shows it.
    await sheet.on(1, 'togglepass');
    await sheet.on(1, 'editpass');
    assert.equal(sheet.pressed(1, 'togglepass'), true);
});

test('Text typed while the list is drawn again is kept', async() => {
    let busy = null;
    const sheet = await mark({before: () => {
        const templates = globalThis.stubsOfMoodle('core/templates');
        const {renderForPromise: render} = templates;
        templates.renderForPromise = async(...args) => {
            busy?.();
            return render(...args);
        };
        server.answers({[LIST]: {passes: [pass(1, {notes: 'old'})], finished: true}});
    }});
    let typed = false;
    busy = () => {
        typed = true;
        sheet.note(1, 'just now');
    };
    await sheet.press('refresh');
    assert.ok(typed);
    assert.equal(sheet.card(1).querySelector('textarea').value, 'just now');
    await wait(1200);
    assert.equal(server.named(SAVE)[0].args.notes, 'just now');
});

for (const way of ['refused', 'down', 'garbage', 'hanging']) {
    test(`When the server fails (${way}), the note stays, one message appears, and it is sent again`, async() => {
        const sheet = await mark();
        assert.ok(seen.prefetched.includes('core/local/modal/alert'));
        server.state = way;
        sheet.note(1, 'kept');
        await wait(1200);
        await wait(30000);
        await wait(15000);
        await wait(30000);
        assert.deepEqual(seen.alerts, [{title: texts.notsaved, message: texts.errorserver}]);
        assert.deepEqual(seen.exceptions, []);
        assert.equal(sheet.state(1), texts.notsaved);
        assert.equal(sheet.card(1).querySelector('textarea').value, 'kept');
        server.state = 'ok';
        await wait(15000);
        assert.equal(sheet.state(1), texts.saved);
        assert.equal(server.named(SAVE).at(-1).args.notes, 'kept');
    });
}

test('After the login has ended, the page stays and says so', async() => {
    const sheet = await mark();
    server.state = 'loggedout';
    sheet.note(1, 'kept');
    await wait(1200);
    assert.deepEqual(seen.alerts, [{title: texts.notsaved, message: texts.errorsession}]);
    assert.deepEqual(seen.signin, []);
    assert.equal(sheet.card(1).querySelector('textarea').value, 'kept');
});

test('After the login has ended, a page in the background sends nothing until somebody looks at it', async() => {
    const sheet = await mark();
    const look = async(state) => {
        document.visibilityState = state;
        document.dispatchEvent(new window.Event('visibilitychange'));
        await settle();
    };
    // Without a connection it goes on trying, in the background too.
    server.state = 'down';
    sheet.note(1, 'one');
    await look('hidden');
    await wait(1200);
    await wait(15000);
    assert.equal(server.requests.length, 2);
    server.state = 'loggedout';
    await wait(15000);
    assert.equal(server.requests.length, 3);

    sheet.note(1, 'two');
    await wait(60000);
    await look('hidden');
    assert.equal(server.requests.length, 3);
    server.state = 'ok';
    await look('visible');
    assert.equal(server.named(SAVE).at(-1).args.notes, 'two');
    assert.equal(sheet.state(1), texts.saved);
    // The login works again, so the next change is saved in the background.
    await look('hidden');
    sheet.note(1, 'three');
    await wait(1200);
    assert.equal(server.named(SAVE).at(-1).args.notes, 'three');
});

test('A refusal is told in the words of the server, without program lines', async() => {
    const sheet = await mark({before: () => server.answers({[SAVE]: refusal('errornotowner', texts.errornotowner)})});
    sheet.note(1, 'x');
    await wait(1200);
    assert.deepEqual(seen.alerts, [{title: texts.notsaved, message: texts.errornotowner}]);
    assert.deepEqual(seen.exceptions, []);
});

test('Delete asks once, and a pass that is not deleted keeps the changes that were not saved', async() => {
    const sheet = await mark({before: () => {
        const ask = [];
        stub('core/notification', {
            alert: async(title, message) => seen.alerts.push({title, message}),
            // As in Moodle: the promise ends when the window is open, and closed with Escape it calls nobody.
            deleteCancel: async(title, question, label, yes) => {
                ask.push(yes);
                seen.questions.push(yes);
                await new Promise((resolve) => {
                    setImmediate(resolve);
                });
            },
        });
    }});
    sheet.card(1).querySelector('[data-action="deletepass"]').click();
    sheet.card(1).querySelector('[data-action="deletepass"]').click();
    await settle();
    assert.equal(seen.questions.length, 1);
    // Closed with Escape. The next click asks again.
    await sheet.on(1, 'deletepass');
    assert.equal(seen.questions.length, 2);

    sheet.note(1, 'not saved yet');
    server.state = 'refused';
    await seen.questions[1]();
    await settle();
    assert.equal(sheet.card(1).querySelector('textarea').value, 'not saved yet');
    assert.equal(server.named(SAVE).length, 0);
    server.state = 'ok';
    await wait(1200);
    assert.equal(server.named(SAVE)[0].args.notes, 'not saved yet');

    await seen.questions[1]();
    await settle();
    assert.equal(sheet.card(1), null);
    assert.equal(sheet.layer(1), null);
});

test('A pass can be deleted while its last change is on the way', async() => {
    const sheet = await mark();
    server.state = 'hanging';
    sheet.note(1, 'x');
    await wait(1200);
    server.state = 'ok';
    await sheet.on(1, 'deletepass');
    seen.questions[0].answer(true);
    await settle();
    // Only now the browser gives up on the change, and plans to send it again.
    await wait(30000);
    assert.equal(sheet.card(1), null);
    // Nothing is sent for a pass that is gone.
    const before = server.requests.length;
    await wait(60000);
    assert.equal(server.requests.length, before);
});

test('A pass somebody else has deleted can be taken off the page', async() => {
    const sheet = await mark({before: () => server.answers({[DELETE]: refusal('errornoannotation', texts.errornoannotation)})});
    await sheet.on(1, 'editpass');
    await sheet.on(1, 'deletepass');
    seen.questions[0].answer(true);
    await settle();
    assert.equal(sheet.card(1), null);
    assert.deepEqual(seen.alerts, []);
    assert.equal(sheet.root.querySelector('[data-tool="pen"]').disabled, true);
});

test('A change in two windows is told once, and a refresh loads the other text', async() => {
    const sheet = await mark({before: () => server.answers({[SAVE]: refusal('errorconflict', 'x')})});
    sheet.note(1, 'mine');
    await wait(1200);
    sheet.note(1, 'mine again');
    await wait(1200);
    assert.deepEqual(seen.alerts, [{title: texts.conflicttitle, message: texts.errorconflict}]);
    server.answers({[LIST]: {passes: [pass(1, {notes: 'theirs', timemodified: 200})], finished: true}});
    await sheet.press('refresh');
    assert.equal(sheet.card(1).querySelector('textarea').value, 'theirs');
    assert.equal(sheet.card(2), null);
});

test('Two clicks make one pass', async() => {
    const sheet = await mark({passes: []});
    sheet.root.querySelector('[data-action="newpass"]').click();
    sheet.root.querySelector('[data-action="newpass"]').click();
    await settle();
    assert.equal(server.named(SAVE).length, 1);
    assert.equal(sheet.root.querySelectorAll('[data-pass-id]').length, 1);
});
