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
 * Messages to students and the digest of the dashboard, with a server that works, fails or keeps silent.
 *
 * @module     local_pulseboard/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, load, modules, page, refusal, seen, send, server, settle, template, text, type} from './kit/moodle.mjs';

const student = (ref, name) => ({ref, name, score: 72, band: 'high', bandlabel: 'High', high: true, factors: []});

const open = async() => {
    page(template('course', {
        courseid: 2, contextid: 30, kpis: [], levels: [], canwatch: true, cannudge: true, candigest: true, haswatchlist: true,
        digestoptions: ['off', 'weekly', 'monthly'].map((value) => ({value, label: value, selected: value === 'weekly'})),
        watchlist: [student(5, 'Jonas Weber'), student(6, '<img src=x onerror=alert(1)>'), student(7, 'Smith & Co')],
    }));
    server.answers({
        send_nudge: ({userids}) => ({sent: userids, skipped: []}),
        set_digest: ({frequency}) => ({subscribed: frequency !== 'off'}),
    });
    (await load('dashboard')).init();
    await settle();
};

const boxes = () => document.querySelectorAll('input[name="lpb-student"]');
const form = () => document.querySelector('[data-region="lpb-nudge"]');
const field = () => form().querySelector('[name=message]');
const button = () => form().querySelector('[type=submit]');
const select = () => document.querySelector('[data-action="lpb-digest"]');
const pick = (...places) => places.forEach((place) => {
    boxes()[place].checked = true;
    send(boxes()[place], 'change');
});
const submit = async() => {
    send(form(), 'submit');
    await settle();
};

test('every module loads', async() => {
    page();
    assert.deepEqual(modules(), ['dashboard', 'request']);
    await Promise.all(modules().map(load));
    (await load('dashboard')).init();
});

test('the message goes to the chosen students only', async() => {
    await open();
    pick(0, 2);
    type(field(), '  With n<30, please talk to me.  ');
    await submit();
    assert.deepEqual(server.named('send_nudge')[0].args, {courseid: 2, userids: [5, 7], message: 'With n<30, please talk to me.'});
    assert.equal(seen.toasts[0].message, 'Sent: 2. Skipped: 0.');
    assert.equal([...boxes()].some((box) => box.checked), false, 'Nobody stays chosen for a second message');
    assert.equal(button().disabled, false);
    assert.equal(document.querySelector('img'), null, 'A name is text and never markup');
});

test('nothing is sent without a student or without a text', async() => {
    await open();
    await submit();
    assert.equal(field().getAttribute('aria-invalid'), 'true');
    pick(0);
    assert.equal(field().classList.contains('is-invalid'), false);
    type(field(), '   ');
    await submit();
    assert.equal(server.named('send_nudge').length, 0);
});

test('the box in the heading chooses everybody and nobody', async() => {
    await open();
    const all = document.querySelector('[data-action="lpb-selectall"]');
    for (const on of [true, false]) {
        all.checked = on;
        send(all, 'change');
        assert.deepEqual([...boxes()].map((box) => box.checked), [on, on, on]);
    }
});

test('a double click sends one message', async() => {
    await open();
    pick(0);
    send(form(), 'submit');
    send(form(), 'submit');
    await settle();
    assert.equal(server.named('send_nudge').length, 1);
});

for (const [state, message] of [['refused', 'error:connection'], ['down', 'error:connection'], ['garbage', 'error:connection'], ['loggedout', 'error:session']]) {
    test(`with the server "${state}" the text and the choice stay`, async() => {
        await open();
        pick(1);
        type(field(), 'A long and careful message');
        server.state = state;
        await submit();
        assert.deepEqual(seen.alerts, [{title: '[error, core]', message: text(message)}]);
        assert.deepEqual([seen.signin, seen.went, seen.toasts], [[], [], []]);
        assert.equal(field().value, 'A long and careful message');
        assert.equal(boxes()[1].checked, true);
        server.state = 'ok';
        await submit();
        assert.deepEqual(server.named('send_nudge').at(-1).args.userids, [6]);
        assert.equal(seen.toasts.length, 1);
    });

    test(`with the server "${state}" the digest goes back to what is stored`, async() => {
        await open();
        server.state = state;
        choose(select(), 'monthly');
        await settle();
        assert.equal(select().value, 'weekly');
        assert.equal(select().disabled, false);
        assert.equal(seen.alerts[0].message, text(message));
    });
}

test('two requests that fail at the same moment after a new login both go through with the new key', async() => {
    await open();
    const {call} = await load('request');
    const config = stubsOfMoodle('core/config');
    const old = config.sesskey;
    server.answers({
        send_nudge: () => {
            if (config.sesskey === old) {
                throw refusal('invalidsesskey');
            }
            return {done: true};
        },
        'page.php': 'M.cfg = {"sesskey":"fresh","userId":3}',
    });
    const ask = () => call('local_pulseboard_send_nudge', {});
    assert.deepEqual(await Promise.all([ask(), ask()]), [{done: true}, {done: true}]);
});

test('a server that never answers gives the form back', async(t) => {
    await open();
    pick(0);
    t.mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    await submit();
    assert.equal(button().disabled, true);
    t.mock.timers.tick(60000);
    await settle();
    assert.equal(button().disabled, true, 'Many mails take their time');
    t.mock.timers.tick(120000);
    await settle();
    assert.equal(button().disabled, false);
    assert.equal(seen.alerts[0].message, text('error:timeout'));
    assert.deepEqual(seen.pending, []);
});

test('the digest is stored, and a later failure returns to the new choice', async() => {
    await open();
    choose(select(), 'monthly');
    await settle();
    assert.deepEqual(server.named('set_digest')[0].args, {contextid: 30, frequency: 'monthly'});
    assert.equal(seen.toasts[0].message, text('digest_on'));
    server.answers({set_digest: () => refusal('nopermissions', 'You may not do that')});
    choose(select(), 'off');
    await settle();
    assert.equal(select().value, 'monthly');
    assert.equal(seen.exceptions[0].message, 'You may not do that');
});
