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
 * Keyboard driven grading workspace.
 *
 * @module     local_gradeflow/grader
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-nested-ternary */

import Templates from 'core/templates';
import ModalEvents from 'core/modal_events';
import ModalSaveCancel from 'core/modal_save_cancel';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getStrings} from 'core/str';
import {draftKey, keep, forget, recover} from 'local_gradeflow/drafts';
import {call, explain, prepare, report} from 'local_gradeflow/request';

const render = (name, context) => Promise.resolve(Templates.renderForPromise(name, context));

/** @var {Number} Upper limit of prefetched PDF bytes kept in memory. */
const PDFCACHEBYTES = 150 * 1024 * 1024;

/** @var {Number} Milliseconds after which a submission loaded ahead is loaded again: the learner may have changed it. */
const MAXAGE = 5 * 60 * 1000;

/** @var {Number} Milliseconds for a feedback draft. The server gives up after five minutes and then says why. */
const DRAFTLIMIT = 330 * 1000;

/** @var {Number} Milliseconds for the grade of a whole team. Moodle writes one member after the other. */
const TEAMLIMIT = 180 * 1000;

/** @var {String[]} Refusals that name people. Their message is text, while the dialogue for errors prints HTML. */
const NAMING = ['error:gradechanged', 'error:teamlocked'];

const STRINGS = [
    'saved', 'savedgrade', 'progresstext', 'draftrestored', 'drafting', 'drafted', 'snippetadded', 'snippetdeleted',
    'noteadded', 'notedeleted', 'prefssaved', 'rubrictotal', 'status_submitted', 'status_draft', 'status_new',
    'status_reopened', 'notetype_note', 'notetype_praise', 'notetype_issue', 'scope_personal', 'scope_course',
    'scope_site', 'graded', 'notsubmitted', 'allgraded', 'draftoutdated', 'draftedother',
    'notsaved', 'savedpartly', 'draftbusy', 'savedteam', 'teamchanged', 'teamreplace', 'teamreplacebutton', 'teamreplacetext',
];

/**
 * Whether two states of the form say the same.
 *
 * @param {Object} a
 * @param {Object} b
 * @returns {Boolean}
 */
const sameState = (a, b) => {
    const flat = (state) => JSON.stringify([Object.entries(state.levels || {}).sort(), state.grade ?? '', state.feedback || '',
        (state.note || '').trim()]);
    // A draft only knows for whom the grade is when that was changed by hand.
    return flat(a) === flat(b) && (a.team ?? b.team) === (b.team ?? a.team);
};

/**
 * Text as HTML, for the parts of Moodle that print HTML.
 *
 * @param {String} text
 * @returns {String}
 */
const escaped = (text) => {
    const safe = document.createElement('div');
    safe.textContent = text;
    return safe.innerHTML;
};

/**
 * Workspace state and behaviour.
 */
class Workspace {
    /**
     * @param {HTMLElement} root
     * @param {Object} str Loaded language strings.
     */
    constructor(root, str) {
        this.root = root;
        this.str = str;
        this.config = JSON.parse(root.dataset.config);
        this.prefs = this.config.prefs;
        this.students = [];
        this.index = -1;
        // Position of the learner who was asked for last, while the page may still show the one before.
        this.wanted = -1;
        // Learners whose grade is on its way, and other actions that must not run twice.
        this.saving = new Set();
        this.busy = new Set();
        this.drafting = null;
        this.cache = new Map();
        this.pdfs = new Map();
        this.pdfbytes = 0;
        this.current = null;
        this.criterion = 0;
        this.searchTimer = null;
        this.searches = 0;
        this.region = (name) => root.querySelector(`[data-region="lgf-${name}"]`);
    }

    /**
     * Load the cohort and open the first student.
     *
     * @returns {Promise}
     */
    async start() {
        this.bindStatic();
        const manifest = await call('local_gradeflow_get_manifest', {cmid: this.config.cmid});
        this.students = manifest.students;
        this.renderCohort();
        this.updateProgress(manifest.graded, manifest.total);
        if (!this.students.length) {
            this.region('student').setAttribute('aria-busy', 'false');
            this.region('student').textContent = this.str.notsubmitted;
            return;
        }
        let start = this.students.findIndex(s => s.userid === this.config.userid);
        if (start < 0) {
            start = this.students.findIndex(s => this.isOpen(s));
        }
        await this.open(Math.max(0, start));
    }

    /**
     * Whether a learner still waits for a grade. Learners who handed in nothing only count when nobody can hand in.
     *
     * @param {Object} s
     * @returns {Boolean}
     */
    isOpen(s) {
        return !s.graded && (s.submitted || !this.students.some(other => other.submitted));
    }

    /**
     * Fill the cohort list.
     */
    renderCohort() {
        const list = this.region('cohort');
        list.innerHTML = '';
        this.students.forEach((s, i) => {
            const li = document.createElement('li');
            li.className = 'list-group-item list-group-item-action d-flex flex-wrap align-items-center gap-1 p-1 ps-2';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-link btn-sm text-start p-0 me-auto lgf-cohortbtn';
            btn.dataset.action = 'lgf-open';
            btn.dataset.index = i;
            btn.textContent = s.label;
            const state = document.createElement('span');
            let badge = 'text-bg-light border';
            if (s.graded) {
                badge = 'text-bg-success';
            } else if (s.submitted) {
                badge = 'text-bg-warning';
            }
            state.className = 'badge ' + badge;
            state.textContent = s.graded ? this.str.graded : (s.submitted ? this.str.status_submitted : this.str.notsubmitted);
            li.append(btn, state);
            list.append(li);
        });
    }

    /**
     * Show the graded count.
     *
     * @param {Number} graded
     * @param {Number} total
     */
    updateProgress(graded, total) {
        const pct = total ? Math.round(graded / total * 100) : 0;
        const bar = this.region('bar');
        bar.setAttribute('aria-valuenow', pct);
        bar.querySelector('.progress-bar').style.width = pct + '%';
        this.region('progress').textContent = this.str.progresstext
            .replace('{$a->graded}', graded).replace('{$a->total}', total);
    }

    /**
     * Load a student, from the prefetch cache when possible.
     *
     * @param {Number} userid
     * @returns {Promise<Object>}
     */
    fetch(userid) {
        const entry = this.cache.get(userid);
        if (!entry || Date.now() - entry.time > MAXAGE) {
            const promise = call('local_gradeflow_get_submission', {cmid: this.config.cmid, userid})
                .catch(e => {
                    this.cache.delete(userid);
                    throw e;
                });
            this.cache.set(userid, {promise, time: Date.now()});
        }
        return this.cache.get(userid).promise;
    }

    /**
     * Open the student at a position of the cohort.
     *
     * @param {Number} index
     * @returns {Promise}
     */
    async open(index) {
        if (index < 0 || index >= this.students.length) {
            return;
        }
        const pending = new Pending('local_gradeflow/open');
        const panel = this.region('student');
        panel.setAttribute('aria-busy', 'true');
        this.wanted = index;
        try {
            const data = await this.fetch(this.students[index].userid);
            const {html, js} = await render('local_gradeflow/student', this.context(data, 0));
            if (this.wanted !== index) {
                // The grader went on to somebody else while this one was loading.
                return;
            }
            // A snippet belongs to the comment bank and not to a learner, so it stays while the grader moves on.
            const snippet = this.region('newsnippet')?.value ?? '';
            this.index = index;
            this.current = data;
            await Templates.replaceNodeContents(panel, html, js);
            this.criterion = 0;
            this.region('newsnippet').value = snippet;
            data.stored = this.formState();
            this.saveButton().disabled = this.saving.has(data.userid);
            this.restoreDraft();
            this.updateTotal();
            this.highlightCohort();
            this.loadSnippets('');
            this.prefetch();
            const url = new URL(window.location.href);
            url.searchParams.set('userid', data.userid);
            window.history.replaceState(null, '', url);
        } catch (e) {
            if (this.wanted === index) {
                this.wanted = this.index;
            }
            report(e);
        } finally {
            panel.setAttribute('aria-busy', 'false');
            pending.resolve();
        }
    }

    /**
     * Template context for the student panel.
     *
     * @param {Object} data Web service result.
     * @param {Number} fileindex File shown in the viewer.
     * @returns {Object}
     */
    context(data, fileindex) {
        const files = data.files.map((f, i) => ({...f, index: i, active: i === fileindex}));
        const file = files[fileindex];
        return {
            ...data,
            statuslabel: this.str['status_' + data.status] || data.status,
            modified: data.timemodified ? new Date(data.timemodified * 1000).toLocaleString() : '',
            files,
            hasfiles: files.length > 0,
            viewerpdf: file && file.ispdf ? this.pdfUrl(file.url) : null,
            viewerimage: file && file.isimage ? file.url : null,
            viewerdownload: file && !file.ispdf && !file.isimage ? file.url : null,
            empty: !files.length && !data.onlinetext,
            hasrubric: this.config.hasrubric,
            criteria: data.criteria.map((c, i) => ({...c, index: i, levels: c.levels.map((l, j) => ({...l, key: j + 1}))})),
            grade: data.grade === null ? '' : data.grade,
            maxgrade: this.config.maxgrade,
            hasgrade: !this.config.hasrubric && this.config.maxgrade > 0,
            ai: this.config.ai,
            canshare: this.config.canshare,
            sitecomments: this.config.sitecomments,
            notes: data.notes.map(n => ({...n, typelabel: this.str['notetype_' + n.type]})),
            hasnotes: data.notes.length > 0,
            team: this.teamContext(data.team),
            notetypes: ['note', 'praise', 'issue'].map(t => ({value: t, label: this.str['notetype_' + t]})),
        };
    }

    /**
     * Template context for the choice between the whole team and one person.
     *
     * @param {Object|undefined} team
     * @returns {Object|null}
     */
    teamContext(team) {
        return team ? {
            ...team,
            size: team.members.length + team.hidden,
            others: team.members.filter(m => m.different).map(m => `${m.label} (${m.grade})`).join(', '),
        } : null;
    }

    /**
     * Mark the open student in the cohort list.
     */
    highlightCohort() {
        this.region('cohort').querySelectorAll('.list-group-item').forEach((li, i) => {
            li.classList.toggle('active', i === this.index);
            li.querySelector('button').setAttribute('aria-current', i === this.index ? 'true' : 'false');
        });
    }

    /**
     * Load the next students in the background.
     */
    prefetch() {
        const count = Math.min(this.prefs.prefetchcount, this.config.prefetchmax);
        for (let i = 1; i <= count; i++) {
            const s = this.students[this.index + i];
            if (s) {
                this.fetch(s.userid)
                    .then(data => Promise.all(data.files.filter(f => f.ispdf).map(f => this.prefetchPdf(f.url))))
                    .catch(() => null);
            }
        }
    }

    /**
     * Download a PDF in the background and keep it as an object URL, so the viewer opens it without
     * a round trip. The oldest files are dropped when the cache passes its size limit.
     *
     * @param {String} url pluginfile URL.
     * @returns {Promise}
     */
    async prefetchPdf(url) {
        if (this.pdfs.has(url) || !window.fetch || !window.URL || !URL.createObjectURL) {
            return;
        }
        this.pdfs.set(url, null);
        try {
            const response = await fetch(url, {credentials: 'same-origin'});
            if (!response.ok) {
                this.pdfs.delete(url);
                return;
            }
            const blob = await response.blob();
            if (blob.size > PDFCACHEBYTES / 4) {
                this.pdfs.delete(url);
                return;
            }
            this.pdfs.set(url, {objecturl: URL.createObjectURL(blob), size: blob.size});
            this.pdfbytes += blob.size;
            for (const [key, entry] of this.pdfs) {
                if (this.pdfbytes <= PDFCACHEBYTES) {
                    break;
                }
                if (entry && key !== url) {
                    URL.revokeObjectURL(entry.objecturl);
                    this.pdfbytes -= entry.size;
                    this.pdfs.delete(key);
                }
            }
        } catch (e) {
            // Prefetching is an optimisation; the viewer falls back to the normal URL.
            this.pdfs.delete(url);
        }
    }

    /**
     * URL for the viewer: the prefetched copy when there is one.
     *
     * @param {String} url
     * @returns {String}
     */
    pdfUrl(url) {
        const entry = this.pdfs.get(url);
        return entry ? entry.objecturl : url;
    }

    /**
     * @param {Number} userid
     * @returns {String} localStorage key of a student.
     */
    draftKey(userid) {
        return draftKey(this.config.cmid, userid);
    }

    /**
     * Collect the form state.
     *
     * @returns {{levels: Object, grade: String, feedback: String, note: String, team: String|undefined}}
     */
    formState() {
        const form = this.region('gradeform');
        const levels = {};
        form.querySelectorAll('[data-criterion] input:checked').forEach(r => {
            levels[r.closest('[data-criterion]').dataset.criterion] = parseInt(r.value, 10);
        });
        const grade = form.querySelector('[name=grade]');
        return {levels, grade: grade ? grade.value : '', feedback: form.querySelector('[name=feedback]').value,
            note: this.region('notetext').value, team: form.querySelector('[name=team]:checked')?.value};
    }

    /**
     * @returns {HTMLButtonElement} Button that saves the grade of the open learner.
     */
    saveButton() {
        return this.region('gradeform').querySelector('[data-action="lgf-save"]');
    }

    /**
     * Run an action once, however often it is asked for while it is still running.
     *
     * @param {String} name
     * @param {Function} action
     * @returns {Promise}
     */
    async once(name, action) {
        if (this.busy.has(name)) {
            return;
        }
        this.busy.add(name);
        const pending = new Pending('local_gradeflow/' + name);
        try {
            await action();
        } catch (e) {
            report(e);
        } finally {
            this.busy.delete(name);
            pending.resolve();
        }
    }

    /**
     * Keep unsaved work in the browser so a reload or a slip of J/K loses nothing.
     *
     * @param {Object} student The learner the work belongs to.
     * @param {Object} state Form state.
     */
    storeDraft(student = this.current, state = this.formState()) {
        if (sameState(state, student.stored)) {
            this.clearDraft(student.userid);
            return;
        }
        try {
            const draft = JSON.stringify({
                levels: state.levels, grade: state.grade, feedback: state.feedback, note: state.note,
                team: state.team === student.stored.team ? undefined : state.team,
                time: Date.now(),
                gradetime: student.gradetime,
            });
            keep(this.draftKey(student.userid), draft);
            window.localStorage.setItem(this.draftKey(student.userid), draft);
        } catch (e) {
            // Private windows refuse writes; drafts are a convenience only.
        }
    }

    /**
     * Unsaved work of a student in this browser.
     *
     * @param {Number} userid
     * @returns {Object|null}
     */
    readDraft(userid) {
        try {
            return JSON.parse(window.localStorage.getItem(this.draftKey(userid)) || 'null');
        } catch (e) {
            return null;
        }
    }

    /**
     * Restore unsaved work, and say so when the grade was changed since then.
     */
    restoreDraft() {
        const draft = this.readDraft(this.current.userid);
        if (!draft) {
            return;
        }
        const form = this.region('gradeform');
        Object.entries(draft.levels || {}).forEach(([crit, level]) => {
            const input = form.querySelector(`[data-criterion="${crit}"] input[value="${level}"]`);
            if (input) {
                input.checked = true;
            }
        });
        const grade = form.querySelector('[name=grade]');
        if (grade && draft.grade !== undefined) {
            grade.value = draft.grade;
        }
        form.querySelector('[name=feedback]').value = draft.feedback || '';
        this.chooseTeam(draft.team);
        this.region('notetext').value = draft.note || '';
        const outdated = draft.gradetime === undefined ? draft.time / 1000 < this.current.gradetime
            : draft.gradetime !== this.current.gradetime;
        this.region('saved').textContent = outdated ? this.str.draftoutdated : this.str.draftrestored;
    }

    /**
     * Choose for whom the grade is, unless that is not possible for this team.
     *
     * @param {String|undefined} choice
     */
    chooseTeam(choice) {
        const input = [...this.region('team').querySelectorAll('input')].find(i => i.value === choice);
        if (input && !input.disabled) {
            input.checked = true;
        }
    }

    /**
     * Show the members of the team as they are now. What the grader has chosen stays.
     *
     * @param {Object} student
     * @param {Object|undefined} team
     */
    async refreshTeam(student, team) {
        student.team = team;
        if (this.current !== student) {
            return;
        }
        const {html, js} = await render('local_gradeflow/student', this.context(student, 0));
        if (this.current !== student) {
            return;
        }
        const {team: choice} = this.formState();
        this.replacePart('[data-region="lgf-team"]', html, js);
        this.chooseTeam(choice);
    }

    /**
     * Discard the browser draft of a student.
     *
     * @param {Number} userid
     */
    clearDraft(userid) {
        forget(this.draftKey(userid));
        try {
            window.localStorage.removeItem(this.draftKey(userid));
        } catch (e) {
            // Nothing stored.
        }
    }

    /**
     * Show the rubric points of the current selection.
     */
    updateTotal() {
        const total = this.region('total');
        if (!total || !this.current) {
            return;
        }
        const state = this.formState();
        let points = 0;
        let max = 0;
        this.current.criteria.forEach(c => {
            max += c.maxscore;
            const level = c.levels.find(l => l.id === state.levels[c.id]);
            points += level ? level.score : 0;
        });
        total.textContent = this.str.rubrictotal.replace('{$a->points}', points).replace('{$a->max}', max);
    }

    /**
     * Mark what is missing or wrong in the form.
     *
     * @returns {Boolean} Whether the form can be sent.
     */
    validate() {
        const form = this.region('gradeform');
        let valid = true;
        form.querySelectorAll('[data-criterion]').forEach(fs => {
            const missing = !fs.querySelector('input:checked');
            fs.classList.toggle('is-invalid', missing);
            fs.setAttribute('aria-invalid', missing ? 'true' : 'false');
            if (missing && valid) {
                fs.focus();
                valid = false;
            }
        });
        const grade = form.querySelector('[name=grade]');
        if (grade) {
            const value = grade.value.trim().replace(',', '.');
            const bad = value !== '' && (!/^(\d+\.?\d*|\.\d+)$/.test(value) || Number(value) > this.config.maxgrade);
            grade.classList.toggle('is-invalid', bad);
            grade.setAttribute('aria-invalid', bad ? 'true' : 'false');
            if (bad && valid) {
                grade.focus();
                valid = false;
            }
        }
        return valid;
    }

    /**
     * Validate and save, then move on when the grader wants that.
     *
     * @returns {Promise}
     */
    async save() {
        const valid = this.validate();
        const state = this.formState();
        // The grader may open somebody else before the answer comes.
        const student = this.current;
        const index = this.index;
        if (!valid || this.saving.has(student.userid)) {
            return;
        }
        const members = student.team ? student.team.members.map(m => m.userid) : [student.userid];
        const targets = state.team === 'whole' ? members : [student.userid];
        const held = targets.filter(userid => !this.saving.has(userid));
        held.forEach(userid => this.saving.add(userid));
        // A question to the grader ends this one and starts another.
        const waiting = {pending: new Pending('local_gradeflow/save')};
        this.saveButton().disabled = true;
        this.storeDraft(student, state);
        try {
            const result = await this.send(student, state, members, waiting);
            // What the page keeps about the others is old in any case: it compares them with this learner.
            members.forEach(userid => this.cache.delete(userid));
            if (result.refused) {
                await this.showRefused(student, result);
                return;
            }
            // Whatever was typed while the grade was on its way is newer than what was saved.
            const newest = this.current === student ? this.formState() : this.readDraft(student.userid) ?? state;
            const complete = sameState(newest, {...state, note: ''});
            student.gradetime = result.gradetime;
            student.stored = {...state, note: ''};
            this.storeDraft(student, newest);
            this.students.filter(s => targets.includes(s.userid)).forEach(s => {
                s.graded = result.graded;
            });
            this.renderCohort();
            this.highlightCohort();
            this.updateProgress(result.gradedcount, result.total);
            // A toast prints HTML, and the name of the learner is text.
            addToast(state.team === 'whole' ? this.str.savedteam.replace('{$a}', targets.length)
                : escaped(this.str.savedgrade.replace('{$a}', () => student.label)));
            await this.refreshTeam(student, result.team);
            if (this.wanted !== index) {
                if (this.wanted === this.index && targets.includes(this.current.userid)) {
                    // The grader went on to another member, who has got the grade as well by now. Unsaved entries come back.
                    await this.open(this.index);
                }
                return;
            }
            this.region('saved').textContent = complete ? this.str.saved : this.str.savedpartly;
            if (complete && this.prefs.autoadvance) {
                const next = this.students.findIndex((s, i) => i > index && this.isOpen(s));
                if (next >= 0) {
                    await this.open(next);
                } else if (!this.students.some(s => this.isOpen(s))) {
                    addToast(this.str.allgraded);
                }
            }
        } catch (e) {
            if (NAMING.includes(e.errorcode)) {
                // Saving again replaces the other grade, now that the grader knows about it.
                members.forEach(userid => this.cache.delete(userid));
                const fresh = await this.fetch(student.userid).catch(() => student);
                await this.showRefused(student, fresh, escaped(e.message));
            } else {
                report(e);
            }
        } finally {
            held.forEach(userid => this.saving.delete(userid));
            this.saveButton().disabled = this.saving.has(this.current.userid);
            waiting.pending.resolve();
        }
    }

    /**
     * Say that nothing was saved, and show the team as it is now.
     *
     * @param {Object} student
     * @param {Object} latest What the server knows: gradetime and team, and why it refused.
     * @param {String} message HTML.
     */
    async showRefused(student, latest, message = latest.refused === 'changed' ? this.str.teamchanged : '') {
        student.gradetime = latest.gradetime;
        await this.refreshTeam(student, latest.team);
        if (message) {
            Notification.alert(this.str.notsaved, message);
        } else if (this.current === student) {
            this.region('saved').textContent = this.str.notsaved;
        }
    }

    /**
     * Send the grade. When members of the team have another grade, ask once more with their names.
     *
     * @param {Object} student
     * @param {Object} state Form state.
     * @param {Number[]} members The team as the page shows it.
     * @param {{pending: Pending}} waiting What the page waits for. While a question is open, it waits for the grader.
     * @returns {Promise<Object>} The last answer of the server. "refused" tells that nothing was saved.
     */
    async send(student, state, members, waiting) {
        const whole = state.team === 'whole';
        const request = {
            cmid: this.config.cmid,
            userid: student.userid,
            grade: state.grade,
            levels: JSON.stringify(state.levels),
            feedback: state.feedback,
            gradetime: student.gradetime,
            ...(whole ? {wholeteam: true, members} : {}),
        };
        const agreed = new Map();
        for (;;) {
            if (agreed.size) {
                request.replace = [...agreed].map(([userid, token]) => ({userid, token}));
            }
            const result = await (whole ? call('local_gradeflow_save_grade', request, TEAMLIMIT)
                : call('local_gradeflow_save_grade', request));
            // Somebody else can change a grade while the question is open. Then it is asked again.
            if (result.refused !== 'different' || !await this.mayReplace(result.conflicts, waiting)) {
                return result;
            }
            result.conflicts.forEach(c => agreed.set(c.userid, c.token));
        }
    }

    /**
     * Ask whether the grades of other members may be replaced.
     *
     * @param {Object[]} conflicts
     * @param {{pending: Pending}} waiting
     * @returns {Promise<Boolean>}
     */
    async mayReplace(conflicts, waiting) {
        const list = conflicts.map(c => `<li>${escaped(`${c.label}: ${c.grade}`)}</li>`).join('');
        const modal = await ModalSaveCancel.create({
            title: this.str.teamreplace,
            body: `<p>${this.str.teamreplacetext}</p><ul>${list}</ul>`,
            buttons: {save: this.str.teamreplacebutton},
            removeOnClose: true,
        });
        // The helpers of core/notification hear only the button "Cancel". Escape and the cross are an answer too.
        const answer = new Promise(resolve => {
            modal.getRoot().on(ModalEvents.save, () => resolve(true));
            modal.getRoot().on(ModalEvents.hidden, () => resolve(false));
        });
        await modal.show();
        waiting.pending.resolve();
        const agreed = await answer;
        waiting.pending = new Pending('local_gradeflow/save');
        return agreed;
    }

    /**
     * Fill the comment bank list.
     *
     * @param {String} query
     * @returns {Promise}
     */
    async loadSnippets(query) {
        const search = ++this.searches;
        try {
            const result = await call('local_gradeflow_list_comments', {cmid: this.config.cmid, query});
            const comments = result.comments.map(c => ({...c, scopelabel: this.str['scope_' + c.scope],
                fromcourseforge: c.source === 'courseforge'}));
            const {html, js} = await render('local_gradeflow/snippets', {comments, hascomments: comments.length > 0});
            // Answers can overtake each other. Only the last search counts.
            if (search === this.searches) {
                await Templates.replaceNodeContents(this.region('snippets'), html, js);
            }
        } catch (e) {
            // The comment bank is only an aid, so its message stays in its own place.
            this.region('snippets').textContent = explain(e);
        }
    }

    /**
     * Insert a snippet at the cursor of the feedback field.
     *
     * @param {HTMLElement} button
     */
    insertSnippet(button) {
        const field = this.region('gradeform').querySelector('[name=feedback]');
        const text = button.dataset.text;
        const start = field.selectionStart ?? field.value.length;
        const end = field.selectionEnd ?? field.value.length;
        const before = field.value.slice(0, start);
        const sep = before && !/\s$/.test(before) ? ' ' : '';
        field.value = before + sep + text + field.value.slice(end);
        field.focus();
        field.selectionStart = field.selectionEnd = start + sep.length + text.length;
        this.storeDraft();
        call('local_gradeflow_use_comment', {cmid: this.config.cmid, id: parseInt(button.dataset.id, 10)}).catch(() => null);
    }

    /**
     * Ask the AI subsystem for a feedback draft.
     *
     * @returns {Promise}
     */
    async draft() {
        // An answer can take minutes. It must reach the learner it was written for.
        const student = this.current;
        if (this.drafting) {
            this.region('draftstate').textContent = this.str.draftbusy.replace('{$a}', () => this.drafting.label);
            return;
        }
        this.drafting = student;
        const pending = new Pending('local_gradeflow/draft');
        const state = this.formState();
        const out = this.region('draftstate');
        out.textContent = this.str.drafting;
        const notes = this.current.notes.map(n => n.text).join('\n');
        try {
            const result = await call('local_gradeflow_draft_feedback', {
                cmid: this.config.cmid, userid: this.current.userid, levels: JSON.stringify(state.levels), notes,
                snippets: JSON.stringify([]),
            }, DRAFTLIMIT);
            const join = (text) => (text.trim() ? text.trim() + '\n\n' + result.text : result.text);
            if (this.current.userid === student.userid) {
                const field = this.region('gradeform').querySelector('[name=feedback]');
                field.value = join(field.value);
                this.region('draftstate').textContent = this.str.drafted;
                this.storeDraft();
            } else {
                const kept = this.readDraft(student.userid) || state;
                this.storeDraft(student, {...kept, feedback: join(kept.feedback || '')});
                addToast(escaped(this.str.draftedother.replace('{$a}', () => student.label)));
            }
        } catch (e) {
            this.region('draftstate').textContent = '';
            report(e);
        } finally {
            this.drafting = null;
            pending.resolve();
        }
    }

    /**
     * Re-render the notes list after a change.
     *
     * @param {Object} student The learner the notes belong to.
     * @param {Array} notes
     */
    async refreshNotes(student, notes) {
        student.notes = notes;
        if (this.current.userid !== student.userid) {
            this.cache.delete(student.userid);
            return;
        }
        this.current.notes = notes;
        const fileindex = Math.max(0, [...this.root.querySelectorAll('[data-action="lgf-file"]')]
            .findIndex(b => b.getAttribute('aria-pressed') === 'true'));
        const {html, js} = await render('local_gradeflow/student', this.context(this.current, fileindex));
        if (this.current.userid !== student.userid) {
            return;
        }
        this.replacePart('[data-region="lgf-notes"]', html, js);
    }

    /**
     * Replace one part of the panel. Everything else stays, also what is being typed at this moment.
     *
     * @param {String} selector
     * @param {String} html The whole panel.
     * @param {String} js
     */
    replacePart(selector, html, js) {
        const tmp = document.createElement('div');
        tmp.innerHTML = html;
        Templates.replaceNode(this.root.querySelector(selector), tmp.querySelector(selector).outerHTML, js);
    }

    /**
     * Take a note out of the unsaved work once it is stored, unless something else was typed since then.
     *
     * @param {Object} student
     * @param {String} text
     */
    noteStored(student, text) {
        if (this.current.userid === student.userid) {
            const input = this.region('notetext');
            if (input.value.trim() === text) {
                input.value = '';
            }
            this.storeDraft();
            return;
        }
        const draft = this.readDraft(student.userid);
        if (draft && (draft.note || '').trim() === text) {
            this.storeDraft(student, {...draft, note: ''});
        }
    }

    /**
     * Add a note.
     *
     * @returns {Promise}
     */
    async addNote() {
        const input = this.region('notetext');
        const text = input.value.trim();
        if (!text) {
            input.focus();
            return;
        }
        const student = this.current;
        const pageinput = this.region('page');
        const page = pageinput ? parseInt(pageinput.value, 10) || 0 : 0;
        await this.once('addnote', async() => {
            const result = await call('local_gradeflow_save_note', {cmid: this.config.cmid, userid: student.userid,
                page, type: this.region('notetype').value, text});
            this.noteStored(student, text);
            await this.refreshNotes(student, result.notes);
            addToast(this.str.noteadded);
        });
    }

    /**
     * Select a level of the active criterion by its number.
     *
     * @param {Number} key 1 based.
     */
    selectLevel(key) {
        const fieldsets = this.root.querySelectorAll('[data-criterion]');
        const fs = fieldsets[this.criterion];
        if (!fs) {
            return;
        }
        const input = fs.querySelector(`input[data-key="${key}"]`);
        if (input) {
            input.checked = true;
            fs.classList.remove('is-invalid');
            this.updateTotal();
            this.storeDraft();
            if (this.criterion < fieldsets.length - 1) {
                this.moveCriterion(1);
            }
        }
    }

    /**
     * Move the active criterion.
     *
     * @param {Number} delta
     */
    moveCriterion(delta) {
        const fieldsets = [...this.root.querySelectorAll('[data-criterion]')];
        if (!fieldsets.length) {
            return;
        }
        this.criterion = Math.max(0, Math.min(fieldsets.length - 1, this.criterion + delta));
        fieldsets.forEach((fs, i) => fs.classList.toggle('lgf-active', i === this.criterion));
        fieldsets[this.criterion].focus();
    }

    /**
     * Event handlers that live for the whole page.
     */
    bindStatic() {
        this.root.addEventListener('click', (e) => {
            const target = e.target.closest('[data-action]');
            if (!target) {
                return;
            }
            const action = target.dataset.action;
            if (action === 'lgf-toggle') {
                // Plain toggle instead of the Bootstrap collapse plugin, whose data attributes differ between 4.5 and 5.x.
                const panel = document.getElementById(target.getAttribute('aria-controls'));
                const open = !panel.classList.contains('show');
                panel.classList.toggle('show', open);
                target.setAttribute('aria-expanded', open ? 'true' : 'false');
            } else if (action === 'lgf-open') {
                this.open(parseInt(target.dataset.index, 10));
            } else if (action === 'lgf-next') {
                this.open(this.wanted + 1);
            } else if (action === 'lgf-prev') {
                this.open(this.wanted - 1);
            } else if (action === 'lgf-file') {
                this.switchFile(parseInt(target.dataset.index, 10));
            } else if (action === 'lgf-insert') {
                this.insertSnippet(target);
            } else if (action === 'lgf-draft') {
                this.draft();
            } else if (action === 'lgf-addnote') {
                this.addNote();
            } else if (action === 'lgf-delnote') {
                this.deleteNote(parseInt(target.dataset.id, 10));
            } else if (action === 'lgf-addsnippet') {
                this.addSnippet();
            } else if (action === 'lgf-delsnippet') {
                this.deleteSnippet(parseInt(target.dataset.id, 10));
            }
        });
        this.root.addEventListener('submit', (e) => {
            e.preventDefault();
            if (e.target.dataset.region === 'lgf-gradeform') {
                this.save();
            } else if (e.target.dataset.region === 'lgf-prefs') {
                this.savePrefs(e.target);
            }
        });
        this.root.addEventListener('change', (e) => {
            if (e.target.closest('[data-region="lgf-gradeform"]')) {
                const fs = e.target.closest('[data-criterion]');
                if (fs) {
                    fs.classList.remove('is-invalid');
                    this.criterion = parseInt(fs.dataset.index, 10);
                }
                this.updateTotal();
                this.storeDraft();
            } else if (e.target.dataset.region === 'lgf-page') {
                const frame = this.region('pdf');
                if (frame) {
                    frame.src = frame.src.split('#')[0] + '#page=' + (parseInt(e.target.value, 10) || 1);
                }
            }
        });
        this.root.addEventListener('input', (e) => {
            if (e.target.name === 'feedback' || e.target.name === 'grade' || e.target.dataset.region === 'lgf-notetext') {
                this.storeDraft();
            } else if (e.target.dataset.region === 'lgf-search') {
                clearTimeout(this.searchTimer);
                this.searchTimer = setTimeout(() => this.loadSnippets(e.target.value.trim()), 250);
            }
        });
        document.addEventListener('keydown', (e) => this.keydown(e));
    }

    /**
     * Keyboard shortcuts. Typing in a field only reacts to Ctrl/Cmd+Enter, Enter and Escape.
     *
     * @param {KeyboardEvent} e
     */
    keydown(e) {
        if (!this.current || e.target.closest('[role=dialog]')) {
            // A question about this learner is open.
            return;
        }
        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
            e.preventDefault();
            if (!e.repeat) {
                // A key held down would save one learner after the other.
                this.save();
            }
            return;
        }
        if (e.target.closest('input:not([type=radio]), textarea, select, [contenteditable]')) {
            if (e.key === 'Escape') {
                e.target.blur();
            } else if (e.key === 'Enter' && !e.isComposing && this.enter(e.target)) {
                e.preventDefault();
            }
            return;
        }
        if (!e.altKey && !e.ctrlKey && !e.metaKey && this.shortcut(e.key, e.repeat)) {
            e.preventDefault();
        }
    }

    /**
     * Run the action of a single key.
     *
     * @param {String} name Name of the key.
     * @param {Boolean} held Whether the key is held down.
     * @returns {Boolean} Whether the key has an action.
     */
    shortcut(name, held) {
        const actions = {
            'j': () => this.open(this.wanted + 1),
            'k': () => this.open(this.wanted - 1),
            ']': () => this.moveCriterion(1),
            '[': () => this.moveCriterion(-1),
            '/': () => {
                this.region('bank').open = true;
                this.region('search').focus();
            },
        };
        const lower = name.toLowerCase();
        if (Object.hasOwn(actions, lower)) {
            actions[lower]();
            return true;
        }
        if (!/^[1-9]$/.test(name) || !this.config.hasrubric) {
            return false;
        }
        if (!held) {
            // A key held down would fill in all criteria that follow.
            this.selectLevel(parseInt(name, 10));
        }
        return true;
    }

    /**
     * Enter in a small field does what the button beside it does. Otherwise it would send the form around it, which saves the
     * grade and opens the next learner.
     *
     * @param {HTMLElement} field
     * @returns {Boolean} Whether the key was used.
     */
    enter(field) {
        const actions = {
            'lgf-newsnippet': () => this.addSnippet(),
            'lgf-notetext': () => this.addNote(),
            'lgf-search': () => null,
        };
        const action = actions[field.dataset?.region];
        if (action) {
            action();
        }
        return Boolean(action);
    }

    /**
     * Show another file of the submission.
     *
     * @param {Number} index
     */
    async switchFile(index) {
        const student = this.current;
        const {html, js} = await render('local_gradeflow/student', this.context(student, index));
        if (this.current !== student) {
            return;
        }
        this.replacePart('.lgf-viewer', html, js);
        this.root.querySelector('[data-action="lgf-file"][aria-pressed="true"]').focus();
    }

    /**
     * Delete a note.
     *
     * @param {Number} id
     */
    async deleteNote(id) {
        const student = this.current;
        await this.once('deletenote', async() => {
            await call('local_gradeflow_delete_note', {cmid: this.config.cmid, id});
            await this.refreshNotes(student, student.notes.filter(n => n.id !== id));
            addToast(this.str.notedeleted);
        });
    }

    /**
     * Add a snippet to the comment bank.
     */
    async addSnippet() {
        const input = this.region('newsnippet');
        const text = input.value.trim();
        if (!text) {
            input.focus();
            return;
        }
        await this.once('addsnippet', async() => {
            await call('local_gradeflow_save_comment', {cmid: this.config.cmid, text, scope: this.region('scope').value, hint: ''});
            // The grader may have gone on to the next learner, which brings a new field with the same text.
            const field = this.region('newsnippet');
            if (field.value.trim() === text) {
                field.value = '';
            }
            await this.loadSnippets(this.region('search').value.trim());
            addToast(this.str.snippetadded);
        });
    }

    /**
     * Delete a snippet.
     *
     * @param {Number} id
     */
    async deleteSnippet(id) {
        await this.once('deletesnippet', async() => {
            await call('local_gradeflow_delete_comment', {cmid: this.config.cmid, id});
            await this.loadSnippets(this.region('search').value.trim());
            addToast(this.str.snippetdeleted);
        });
    }

    /**
     * Save the preferences form.
     *
     * @param {HTMLFormElement} form
     */
    async savePrefs(form) {
        await this.once('prefs', async() => {
            this.prefs = await call('local_gradeflow_save_prefs', {
                autoadvance: form.querySelector('[name=autoadvance]').checked,
                aitone: form.querySelector('[name=aitone]').value,
                prefetchcount: parseInt(form.querySelector('[name=prefetchcount]').value, 10) || 0,
            });
            form.querySelector('[name=prefetchcount]').value = this.prefs.prefetchcount;
            addToast(this.str.prefssaved);
        });
    }
}

/**
 * Start the workspace on the page.
 *
 * @returns {Promise}
 */
export const init = async() => {
    const root = document.querySelector('[data-region="lgf-workspace"]');
    if (!root) {
        return;
    }
    const pending = new Pending('local_gradeflow/init');
    try {
        const values = await getStrings(STRINGS.map(key => ({key, component: 'local_gradeflow'})));
        const str = {};
        STRINGS.forEach((key, i) => {
            str[key] = values[i];
        });
        // A browser that never answers does not hold up the page.
        await Promise.race([recover(), new Promise(resolve => window.setTimeout(resolve, 2000))]);
        await prepare();
        await new Workspace(root, str).start();
    } catch (e) {
        const panel = root.querySelector('[data-region="lgf-student"]');
        panel.textContent = explain(e);
        panel.setAttribute('aria-busy', 'false');
        report(e);
    } finally {
        pending.resolve();
    }
};
