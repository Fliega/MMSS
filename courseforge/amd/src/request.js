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
 * Requests to the server that leave the page as it is when they fail.
 *
 * core/ajax opens the sign-in page when the login has ended, and waits for ever for a server that does not answer. Both lose
 * what somebody has typed or block the page. Here every request ends, and the person reads what happened and what to do.
 *
 * @module     local_courseforge/request
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import Notification from 'core/notification';
import {getStrings} from 'core/str';

/** @var {Number} Milliseconds after which a request counts as lost. */
const LIMIT = 45000;

/** @var {String[]} Answers of Moodle to a request with an ended or replaced session. */
const SESSION = ['servicerequireslogin', 'invalidsesskey'];

const KEYS = ['error:connection', 'error:session', 'error:timeout'];

let texts = null;

/**
 * Load the messages. They have to be there before the connection is lost.
 *
 * @returns {Promise}
 */
export const prepare = async() => {
    const values = await getStrings([
        ...KEYS.map(key => ({key, component: 'local_courseforge'})),
        {key: 'error', component: 'core'},
    ]);
    texts = Object.fromEntries([...KEYS, 'title'].map((key, i) => [key, values[i]]));
};

/**
 * An error with a code that explain() knows.
 *
 * @param {String} code
 * @param {String} message
 * @returns {Error}
 */
const failure = (code, message = code) => Object.assign(new Error(message), {errorcode: code});

/**
 * Fetch an address, but not for ever.
 *
 * @param {String} url
 * @param {Object} options
 * @param {Number} limit Milliseconds.
 * @param {Function} read Reads the body. It counts towards the limit as well.
 * @returns {Promise}
 */
const load = async(url, options, limit, read) => {
    const control = new AbortController();
    let late = false;
    const timer = window.setTimeout(() => {
        late = true;
        control.abort();
    }, limit);
    try {
        return await read(await window.fetch(url, {credentials: 'same-origin', signal: control.signal, ...options}));
    } catch (e) {
        throw failure(late ? 'error:timeout' : 'error:connection', e.message);
    } finally {
        window.clearTimeout(timer);
    }
};

/**
 * Get the session key again after a new login in another tab.
 *
 * The key stands in every page. It is only taken over when the same person has logged in: at a shared computer, nothing may be
 * saved in the name of the next person.
 *
 * @param {String} used Key of the request that has failed.
 * @returns {Promise<Boolean>} Whether there is a new key.
 */
const renewKey = async(used) => {
    if (Config.sesskey !== used) {
        // Another request has failed at the same time and was quicker.
        return true;
    }
    try {
        const page = await load(window.location.href, {}, LIMIT, response => response.text());
        const key = page.match(/"sesskey":"(\w+)"/)?.[1];
        const user = page.match(/"userId":(\d+)/)?.[1];
        if (!key || key === used || Number(user) !== Number(Config.userId)) {
            return false;
        }
        Config.sesskey = key;
        return true;
    } catch (e) {
        return false;
    }
};

/**
 * Send one web service request.
 *
 * @param {String} methodname
 * @param {Object} args
 * @param {Number} limit Milliseconds.
 * @returns {Promise}
 */
const send = async(methodname, args, limit) => {
    const url = `${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`;
    const answer = await load(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify([{index: 0, methodname, args}]),
    }, limit, response => response.json());
    const result = Array.isArray(answer) ? answer[0] : answer;
    const problem = result?.exception ?? (result?.errorcode ? result : null);
    if (problem) {
        throw Object.assign(failure(problem.errorcode, problem.message ?? problem.error), problem);
    }
    if (!result || !('data' in result)) {
        throw failure('error:connection');
    }
    return result.data;
};

/**
 * Call a web service. An ended session rejects the promise instead of leaving the page.
 *
 * @param {String} methodname
 * @param {Object} args
 * @param {Number} limit Milliseconds after which the request counts as lost.
 * @returns {Promise}
 */
export const call = async(methodname, args, limit = LIMIT) => {
    const used = Config.sesskey;
    try {
        return await send(methodname, args, limit);
    } catch (e) {
        if (!SESSION.includes(e.errorcode)) {
            throw e;
        }
        if (!await renewKey(used)) {
            throw failure('error:session', e.message);
        }
        return send(methodname, args, limit);
    }
};

/**
 * Sentence for people about a failed request, as plain text.
 *
 * @param {Error} error
 * @returns {String}
 */
export const explain = (error) => texts?.[SESSION.includes(error.errorcode) ? 'error:session' : error.errorcode] ?? error.message;

/**
 * Show a failed request. What Moodle itself reports is shown the way Moodle does it.
 *
 * @param {Error} error
 */
export const report = (error) => {
    if (texts && (KEYS.includes(error.errorcode) || SESSION.includes(error.errorcode))) {
        Notification.alert(texts.title, explain(error));
    } else {
        Notification.exception(error);
    }
};
