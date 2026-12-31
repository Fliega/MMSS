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
 * Grading in the workspace: what the grader types, which learner gets it, and what happens when the server fails.
 *
 * @module     local_gradeflow/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {key, load, modules, page, refusal, seen, server, settle, send, stub, template, text, texts, type} from './kit/moodle.mjs';

const NAMES = ['Lena Müller', '<img src=x onerror=alert(1)>', 'Tobias Schneider & Ko'];

const learner = (userid, more = {}) => ({
    userid, label: NAMES[userid - 11], status: 'submitted', submitted: true, timemodified: 1760000000, files: [], onlinetext: `<p>Work of ${userid}</p>`,
    grade: null, feedback: '', gradetime: 0, criteria: [], notes: [], ...more,
});

const criterion = (id) => ({
    id, description: `Criterion ${id}`, bloom: 'apply', maxscore: 2,
    levels: [0, 1, 2].map((score) => ({id: id * 10 + score, definition: `Level ${score}`, score, selected: false})),
});

const pdf = (name) => ({name, url: `https://moodle.test/pluginfile.php/${name}`, mimetype: 'application/pdf', ispdf: true, isimage: false, size: '1 MB'});

/** Opens the workspace with three learners. "work" changes what the server knows about each. */
const open = async({rubric = false, work = () => ({}), answers = {}, state = 'ok', prefs = {}} = {}) => {
    const config = {cmid: 7, userid: 0, maxgrade: rubric ? 4 : 100, hasrubric: rubric, blind: false, ai: true, canshare: true, sitecomments: false, prefetchmax: 5,
        prefs: {autoadvance: true, aitone: 'warm', prefetchcount: 0, ...prefs}};
    page(template('workspace', {...config, name: 'Essay', config: JSON.stringify(config), tones: []}));
    // The workspace fills in names and numbers itself. Without a value, Moodle returns the text with its placeholders.
    stub('core/str', {getStrings: async(list) => list.map((one) => (one.component === 'core' ? text(one.key, 'core') : texts[one.key]))});
    server.state = state;
    let notes = 0;
    server.answers({
        get_manifest: {students: [11, 12, 13].map((userid) => ({userid, label: NAMES[userid - 11], submitted: true, graded: false})), graded: 0, total: 3},
        get_submission: ({userid}) => learner(userid, {criteria: rubric ? [criterion(1), criterion(2)] : [], ...work(userid)}),
        save_grade: ({userid}) => ({grade: 50, graded: true, gradetime: 1000 + userid, gradedcount: 1, total: 3}),
        list_comments: {comments: []},
        save_note: ({text: written}) => ({id: ++notes, notes: [{id: notes, page: 0, type: 'note', text: written}]}),
        delete_note: {deleted: true},
        save_comment: {id: 5},
        use_comment: {done: true},
        delete_comment: {deleted: true},
        draft_feedback: {text: 'Draft.'},
        save_prefs: (args) => args,
        ...answers,
    });
    await (await load('grader')).init();
    await settle();
};

const region = (name) => document.querySelector(`[data-region="lgf-${name}"]`);
const feedback = () => region('gradeform').querySelector('[name=feedback]');
const grade = () => region('gradeform').querySelector('[name=grade]');
const button = (action) => document.querySelector(`[data-action="lgf-${action}"]`);
const shown = () => document.querySelector('#lgf-subhead').textContent;
const submit = () => send(region('gradeform'), 'submit');
const draft = (userid) => JSON.parse(localStorage.getItem(`local_gradeflow_draft_3_7_${userid}`));

/** An answer of the server that comes when the test says so. */
const held = () => {
    const one = {};
    one.promise = new Promise((resolve, reject) => Object.assign(one, {resolve, reject}));
    return one;
};

test('every module loads', async() => {
    page();
    assert.deepEqual(modules(), ['drafts', 'grader', 'request']);
    await Promise.all(modules().map(load));
});

test('a grade and its feedback go to the open learner, then the next one opens', async() => {
    await open();
    type(grade(), '71,5');
    type(feedback(), 'p<0.05 & n>30 are not explained.');
    submit();
    await settle();
    const [{args}] = server.named('save_grade');
    assert.deepEqual([args.userid, args.grade, args.feedback, args.gradetime], [11, '71,5', 'p<0.05 & n>30 are not explained.', 0]);
    assert.equal(shown(), NAMES[1]);
    assert.equal(document.querySelector('img'), null, 'A name is text and never markup');
    assert.equal(feedback().value, '');
    assert.equal(draft(11), null);
    assert.equal(seen.toasts[0].message, 'Grade for Lena Müller saved.');
});

test('grades that Moodle would not understand are refused in the form', async() => {
    await open();
    for (const wrong of ['0x10', '1e1', '101', '-1', '7.5.2', 'good']) {
        type(grade(), wrong);
        submit();
        await settle();
        assert.equal(grade().getAttribute('aria-invalid'), 'true', wrong);
    }
    assert.equal(server.named('save_grade').length, 0);
});

test('a double click saves once', async() => {
    await open({prefs: {autoadvance: false}});
    type(grade(), '50');
    submit();
    submit();
    key(document.body, 'Enter', {ctrlKey: true});
    await settle();
    assert.equal(server.named('save_grade').length, 1);
    assert.equal(button('save').disabled, false);
});

test('what is typed while the grade is on its way is kept and said to be unsaved', async() => {
    const answer = held();
    await open({answers: {save_grade: () => answer.promise}});
    type(feedback(), 'Good.');
    submit();
    await settle();
    type(feedback(), 'Good. But the sources are missing.');
    answer.resolve({grade: null, graded: true, gradetime: 1011, gradedcount: 1, total: 3});
    await settle();
    assert.equal(shown(), NAMES[0], 'The page stays with this learner');
    assert.equal(feedback().value, 'Good. But the sources are missing.');
    assert.equal(region('saved').textContent, text('savedpartly'));
    assert.deepEqual([draft(11).feedback, draft(11).gradetime], ['Good. But the sources are missing.', 1011]);
});

test('text typed for the first learner after saving survives going on by hand', async() => {
    const answer = held();
    await open({answers: {save_grade: () => answer.promise}});
    type(feedback(), 'Good.');
    submit();
    await settle();
    type(feedback(), 'Good. One more thing.');
    key(document.body, 'j');
    await settle();
    assert.equal(shown(), NAMES[1]);
    answer.resolve({grade: null, graded: true, gradetime: 1011, gradedcount: 1, total: 3});
    await settle();
    key(document.body, 'k');
    await settle();
    assert.equal(feedback().value, 'Good. One more thing.');
});

test('the next learner can be saved while the first grade is still on its way', async() => {
    const answers = {11: held(), 12: held()};
    await open({answers: {save_grade: ({userid}) => answers[userid].promise}, prefs: {autoadvance: false}});
    type(grade(), '10');
    submit();
    key(document.body, 'j');
    await settle();
    type(grade(), '20');
    submit();
    await settle();
    assert.deepEqual(server.named('save_grade').map(({args}) => [args.userid, args.grade]), [[11, '10'], [12, '20']]);
    answers[11].resolve({grade: 10, graded: true, gradetime: 1, gradedcount: 1, total: 3});
    await settle();
    assert.equal(button('save').disabled, true, 'The second grade is still on its way');
    answers[12].resolve({grade: 20, graded: true, gradetime: 2, gradedcount: 2, total: 3});
    await settle();
    assert.equal(button('save').disabled, false);
});

for (const [state, message] of [['refused', 'error:connection'], ['down', 'error:connection'], ['garbage', 'error:connection'], ['loggedout', 'error:session']]) {
    test(`saving with the server "${state}" keeps the page, the text and a draft`, async() => {
        await open();
        type(feedback(), 'Half an hour of work');
        type(region('notetext'), 'Ask about page 3');
        server.state = state;
        submit();
        await settle();
        assert.deepEqual(seen.alerts, [{title: '[error, core]', message: text(message)}]);
        assert.deepEqual([seen.signin, seen.went, seen.exceptions], [[], [], []]);
        assert.equal(feedback().value, 'Half an hour of work');
        assert.equal(region('notetext').value, 'Ask about page 3');
        assert.deepEqual([draft(11).feedback, draft(11).note], ['Half an hour of work', 'Ask about page 3']);
        assert.equal(button('save').disabled, false);
        server.state = 'ok';
        submit();
        await settle();
        assert.equal(server.named('save_grade').at(-1).args.feedback, 'Half an hour of work');
    });
}

test('a server that never answers gives the button back', async(t) => {
    await open();
    type(feedback(), 'Half an hour of work');
    t.mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    submit();
    await settle();
    assert.equal(button('save').disabled, true);
    t.mock.timers.tick(45000);
    await settle();
    assert.equal(seen.alerts[0].message, text('error:timeout'));
    assert.equal(button('save').disabled, false);
    assert.equal(feedback().value, 'Half an hour of work');
    assert.deepEqual(seen.pending, []);
});

test('after a new login in another tab the grade is saved without a reload', async() => {
    await open();
    let first = true;
    server.answers({
        save_grade: () => {
            const old = first;
            first = false;
            return old ? refusal('invalidsesskey') : {grade: 50, graded: true, gradetime: 9, gradedcount: 1, total: 3};
        },
        'page.php': 'M.cfg = {"sesskey":"fresh","userId":3}',
    });
    type(grade(), '50');
    submit();
    await settle();
    assert.equal(server.named('save_grade').length, 2);
    assert.deepEqual(seen.alerts, []);
    assert.equal(shown(), NAMES[1]);
});

test('nothing is saved in the name of the next person at the same computer', async() => {
    await open({answers: {'page.php': 'M.cfg = {"sesskey":"fresh","userId":4}', save_grade: () => refusal('invalidsesskey')}});
    type(grade(), '50');
    submit();
    await settle();
    assert.equal(server.named('save_grade').length, 1);
    assert.equal(seen.alerts[0].message, text('error:session'));
});

test('a grade changed by somebody else is shown as text, and saving again replaces it', async() => {
    await open({answers: {save_grade: ({gradetime}) => (gradetime === 0 ? refusal('error:gradechanged', 'Given by <b>Ann</b>.')
        : {grade: 50, graded: true, gradetime: 99, gradedcount: 1, total: 3})}});
    type(grade(), '50');
    server.answers({get_submission: ({userid}) => learner(userid, {grade: 80, gradetime: 77})});
    submit();
    await settle();
    assert.deepEqual(seen.alerts, [{title: text('notsaved'), message: 'Given by &lt;b&gt;Ann&lt;/b&gt;.'}]);
    assert.equal(grade().value, '50');
    submit();
    await settle();
    assert.equal(server.named('save_grade').at(-1).args.gradetime, 77);
});

test('refusals of Moodle itself are shown with their own words', async() => {
    await open({answers: {save_grade: () => refusal('error:gradelocked', text('error:gradelocked'))}});
    type(grade(), '50');
    submit();
    await settle();
    assert.equal(seen.exceptions[0].message, text('error:gradelocked'));
});

test('Enter in the comment bank adds the snippet and does not save the grade', async() => {
    await open();
    type(region('newsnippet'), 'Name your sources.');
    assert.equal(key(region('newsnippet'), 'Enter'), false, 'The form is not sent');
    key(region('newsnippet'), 'Enter');
    await settle();
    assert.deepEqual(server.named('save_comment').map(({args}) => args.text), ['Name your sources.']);
    assert.equal(region('newsnippet').value, '');
    assert.equal(key(region('search'), 'Enter'), false);
    assert.equal(server.named('save_grade').length, 0);
    assert.equal(shown(), NAMES[0]);
});

test('Enter in a grade field still belongs to the form', async() => {
    await open();
    assert.equal(key(grade(), 'Enter'), true);
});

test('a double click adds one note', async() => {
    await open();
    type(region('notetext'), 'Source missing <b>here</b>');
    button('addnote').click();
    button('addnote').click();
    await settle();
    assert.equal(server.named('save_note').length, 1);
    assert.match(region('notes').textContent, /Source missing <b>here<\/b>/);
    assert.equal(region('notetext').value, '');
    assert.equal(draft(11), null);
});

test('feedback typed while a note is saved is neither lost nor moved to the next learner', async() => {
    const answer = held();
    await open({answers: {save_note: () => answer.promise}});
    type(feedback(), 'First');
    type(region('notetext'), 'Check');
    button('addnote').click();
    await settle();
    type(feedback(), 'First and second');
    answer.resolve({id: 1, notes: [{id: 1, page: 0, type: 'note', text: 'Check'}]});
    await settle();
    assert.equal(feedback().value, 'First and second');

    const late = held();
    server.answers({save_note: () => late.promise});
    type(region('notetext'), 'Again');
    button('addnote').click();
    key(document.body, 'j');
    await settle();
    late.resolve({id: 2, notes: []});
    await settle();
    assert.equal(shown(), NAMES[1]);
    assert.equal(feedback().value, '');
    assert.equal(draft(11).note, '', 'The stored note does not come back as an unsaved one');
});

test('a note that is not added yet stays with its learner', async() => {
    await open();
    type(region('notetext'), 'Talk to Lena');
    key(document.body, 'j');
    await settle();
    assert.equal(region('notetext').value, '');
    key(document.body, 'k');
    await settle();
    assert.equal(region('notetext').value, 'Talk to Lena');
    type(region('notetext'), '');
    assert.equal(draft(11), null, 'Nothing is left to restore');
});

test('saving a grade with an open note stays with the learner', async() => {
    await open();
    type(grade(), '50');
    type(region('notetext'), 'Talk to Lena');
    submit();
    await settle();
    assert.equal(shown(), NAMES[0]);
    assert.equal(region('saved').textContent, text('savedpartly'));
    assert.equal(region('notetext').value, 'Talk to Lena');
});

test('another file of the submission leaves everything that is typed', async() => {
    await open({work: () => ({files: [pdf('a.pdf'), pdf('b.pdf')]})});
    type(feedback(), 'Unsaved');
    type(region('notetext'), 'Note');
    type(region('newsnippet'), 'Snippet');
    document.querySelectorAll('[data-action="lgf-file"]')[1].click();
    await settle();
    assert.match(region('pdf').getAttribute('src'), /b\.pdf/);
    assert.deepEqual([feedback().value, region('notetext').value, region('newsnippet').value], ['Unsaved', 'Note', 'Snippet']);
});

test('a key held down neither fills in all criteria nor walks through the learners', async() => {
    await open({rubric: true});
    key(document.body, '3');
    key(document.body, '3', {repeat: true});
    assert.equal(document.querySelectorAll('input[type=radio]:checked').length, 1);
    key(document.body, '2');
    assert.equal(region('total').textContent, '3 of 4 rubric points');
    key(document.body, 'Enter', {ctrlKey: true});
    await settle();
    assert.deepEqual(JSON.parse(server.named('save_grade')[0].args.levels), {1: 12, 2: 21});
    key(document.body, 'Enter', {ctrlKey: true, repeat: true});
    await settle();
    assert.equal(server.named('save_grade').length, 1);
    assert.equal(document.querySelector('.is-invalid'), null);
});

test('an incomplete rubric is not sent', async() => {
    await open({rubric: true});
    key(document.body, '1');
    submit();
    await settle();
    assert.equal(server.named('save_grade').length, 0);
    assert.equal(document.querySelectorAll('[data-criterion]')[1].getAttribute('aria-invalid'), 'true');
});

test('letters typed into the feedback are no shortcuts', async() => {
    await open();
    key(feedback(), 'j');
    key(feedback(), '1');
    await settle();
    assert.equal(shown(), NAMES[0]);
});

test('quick steps end at the learner who was asked for last', async() => {
    const slow = held();
    await open({answers: {get_submission: async({userid}) => (userid === 12 ? slow.promise : learner(userid))}});
    key(document.body, 'j');
    key(document.body, 'j');
    await settle();
    slow.resolve(learner(12));
    await settle();
    assert.equal(shown(), NAMES[2]);
});

test('a feedback draft that comes late goes to the learner it was written for', async() => {
    const answer = held();
    await open({answers: {draft_feedback: () => answer.promise}});
    type(feedback(), 'My words.');
    button('draft').click();
    await settle();
    key(document.body, 'j');
    await settle();
    button('draft').click();
    await settle();
    assert.equal(region('draftstate').textContent, 'The draft for Lena Müller is still being written. Try again when it is ready.');
    answer.resolve({text: 'Their words.'});
    await settle();
    assert.equal(feedback().value, '');
    key(document.body, 'k');
    await settle();
    assert.equal(feedback().value, 'My words.\n\nTheir words.');
});

test('a slow answer of an older search does not replace the newer one', async() => {
    const old = held();
    await open();
    server.answers({list_comments: ({query}) => (query === 'a' ? old.promise : {comments: [{id: 2, text: 'about', scope: 'personal', hint: '', usage: 0, own: true, source: 'manual'}]})});
    type(region('search'), 'a');
    await new Promise((resolve) => {
        setTimeout(resolve, 300);
    });
    type(region('search'), 'ab');
    await new Promise((resolve) => {
        setTimeout(resolve, 300);
    });
    old.resolve({comments: []});
    await settle();
    assert.match(region('snippets').textContent, /about/);
});

test('a snippet goes to the cursor and is text', async() => {
    await open({answers: {list_comments: {comments: [{id: 2, text: 'p<0.05 & <b>n</b>', scope: 'course', hint: '', usage: 0, own: true, source: 'courseforge'}]}}});
    type(feedback(), 'Start end');
    feedback().selectionStart = feedback().selectionEnd = 5;
    button('insert').click();
    assert.equal(feedback().value, 'Start p<0.05 & <b>n</b> end');
    assert.equal(draft(11).feedback, feedback().value);
});

test('a comment bank that cannot be loaded says so in its place', async() => {
    await open({answers: {list_comments: () => refusal('error:connection')}});
    assert.equal(region('snippets').textContent, text('error:connection'));
    assert.deepEqual([seen.alerts, seen.exceptions], [[], []]);
});

test('a workspace that cannot be loaded says why', async() => {
    await open({state: 'down'});
    assert.equal(region('student').textContent, text('error:connection'));
    assert.equal(region('student').getAttribute('aria-busy'), 'false');
});

test('a draft written before the grade was changed is marked', async() => {
    await open({work: (userid) => (userid === 12 ? {gradetime: 500, feedback: 'New'} : {})});
    localStorage.setItem('local_gradeflow_draft_3_7_12', JSON.stringify({levels: {}, grade: '', feedback: 'Old', time: 1, gradetime: 400}));
    key(document.body, 'j');
    await settle();
    assert.equal(feedback().value, 'Old');
    assert.equal(region('saved').textContent, text('draftoutdated'));
});
