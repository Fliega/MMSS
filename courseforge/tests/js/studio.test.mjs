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
 * Editing, generating and forging in the studio, with a server that works, fails or keeps silent.
 *
 * @module     local_courseforge/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, key, load, modules, page, refusal, seen, send, server, settle, template, text, type} from './kit/moodle.mjs';

let stored = null;
let version = 0;

const question = (name) => ({qtype: 'shortanswer', name, questiontext: `<p>${name}</p>`, bloom: 'remember', defaultmark: 1,
    answers: [{text: 'p<0.05', fraction: 1, feedback: ''}]});
const start = () => ({title: 'Statistics', sections: [
    {title: 'Samples', activities: [], questions: [question('One'), question('Two')]},
    {title: '<img src=x onerror=alert(1)>', activities: [], questions: []},
    {title: 'Smith & Co', activities: [], questions: []},
]});

/** What the server exports for the canvas, as far as these tests look at it. */
const canvas = () => ({
    editable: true, canforge: true, generated: stored !== null, document: JSON.stringify(stored), version: `v${version}`,
    counts: {sections: 3, questions: 2, rubrics: 0},
    sections: (stored?.sections ?? []).map((section, si, all) => ({
        index: si, number: si + 1, path: `sections.${si}`, title: section.title, first: si === 0, last: si === all.length - 1,
        activities: [], hasquestions: section.questions.length > 0, questioncount: section.questions.length,
        questions: section.questions.map((one, qi) => ({
            path: `sections.${si}.questions.${qi}`, qtypename: 'Short answer', defaultmark: one.defaultmark, bloomoptions: [],
            questiontext: one.questiontext.replace(/<[^>]+>/g, ''), hasanswers: true, first: qi === 0,
            last: qi === section.questions.length - 1, answers: one.answers.map((answer, ai) => ({
                path: `sections.${si}.questions.${qi}.answers.${ai}`, text: answer.text, html: false, percent: 100, feedback: '',
            })),
        })),
    })),
});

const open = async(more = {}, document = start()) => {
    stored = document;
    version = 1;
    page(template('studio', {blueprintid: 4, contextid: 30, isdraft: true, aiavailable: true, policyaccepted: true, unlimited: true,
        canvas: canvas(), ...more}));
    server.answers({
        save_blueprint: (args) => {
            if (args.version !== `v${version}`) {
                return refusal('error:changedmeanwhile', text('error:changedmeanwhile'));
            }
            stored = JSON.parse(args.document);
            version++;
            return {status: 'draft', canvas: JSON.stringify(canvas())};
        },
        generate_blueprint: () => {
            stored = {title: 'New', sections: [{title: 'Written by the model', activities: [], questions: []}]};
            version++;
            return {status: 'draft', canvas: JSON.stringify(canvas()), dropped: ['<b>hotspot</b> is not supported']};
        },
        regenerate_item: ({section, index}) => {
            stored.sections[section].questions[index] = question('Again');
            version++;
            return {status: 'draft', canvas: JSON.stringify(canvas())};
        },
        forge_blueprint: {status: 'forged', queued: false, summary: ''},
        set_policy_status: {success: true},
    });
    (await load('studio')).init();
    await settle();
};

const at = (path) => document.querySelector(`[data-path="${path}"][id], input[data-path="${path}"]`);
const button = (action, more = '') => document.querySelector(`[data-action="lcf-${action}"]${more}`);
const click = async(...args) => {
    button(...args).click();
    await settle();
};
const answer = async(yes) => {
    seen.questions.at(-1).answer(yes);
    await settle();
};
const leaving = () => {
    const event = new window.Event('beforeunload', {cancelable: true});
    window.dispatchEvent(event);
    return event.defaultPrevented;
};

test('every module loads', async() => {
    page();
    assert.deepEqual(modules(), ['request', 'studio']);
    await Promise.all(modules().map(load));
    (await load('studio')).init();
});

test('two requests that fail at the same moment after a new login both go through with the new key', async() => {
    await open();
    const {call} = await load('request');
    const config = stubsOfMoodle('core/config');
    const old = config.sesskey;
    server.answers({
        save_blueprint: () => {
            if (config.sesskey === old) {
                throw refusal('invalidsesskey');
            }
            return {done: true};
        },
        'page.php': 'M.cfg = {"sesskey":"fresh","userId":3}',
    });
    const ask = () => call('local_courseforge_save_blueprint', {});
    assert.deepEqual(await Promise.all([ask(), ask()]), [{done: true}, {done: true}]);
});

test('what was typed is saved, and leaving the page before that asks first', async() => {
    await open();
    assert.equal(document.querySelector('img'), null, 'A title is text and never markup');
    assert.equal(leaving(), false);
    at('sections.2.title').value = 'Smith & Sons';
    send(at('sections.2.title'), 'input');
    assert.equal(leaving(), true, 'Also while the field still has the focus');
    type(at('sections.0.questions.0.answers.0.text'), 'n<30');
    type(at('sections.0.questions.1.questiontext'), 'Is p<0.05 enough?');
    await click('save');
    const [{args}] = server.named('save_blueprint');
    const sent = JSON.parse(args.document);
    assert.equal(args.version, 'v1');
    assert.equal(sent.sections[2].title, 'Smith & Sons');
    assert.equal(sent.sections[0].questions[0].answers[0].text, 'n<30', 'A short answer is plain text');
    assert.equal(sent.sections[0].questions[1].questiontext, '<p>Is p&lt;0.05 enough?</p>');
    assert.equal(leaving(), false);
    assert.equal(seen.toasts[0].message, text('saved'));
});

test('an emptied number is not a zero', async() => {
    await open();
    const mark = document.querySelector('[data-path="sections.0.questions.0.defaultmark"]');
    type(mark, '');
    type(mark, '2.5');
    type(mark, '');
    await click('save');
    assert.equal(stored.sections[0].questions[0].defaultmark, 2.5);
});

test('what is typed while a save is running is saved as well', async() => {
    await open();
    type(at('sections.0.title'), 'First');
    const save = server.list.save_blueprint;
    let during = () => type(at('sections.0.title'), 'First and second');
    server.answers({save_blueprint: (args) => {
        during();
        during = () => null;
        return save(args);
    }});
    await click('save');
    assert.equal(server.named('save_blueprint').length, 2);
    assert.equal(stored.sections[0].title, 'First and second');
    assert.equal(at('sections.0.title').value, 'First and second');
    assert.deepEqual(seen.exceptions, []);
});

test('the open tab stays open, and the arrow keys change it', async() => {
    await open();
    const tab = (name) => document.querySelector(`[data-lcf-tab="${name}"]`);
    tab('structure').focus();
    key(tab('structure'), 'ArrowRight');
    assert.equal(document.activeElement, tab('questions'));
    await click('save');
    assert.equal(tab('questions').getAttribute('aria-selected'), 'true');
    assert.equal(document.querySelector('[data-lcf-pane="questions"]').hidden, false);
    assert.equal(document.querySelector('[data-lcf-pane="structure"]').hidden, true);
});

test('a double click acts once', async() => {
    await open();
    for (const action of ['save', 'regenerate', 'forge', 'remove', 'generate']) {
        button(action).click();
        button(action)?.click();
        await settle();
        if (['forge', 'remove', 'generate'].includes(action)) {
            await answer(false);
        }
    }
    assert.equal(server.named('save_blueprint').length, 1);
    assert.equal(server.named('regenerate_item').length, 1);
    assert.equal(seen.questions.length, 3);
    assert.equal(server.named('forge_blueprint').length, 0);
});

test('moving and removing work on the right part, and are undone when they cannot be saved', async() => {
    await open();
    const titles = () => stored.sections.map((section) => section.title[0]).join('');
    await click('move', '[data-path="sections.0"][data-dir="1"]');
    assert.equal(titles(), '<SS');
    server.state = 'refused';
    await click('move', '[data-path="sections.0"][data-dir="1"]');
    await click('remove', '[data-path="sections.0"]');
    await answer(true);
    assert.equal(seen.alerts.length, 2);
    server.state = 'ok';
    type(at('sections.2.title'), 'Zed');
    await click('save');
    assert.equal(titles(), '<SZ', 'Only the typed title has changed');
    await click('remove', '[data-path="sections.0"]');
    await answer(true);
    assert.equal(titles(), 'SZ');
});

for (const [state, message] of [['refused', 'error:connection'], ['down', 'error:connection'], ['garbage', 'error:connection'], ['loggedout', 'error:session']]) {
    test(`with the server "${state}" the typed text stays and can be saved later`, async() => {
        await open();
        type(at('sections.0.title'), 'A long evening of work');
        server.state = state;
        await click('save');
        await click('forge');
        assert.deepEqual(seen.alerts.map((one) => one.message), [text(message), text(message)]);
        assert.deepEqual([seen.signin, seen.went, seen.questions], [[], [], []], 'Nothing is forged that is not saved');
        assert.equal(at('sections.0.title').value, 'A long evening of work');
        assert.equal(button('save').disabled, false);
        assert.equal(leaving(), true);
        server.state = 'ok';
        await click('save');
        assert.equal(stored.sections[0].title, 'A long evening of work');
    });
}

test('somebody else has saved in the meantime', async() => {
    await open();
    version = 7;
    type(at('sections.0.title'), 'Mine');
    await click('save');
    assert.equal(seen.exceptions[0].message, text('error:changedmeanwhile'));
    assert.equal(at('sections.0.title').value, 'Mine');
    assert.equal(leaving(), true);
});

test('the policy is accepted with one click, and then the model writes', async() => {
    await open({policyaccepted: false}, null);
    await click('generate');
    assert.equal(server.requests.length, 0);
    seen.modals[0].press('save');
    await settle();
    assert.deepEqual(server.requests.map((one) => one.name), ['core_ai_set_policy_status', 'local_courseforge_generate_blueprint']);
    assert.equal(at('sections.0.title').value, 'Written by the model');
    assert.match(seen.notifications[0].message, /&lt;b&gt;hotspot/);
});

test('without the policy nothing is sent', async() => {
    await open({policyaccepted: false}, null);
    await click('generate');
    seen.modals[0].hide();
    await settle();
    assert.equal(server.requests.length, 0);
    await click('generate');
    assert.equal(seen.modals.length, 2, 'The question comes again');
});

test('edits are saved before one question is written again', async() => {
    await open();
    type(at('sections.0.title'), 'Edited');
    await click('regenerate', '[data-path="sections.0.questions.1"]');
    assert.deepEqual(server.requests.map((one) => one.name.split('_forge_').pop().replace('local_courseforge_', '')),
        ['save_blueprint', 'regenerate_item']);
    const {args} = server.requests[1];
    assert.deepEqual(args, {blueprintid: 4, version: 'v2', section: 0, kind: 'question', index: 1});
    assert.equal(stored.sections[0].title, 'Edited');
    assert.equal(at('sections.0.questions.1.questiontext').value, 'Again');
});

test('a model that never answers gives the page back after its time limit', async(t) => {
    await open();
    t.mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    await click('regenerate');
    const region = document.querySelector('[data-region="lcf-canvas"]');
    assert.equal(region.inert, true, 'Nobody types into a canvas that is replaced');
    t.mock.timers.tick(610 * 1000);
    await settle();
    assert.equal(button('save').disabled, true, 'The server itself waits ten minutes');
    t.mock.timers.tick(100 * 1000);
    await settle();
    assert.equal(seen.alerts[0].message, text('error:timeout'));
    assert.deepEqual([button('save').disabled, region.inert, seen.pending], [false, false, []]);
});

test('a refusal of the AI service is shown', async() => {
    await open();
    server.answers({regenerate_item: () => refusal('error:quotaexceeded', 'Nothing left today')});
    await click('regenerate');
    assert.equal(seen.exceptions[0].message, 'Nothing left today');
    assert.equal(button('regenerate').disabled, false);
});

test('forging opens the finished blueprint without a warning', async() => {
    await open();
    type(at('sections.0.title'), 'Last change');
    await click('forge');
    await answer(true);
    assert.deepEqual(server.named('forge_blueprint')[0].args, {blueprintid: 4, version: 'v2'});
    assert.deepEqual(seen.went, ['reload']);
    assert.equal(leaving(), false);
    assert.equal(button('forge').disabled, true, 'No second course while the page loads');
});

test('a queued blueprint is followed until it is done', async(t) => {
    await open();
    t.mock.timers.enable({apis: ['setTimeout']});
    const tick = async(milliseconds = 5000) => {
        t.mock.timers.tick(milliseconds);
        await settle();
    };
    let status = 'queued';
    server.answers({forge_blueprint: {status: 'queued', queued: true, summary: ''}, get_blueprint_status: () => ({status})});
    await click('forge');
    await answer(true);
    await tick();
    server.state = 'refused';
    await tick();
    await tick();
    server.state = 'hanging';
    await tick();
    await tick(20000);
    assert.equal(server.named('get_blueprint_status').length, 4, 'Only one question at a time');
    await tick(30000);
    assert.deepEqual([seen.alerts, seen.went], [[], []]);
    server.state = 'ok';
    status = 'forged';
    await tick();
    assert.deepEqual(seen.went, ['reload']);
});

test('waiting ends with a message when the login has ended', async(t) => {
    await open({isqueued: true, isdraft: false});
    // The timer of the page that is already waiting.
    t.mock.timers.enable({apis: ['setTimeout']});
    server.state = 'loggedout';
    (await load('studio')).init();
    await settle();
    t.mock.timers.tick(5000);
    await settle();
    assert.equal(seen.alerts[0].message, text('error:session'));
});
