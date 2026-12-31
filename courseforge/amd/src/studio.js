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
 * Staging canvas behaviour of the CourseForge studio.
 *
 * @module     local_courseforge/studio
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString, getStrings} from 'core/str';
import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import {call, prepare, report} from 'local_courseforge/request';

/** @var {Number} Milliseconds for an answer of the model. A little more than the server itself waits for it. */
const AILIMIT = 700 * 1000;

/** @var {Number} Milliseconds for writing a blueprint into the course. */
const FORGELIMIT = 300 * 1000;

/** @var {Number} Milliseconds between two questions whether a queued blueprint is done. */
const POLLTIME = 5000;

/**
 * Render a template and get a native promise.
 *
 * @param {String} name
 * @param {Object} context
 * @returns {Promise}
 */
const render = (name, context) => Promise.resolve(Templates.renderForPromise(name, context));

let root = null;
let doc = null;
let dirty = false;
let working = false;

/**
 * Read the blueprint document from the canvas.
 */
const readDocument = () => {
    const holder = root.querySelector('[data-region="lcf-document"]');
    doc = holder && holder.dataset.document ? JSON.parse(holder.dataset.document) : null;
    dirty = false;
};

/**
 * Resolve a dotted path to its parent object and last key.
 *
 * @param {String} path
 * @returns {Array} [parent, key]
 */
const resolve = (path) => {
    const parts = path.split('.');
    const key = parts.pop();
    let node = doc;
    parts.forEach((part) => {
        node = node[/^\d+$/.test(part) ? parseInt(part, 10) : part];
    });
    return [node, /^\d+$/.test(key) ? parseInt(key, 10) : key];
};

/**
 * Escape text for use inside HTML.
 *
 * @param {String} text
 * @returns {String}
 */
const escapeHtml = (text) => {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
};

/**
 * Store an edited field value in the document.
 *
 * @param {HTMLElement} field
 */
const storeField = (field) => {
    if (!doc) {
        return;
    }
    const [parent, key] = resolve(field.dataset.path);
    let value = field.value;
    if (field.dataset.type === 'number') {
        value = parseFloat(value);
        if (isNaN(value)) {
            // An empty field while somebody is typing is not a zero.
            return;
        }
    } else if (field.dataset.type === 'bool') {
        value = value === '1';
    } else if (field.dataset.type === 'html') {
        value = value.split(/\n\s*\n/).map((p) => '<p>' + escapeHtml(p.trim()) + '</p>').join('');
    }
    parent[key] = value;
    dirty = true;
};

/**
 * Show a loading state on the studio.
 *
 * @param {Boolean} busy
 */
const setBusy = (busy) => {
    root.classList.toggle('lcf-busy', busy);
    root.setAttribute('aria-busy', busy ? 'true' : 'false');
    root.querySelectorAll('[data-action^="lcf-"]').forEach((button) => {
        if (busy) {
            button.dataset.wasDisabled = button.disabled ? '1' : '0';
            button.disabled = true;
        } else if (button.dataset.wasDisabled !== undefined) {
            button.disabled = button.dataset.wasDisabled === '1';
            delete button.dataset.wasDisabled;
        }
    });
};

/**
 * Switch tabs, keyboard accessible.
 *
 * @param {HTMLElement} tab
 */
const selectTab = (tab) => {
    const tabs = root.querySelectorAll('[data-lcf-tab]');
    tabs.forEach((other) => {
        const active = other === tab;
        other.classList.toggle('active', active);
        other.setAttribute('aria-selected', active ? 'true' : 'false');
        other.tabIndex = active ? 0 : -1;
        root.querySelector('[data-lcf-pane="' + other.dataset.lcfTab + '"]').hidden = !active;
    });
};

/**
 * Replace the canvas with a new context. The open tab stays open.
 *
 * @param {String} canvasjson
 * @returns {Promise}
 */
const renderCanvas = async(canvasjson) => {
    const {html, js} = await render('local_courseforge/canvas', JSON.parse(canvasjson));
    const open = root.querySelector('[data-lcf-tab].active')?.dataset.lcfTab;
    Templates.replaceNodeContents(root.querySelector('[data-region="lcf-canvas"]'), html, js);
    readDocument();
    const tab = open && root.querySelector('[data-lcf-tab="' + open + '"]');
    if (tab) {
        selectTab(tab);
    }
};

/**
 * Do something that takes a while, with feedback.
 *
 * @param {String} name
 * @param {Function} action
 * @returns {Promise<Boolean>} Whether it worked.
 */
const attempt = async(name, action) => {
    const pending = new Pending('local_courseforge/' + name);
    setBusy(true);
    try {
        await action();
        return true;
    } catch (error) {
        report(error);
        return false;
    } finally {
        setBusy(false);
        pending.resolve();
    }
};

/**
 * Arguments that every change of the blueprint needs.
 *
 * The version lets the server refuse a change when somebody else has saved the blueprint since this page was loaded.
 *
 * @returns {Object}
 */
const subject = () => ({
    blueprintid: parseInt(root.dataset.blueprintid, 10),
    version: root.querySelector('[data-region="lcf-document"]')?.dataset.version ?? '',
});

/**
 * Let the model write, and show the result.
 *
 * @param {String} methodname
 * @param {Object} args
 * @param {String} donestring String id for the success toast.
 * @returns {Promise<Boolean>}
 */
const askModel = (methodname, args, donestring) => attempt(methodname, async() => {
    const canvas = root.querySelector('[data-region="lcf-canvas"]');
    // The answer replaces the canvas, so nobody should type into the old one.
    canvas.inert = true;
    try {
        const response = await call('local_courseforge_' + methodname, {...subject(), ...args}, AILIMIT);
        await renderCanvas(response.canvas);
        addToast(await getString(donestring, 'local_courseforge'));
        if (response.dropped && response.dropped.length) {
            const message = await getString('partsdropped', 'local_courseforge');
            await Notification.addNotification({
                message: escapeHtml(message) + '<ul>' + response.dropped.map((d) => '<li>' + escapeHtml(d) + '</li>').join('')
                    + '</ul>',
                type: 'warning',
            });
        }
    } finally {
        canvas.inert = false;
    }
});

/**
 * Save the document.
 *
 * @returns {Promise<Boolean>}
 */
const save = () => attempt('save_blueprint', async() => {
    let response;
    let sent;
    do {
        // What was typed during the last request is saved as well, else the new canvas would drop it.
        sent = JSON.stringify(doc);
        response = await call('local_courseforge_save_blueprint', {...subject(), document: sent});
        root.querySelector('[data-region="lcf-document"]').dataset.version = JSON.parse(response.canvas).version;
    } while (JSON.stringify(doc) !== sent);
    await renderCanvas(response.canvas);
    addToast(await getString('saved', 'local_courseforge'));
});

/**
 * Change the document and save it. When it cannot be saved, the document stays as the page shows it.
 *
 * @param {Function} change
 * @param {Function} undo
 * @returns {Promise}
 */
const changeAndSave = async(change, undo) => {
    change();
    if (!(await save())) {
        undo();
    }
};

/**
 * Ask for acceptance of the AI policy when needed.
 *
 * @returns {Promise<Boolean>}
 */
const ensurePolicy = async() => {
    if (root.dataset.policyaccepted === '1') {
        return true;
    }
    const [title, body, accept] = await getStrings([
        {key: 'aipolicytitle', component: 'local_courseforge'},
        {key: 'userpolicy', component: 'core_ai'},
        {key: 'aipolicyaccept', component: 'local_courseforge'},
    ]);
    const modal = await ModalSaveCancel.create({title, body, buttons: {save: accept}, show: true, removeOnClose: true});
    const accepted = await new Promise((resolve) => {
        // The window closes right after the button was pressed. The first answer counts.
        modal.getRoot().on(ModalEvents.save, () => resolve(true));
        modal.getRoot().on(ModalEvents.hidden, () => resolve(false));
    });
    if (accepted) {
        await call('core_ai_set_policy_status', {contextid: parseInt(root.dataset.contextid, 10)});
        root.dataset.policyaccepted = '1';
    }
    return accepted;
};

/**
 * Ask a question in a window.
 *
 * @param {Object} title Text of the title and of the button.
 * @param {String} question
 * @returns {Promise<Boolean>}
 */
const confirmed = async(title, question) => {
    const [heading, text] = await getStrings([title, {key: question, component: 'local_courseforge'}]);
    try {
        await Notification.saveCancelPromise(heading, text, heading);
        return true;
    } catch (cancelled) {
        return false;
    }
};

/**
 * Follow a queued forge until it is done, then reload.
 *
 * @param {Number} failures Requests that failed in a row.
 */
const pollQueued = (failures = 0) => {
    window.setTimeout(async() => {
        try {
            const {status} = await call('local_courseforge_get_blueprint_status', {
                blueprintid: parseInt(root.dataset.blueprintid, 10),
            });
            if (status !== 'queued') {
                window.location.reload();
                return;
            }
            failures = 0;
        } catch (error) {
            // One lost request is no reason to stop waiting.
            failures++;
            if (failures >= 5 || error.errorcode === 'error:session') {
                report(error);
                return;
            }
        }
        pollQueued(failures);
    }, POLLTIME);
};

/**
 * What the buttons do.
 */
const actions = {
    'lcf-generate': async() => {
        const title = {key: 'regenerateall', component: 'local_courseforge'};
        if (!(await ensurePolicy()) || (doc && !(await confirmed(title, 'confirmregenerateall')))) {
            return;
        }
        addToast(await getString('generating', 'local_courseforge'));
        await askModel('generate_blueprint', {}, 'generated');
    },
    'lcf-save': save,
    'lcf-regenerate': async(button) => {
        const parts = button.dataset.path.split('.');
        // The answer brings a new canvas, so changes that are not saved yet would be lost.
        if (!(await ensurePolicy()) || (dirty && !(await save()))) {
            return;
        }
        await askModel('regenerate_item', {
            section: parseInt(parts[1], 10),
            kind: button.dataset.kind,
            index: parseInt(parts[3], 10),
        }, 'regenerated');
    },
    'lcf-move': async(button) => {
        const [list, index] = resolve(button.dataset.path);
        const target = index + parseInt(button.dataset.dir, 10);
        if (!Array.isArray(list) || target < 0 || target >= list.length) {
            return;
        }
        const swap = () => {
            [list[index], list[target]] = [list[target], list[index]];
        };
        await changeAndSave(swap, swap);
    },
    'lcf-remove': async(button) => {
        const [list, index] = resolve(button.dataset.path);
        if (!(await confirmed({key: 'remove', component: 'core'}, 'confirmremoveitem'))) {
            return;
        }
        const item = list[index];
        await changeAndSave(() => list.splice(index, 1), () => list.splice(index, 0, item));
    },
    'lcf-forge': async() => {
        if (dirty && !(await save())) {
            return;
        }
        if (!(await confirmed({key: 'forge', component: 'local_courseforge'}, 'confirmforge'))) {
            return;
        }
        let queued = false;
        const done = await attempt('forge', async() => {
            ({queued} = await call('local_courseforge_forge_blueprint', subject(), FORGELIMIT));
            addToast(await getString(queued ? 'forgequeued' : 'forged', 'local_courseforge'));
        });
        if (!done) {
            return;
        }
        // The blueprint can no longer be edited. The page loads again when everything is there.
        dirty = false;
        setBusy(true);
        root.querySelector('[data-region="lcf-canvas"]').inert = true;
        if (queued) {
            pollQueued();
        } else {
            window.location.reload();
        }
    },
};

/**
 * Click handler.
 *
 * @param {Event} e
 */
const onClick = async(e) => {
    const tab = e.target.closest('[data-lcf-tab]');
    if (tab) {
        selectTab(tab);
        tab.focus();
        return;
    }
    const button = e.target.closest('[data-action^="lcf-"]');
    if (!button || !root.contains(button) || !actions[button.dataset.action]) {
        return;
    }
    e.preventDefault();
    if (working) {
        // A second click while texts, windows or answers are still on their way.
        return;
    }
    working = true;
    try {
        await actions[button.dataset.action](button);
    } catch (error) {
        report(error);
    } finally {
        working = false;
    }
};

/**
 * Keyboard navigation between tabs.
 *
 * @param {KeyboardEvent} e
 */
const onKeydown = (e) => {
    const tab = e.target.closest('[data-lcf-tab]');
    if (!tab || !['ArrowLeft', 'ArrowRight'].includes(e.key)) {
        return;
    }
    const tabs = [...root.querySelectorAll('[data-lcf-tab]')];
    const next = tabs[(tabs.indexOf(tab) + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
    selectTab(next);
    next.focus();
    e.preventDefault();
};

/**
 * Initialise the studio.
 */
export const init = () => {
    root = document.querySelector('[data-region="lcf-studio"]');
    if (!root) {
        return;
    }
    readDocument();
    // The messages about a lost connection have to be there before the connection is lost.
    prepare().catch(report);
    root.addEventListener('click', onClick);
    root.addEventListener('keydown', onKeydown);
    // Both, because a list only reports a change and a text that is still being typed only an input.
    ['input', 'change'].forEach((type) => root.addEventListener(type, (e) => {
        if (e.target.matches('input[data-path], select[data-path], textarea[data-path]')) {
            storeField(e.target);
        }
    }));
    window.addEventListener('beforeunload', (e) => {
        if (dirty) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
    if (root.querySelector('[data-region="lcf-queued"]')) {
        pollQueued();
    }
};
