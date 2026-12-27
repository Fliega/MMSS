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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable complexity, promise/param-names */

import Ajax from 'core/ajax';
import Templates from 'core/templates';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString, getStrings} from 'core/str';
import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';

/**
 * Call a web service and get a native promise (core/ajax returns jQuery promises).
 *
 * @param {String} methodname
 * @param {Object} args
 * @returns {Promise}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}])[0]);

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
        value = parseFloat(value) || 0;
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
 * Replace the canvas with a new context.
 *
 * @param {String} canvasjson
 * @returns {Promise}
 */
const renderCanvas = async(canvasjson) => {
    const {html, js} = await render('local_courseforge/canvas', JSON.parse(canvasjson));
    Templates.replaceNodeContents(root.querySelector('[data-region="lcf-canvas"]'), html, js);
    readDocument();
};

/**
 * Run a web service call that returns a new canvas, with feedback.
 *
 * @param {String} methodname
 * @param {Object} args
 * @param {String} donestring String id for the success toast.
 * @returns {Promise}
 */
const canvasAction = async(methodname, args, donestring) => {
    const pending = new Pending('local_courseforge/' + methodname);
    setBusy(true);
    try {
        const response = await call(methodname, args);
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
        return true;
    } catch (error) {
        Notification.exception(error);
        return false;
    } finally {
        setBusy(false);
        pending.resolve();
    }
};

/**
 * Save the document.
 *
 * @returns {Promise}
 */
const save = () => canvasAction('local_courseforge_save_blueprint', {
    blueprintid: parseInt(root.dataset.blueprintid, 10),
    document: JSON.stringify(doc),
}, 'saved');

/**
 * Change the document and save it. When it cannot be saved, the document stays as the page shows it.
 *
 * @param {Function} change
 * @returns {Promise}
 */
const changeAndSave = async(change) => {
    const before = JSON.stringify(doc);
    change();
    if (!(await save())) {
        doc = JSON.parse(before);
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
    return new Promise((resolvePromise) => {
        modal.getRoot().on(ModalEvents.save, async() => {
            try {
                await call('core_ai_set_policy_status', {contextid: parseInt(root.dataset.contextid, 10)});
                root.dataset.policyaccepted = '1';
                resolvePromise(true);
            } catch (error) {
                Notification.exception(error);
                resolvePromise(false);
            }
        });
        modal.getRoot().on(ModalEvents.hidden, () => resolvePromise(root.dataset.policyaccepted === '1'));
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
    tab.focus();
};

/**
 * Follow a queued forge until it is done, then reload.
 */
const pollQueued = () => {
    let failures = 0;
    const timer = setInterval(async() => {
        try {
            const response = await call('local_courseforge_get_blueprint_status', {
                blueprintid: parseInt(root.dataset.blueprintid, 10),
            });
            failures = 0;
            if (response.status !== 'queued') {
                clearInterval(timer);
                window.location.reload();
            }
        } catch (error) {
            // One lost request is no reason to stop waiting.
            failures++;
            if (failures >= 5) {
                clearInterval(timer);
                Notification.exception(error);
            }
        }
    }, 5000);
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
        return;
    }
    const button = e.target.closest('[data-action^="lcf-"]');
    if (!button || !root.contains(button)) {
        return;
    }
    e.preventDefault();
    const blueprintid = parseInt(root.dataset.blueprintid, 10);
    switch (button.dataset.action) {
        case 'lcf-generate': {
            if (!(await ensurePolicy())) {
                return;
            }
            if (doc) {
                const [title, question, yes] = await getStrings([
                    {key: 'regenerateall', component: 'local_courseforge'},
                    {key: 'confirmregenerateall', component: 'local_courseforge'},
                    {key: 'regenerateall', component: 'local_courseforge'},
                ]);
                try {
                    await Notification.saveCancelPromise(title, question, yes);
                } catch (cancelled) {
                    return;
                }
            }
            addToast(await getString('generating', 'local_courseforge'));
            await canvasAction('local_courseforge_generate_blueprint', {blueprintid}, 'generated');
            break;
        }
        case 'lcf-save':
            await save();
            break;
        case 'lcf-regenerate': {
            if (!(await ensurePolicy())) {
                return;
            }
            // The answer brings a new canvas, so changes that are not saved yet would be lost.
            if (dirty && !(await save())) {
                return;
            }
            const parts = button.dataset.path.split('.');
            await canvasAction('local_courseforge_regenerate_item', {
                blueprintid,
                section: parseInt(parts[1], 10),
                kind: button.dataset.kind,
                index: parseInt(parts[3], 10),
            }, 'regenerated');
            break;
        }
        case 'lcf-move': {
            const [list, index] = resolve(button.dataset.path);
            const target = index + parseInt(button.dataset.dir, 10);
            if (!Array.isArray(list) || target < 0 || target >= list.length) {
                return;
            }
            await changeAndSave(() => {
                [list[index], list[target]] = [list[target], list[index]];
            });
            break;
        }
        case 'lcf-remove': {
            const [title, question, yes] = await getStrings([
                {key: 'remove', component: 'core'},
                {key: 'confirmremoveitem', component: 'local_courseforge'},
                {key: 'remove', component: 'core'},
            ]);
            try {
                await Notification.saveCancelPromise(title, question, yes);
            } catch (cancelled) {
                return;
            }
            const [list, index] = resolve(button.dataset.path);
            await changeAndSave(() => list.splice(index, 1));
            break;
        }
        case 'lcf-forge': {
            if (dirty && !(await save())) {
                return;
            }
            const [title, question, yes] = await getStrings([
                {key: 'forge', component: 'local_courseforge'},
                {key: 'confirmforge', component: 'local_courseforge'},
                {key: 'forge', component: 'local_courseforge'},
            ]);
            try {
                await Notification.saveCancelPromise(title, question, yes);
            } catch (cancelled) {
                return;
            }
            const pending = new Pending('local_courseforge/forge');
            let queued = false;
            setBusy(true);
            try {
                const response = await call('local_courseforge_forge_blueprint', {blueprintid});
                queued = response.queued;
                if (queued) {
                    addToast(await getString('forgequeued', 'local_courseforge'));
                    pollQueued();
                } else {
                    addToast(await getString('forged', 'local_courseforge'));
                    window.location.reload();
                }
            } catch (error) {
                Notification.exception(error);
            } finally {
                // A queued blueprint can no longer be edited. The page loads again when it is done.
                setBusy(queued);
                pending.resolve();
            }
            break;
        }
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
    root.addEventListener('click', onClick);
    root.addEventListener('keydown', onKeydown);
    root.addEventListener('change', (e) => {
        if (e.target.matches('[data-path]')) {
            storeField(e.target);
        }
    });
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
