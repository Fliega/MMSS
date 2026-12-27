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
 * Second copy of unsaved work. Moodle empties localStorage after a purge of the caches, and from 5.3 on after every login,
 * which is just when a draft is needed. The copy is in IndexedDB, which Moodle leaves alone, and belongs to one user.
 *
 * @module     local_gradeflow/drafts
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';

const STORE = 'drafts';

/** @var {Number} Copies older than this are deleted. */
const MAXAGE = 30 * 24 * 3600 * 1000;

let opened = null;

/**
 * Open the database.
 *
 * @returns {Promise<IDBDatabase>}
 */
const open = () => {
    if (!opened) {
        opened = new Promise((resolve, reject) => {
            const request = window.indexedDB.open('local_gradeflow', 1);
            request.onupgradeneeded = () => request.result.createObjectStore(STORE);
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
    }
    return opened;
};

/**
 * Run one operation. Drafts are a convenience, so a browser that refuses them is no error.
 *
 * @param {Function} operation Gets the object store.
 * @returns {Promise}
 */
const run = async(operation) => {
    try {
        const db = await open();
        await new Promise((resolve, reject) => {
            const transaction = db.transaction(STORE, 'readwrite');
            transaction.oncomplete = resolve;
            transaction.onerror = () => reject(transaction.error);
            transaction.onabort = () => reject(transaction.error);
            operation(transaction.objectStore(STORE));
        });
    } catch (e) {
        // Private windows refuse writes.
    }
};

/**
 * Key of a draft in localStorage. It names the grader, because some versions of Moodle keep the storage at a login, and the
 * next grader at the same computer must not get the draft.
 *
 * @param {Number} cmid
 * @param {Number} userid The learner.
 * @returns {String}
 */
export const draftKey = (cmid, userid) => `local_gradeflow_draft_${Config.userId}_${cmid}_${userid}`;

/**
 * Delete drafts of version 1.0.2 and earlier. Their keys do not say who wrote them, so nobody may see them.
 */
const forgetUnowned = () => {
    try {
        Object.keys(window.localStorage).filter(key => /^local_gradeflow_draft_\d+_\d+$/.test(key))
            .forEach(key => window.localStorage.removeItem(key));
    } catch (e) {
        // Private windows may refuse the storage.
    }
};

const owned = (key) => `${Config.userId}/${key}`;

/**
 * Keep a copy.
 *
 * @param {String} key Key in localStorage.
 * @param {String} value
 * @returns {Promise}
 */
export const keep = (key, value) => run(store => store.put({value, time: Date.now()}, owned(key)));

/**
 * Delete a copy.
 *
 * @param {String} key
 * @returns {Promise}
 */
export const forget = (key) => run(store => store.delete(owned(key)));

/**
 * Put the copies of this user back into localStorage where they are missing.
 *
 * @returns {Promise}
 */
export const recover = () => {
    forgetUnowned();
    return run(store => {
        store.openCursor().onsuccess = (e) => {
            const cursor = e.target.result;
            if (!cursor) {
                return;
            }
            if (Date.now() - cursor.value.time > MAXAGE) {
                cursor.delete();
            } else if (cursor.key.startsWith(owned(''))) {
                const key = cursor.key.slice(owned('').length);
                if (window.localStorage.getItem(key) === null) {
                    window.localStorage.setItem(key, cursor.value.value);
                }
            }
            cursor.continue();
        };
    });
};
