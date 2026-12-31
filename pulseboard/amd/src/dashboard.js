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
 * Dashboard actions: weekly digest and nudges.
 *
 * @module     local_pulseboard/dashboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {call, prepare, report} from 'local_pulseboard/request';

/** @var {Number} Milliseconds for sending messages. The mail server is asked once per student. */
const SENDLIMIT = 180 * 1000;

/**
 * Change the digest frequency, or switch it off.
 *
 * @param {HTMLElement} root
 * @param {HTMLSelectElement} select
 */
const setDigest = async(root, select) => {
    const pending = new Pending('local_pulseboard/digest');
    const previous = select.dataset.current || select.querySelector('option[selected]')?.value || 'off';
    select.disabled = true;
    try {
        const result = await call('local_pulseboard_set_digest', {
            contextid: parseInt(root.dataset.contextid, 10),
            frequency: select.value,
        });
        select.dataset.current = select.value;
        addToast(await getString(result.subscribed ? 'digest_on' : 'digest_off', 'local_pulseboard'));
    } catch (e) {
        select.value = previous;
        report(e);
    } finally {
        select.disabled = false;
        pending.resolve();
    }
};

/**
 * Send the nudge to the selected students.
 *
 * @param {HTMLElement} root
 * @param {HTMLFormElement} form
 */
const sendNudge = async(root, form) => {
    const button = form.querySelector('[type=submit]');
    if (button.disabled) {
        // The messages are on their way.
        return;
    }
    const selected = [...root.querySelectorAll('input[name="lpb-student"]:checked')].map(i => parseInt(i.value, 10));
    const field = form.querySelector('[name=message]');
    const invalid = !selected.length || !field.value.trim();
    field.classList.toggle('is-invalid', invalid);
    field.setAttribute('aria-invalid', invalid ? 'true' : 'false');
    if (invalid) {
        field.focus();
        return;
    }
    const pending = new Pending('local_pulseboard/nudge');
    button.disabled = true;
    try {
        const result = await call('local_pulseboard_send_nudge', {
            courseid: parseInt(root.dataset.courseid, 10),
            userids: selected,
            message: field.value.trim(),
        }, SENDLIMIT);
        addToast(await getString('nudge_result', 'local_pulseboard', {sent: result.sent.length, skipped: result.skipped.length}));
        root.querySelectorAll('input[name="lpb-student"], [data-action="lpb-selectall"]').forEach(i => {
            i.checked = false;
        });
    } catch (e) {
        report(e);
    } finally {
        button.disabled = false;
        pending.resolve();
    }
};

/**
 * Wire up the dashboard.
 */
export const init = () => {
    const root = document.querySelector('[data-region="lpb-dashboard"]');
    if (!root) {
        return;
    }
    // The messages about a lost connection have to be there before the connection is lost.
    prepare().catch(report);
    root.addEventListener('change', (e) => {
        if (e.target.dataset.action === 'lpb-digest') {
            setDigest(root, e.target);
        } else if (e.target.dataset.action === 'lpb-selectall') {
            root.querySelectorAll('input[name="lpb-student"]').forEach(i => {
                i.checked = e.target.checked;
            });
        }
        if (e.target.name === 'lpb-student' || e.target.dataset.action === 'lpb-selectall') {
            const field = root.querySelector('[data-region="lpb-nudge"] [name=message]');
            if (field) {
                field.classList.remove('is-invalid');
            }
        }
    });
    root.addEventListener('submit', (e) => {
        if (e.target.dataset.region === 'lpb-nudge') {
            e.preventDefault();
            sendNudge(root, e.target);
        }
    });
};
