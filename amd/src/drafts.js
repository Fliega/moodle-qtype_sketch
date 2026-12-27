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
 * Copies of unsent drawings in the browser.
 *
 * Each copy is written twice. The web storage is written at once, also while the page is being left, but Moodle 5.3 empties
 * it when somebody logs in again. That is the moment the copy is needed after a session has ended, so a second one is kept
 * in a small database of the browser. No function throws: without storage the question works as before, only without copies.
 *
 * @module     qtype_sketch/drafts
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-bitwise */

const NAME = 'qtype_sketch';

const TABLE = 'drafts';

/** Longest wait for the database, in milliseconds. */
const WAIT = 2000;

/** A copy is of use for one day at most. */
const LIFETIME = 86400000;

/** @type {Promise<IDBDatabase>|null} */
let database = null;

/**
 * Opens the database once.
 *
 * @returns {Promise<IDBDatabase>}
 */
const open = () => {
    database = database ?? new Promise((resolve, reject) => {
        const request = window.indexedDB.open(NAME, 1);
        request.onupgradeneeded = () => request.result.createObjectStore(TABLE);
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
        window.setTimeout(() => reject(new Error('timeout')), WAIT);
    });
    return database;
};

/**
 * Runs something on the table.
 *
 * @param {function(IDBObjectStore): IDBRequest} run
 * @returns {Promise<*>} The result, or null.
 */
const table = async(run) => {
    try {
        const db = await open();
        return await new Promise((resolve, reject) => {
            const request = run(db.transaction(TABLE, 'readwrite').objectStore(TABLE));
            request.onsuccess = () => resolve(request.result ?? null);
            request.onerror = () => reject(request.error);
            window.setTimeout(() => reject(new Error('timeout')), WAIT);
        });
    } catch {
        return null;
    }
};

/**
 * Deletes what is too old and what belongs to somebody else: the next student may use the same computer.
 *
 * @param {string} key Key of a drawing of this student, "qtype_sketch:user:attempt:question".
 * @returns {Promise}
 */
const tidy = async(key) => {
    const own = key.split(':', 2).join(':') + ':';
    const useless = (name, draft) => !name.startsWith(own) || !(draft?.time > Date.now() - LIFETIME);
    try {
        [window.localStorage, window.sessionStorage].forEach((storage) => {
            Object.keys(storage).filter((name) => name.startsWith(`${NAME}:`) && useless(name, JSON.parse(storage.getItem(name))))
                .forEach((name) => storage.removeItem(name));
        });
    } catch {
        // Nothing to do.
    }
    const names = await table((drafts) => drafts.getAllKeys()) ?? [];
    await Promise.all(names.map(async(name) => {
        if (useless(name, await table((drafts) => drafts.get(name)))) {
            await table((drafts) => drafts.delete(name));
        }
    }));
};

/**
 * Reads the latest copy.
 *
 * @param {string} key
 * @returns {Promise<Object|null>}
 */
export const read = async(key) => {
    await tidy(key);
    const found = [await table((drafts) => drafts.get(key))];
    try {
        found.push(...[window.localStorage, window.sessionStorage].map((storage) => JSON.parse(storage.getItem(key))));
    } catch {
        // The copy in the database is enough.
    }
    return found.filter((draft) => draft).sort((a, b) => b.time - a.time)[0] ?? null;
};

/**
 * Deletes the copies.
 *
 * @param {string} key
 */
export const remove = (key) => {
    try {
        window.localStorage.removeItem(key);
        window.sessionStorage.removeItem(key);
    } catch {
        // Nothing to do.
    }
    table((drafts) => drafts.delete(key));
};

/**
 * Short hash of a string, the same as in the class browser_copies.
 *
 * @param {string} text
 * @returns {string}
 */
export const hash = (text) => {
    let h = 0x811c9dc5;
    for (let i = 0; i < text.length; i++) {
        h ^= text.charCodeAt(i);
        h = Math.imul(h, 0x01000193);
    }
    return (h >>> 0).toString(36);
};

/**
 * Deletes the copies of drawings that have arrived at the server. A copy with later strokes stays.
 *
 * @param {Array} arrived Objects with "key" and "hash" of the stored answer.
 * @returns {Promise}
 */
export const clean = (arrived) => Promise.all(arrived.map(async(drawing) => {
    const draft = await read(drawing.key);
    if (draft && hash(draft.json) === drawing.hash) {
        remove(drawing.key);
    }
}));

/**
 * Writes the copies.
 *
 * While the student draws, the first one is in the local storage and outlives a closed browser. From the moment the page
 * is sent, it stays in the session storage: there if sending fails, but gone with the tab.
 *
 * @param {string} key
 * @param {Object} draft With "time".
 * @param {boolean} sent
 * @returns {boolean} Whether the first copy was written.
 */
export const write = (key, draft, sent) => {
    table((drafts) => drafts.put(draft, key));
    try {
        window.localStorage.removeItem(key);
        (sent ? window.sessionStorage : window.localStorage).setItem(key, JSON.stringify(draft));
        return true;
    } catch {
        return false;
    }
};
