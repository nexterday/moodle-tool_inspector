// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Checks a class in pieces and groups the people by cause.
 *
 * @module    tool_inspector/classcheck
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {exception as showException} from 'core/notification';
import {getString} from 'core/str';

const PAGE = 100;
const OPEN = 10;

/** @type {Array} All checked people. */
let rows = [];

/** @type {Map} Number of people shown for each cause. */
const shown = new Map();

/** @type {Number} Number of the latest drawing, so that an older one never replaces it. */
let drawing = 0;

/**
 * Sorts the people into groups with the same cause.
 *
 * @param {String} filter
 * @returns {Array}
 */
const groupRows = filter => {
    const groups = new Map();
    const text = filter.trim().toLocaleLowerCase();
    rows.filter(row => !text || row.name.toLocaleLowerCase().includes(text) || row.cause.toLocaleLowerCase().includes(text))
        .forEach(row => {
            const id = `${row.open}|${row.usable}|${row.cause}`;
            if (!groups.has(id)) {
                groups.set(id, {id, open: row.open, usable: row.usable, cause: row.cause, people: []});
            }
            groups.get(id).people.push(row);
        });
    return [...groups.values()].sort((a, b) => Number(a.usable) - Number(b.usable) || b.people.length - a.people.length);
};

/**
 * Draws the groups.
 *
 * @param {HTMLElement} root
 */
const draw = async(root) => {
    const pending = new Pending('tool_inspector/classcheck:draw');
    const number = ++drawing;
    const fine = await getString('class_fine', 'tool_inspector');
    const groups = groupRows(root.querySelector('#tool_inspector-filter').value);
    const url = new URL(root.dataset.personurl, window.location.href);
    const parts = await Promise.all(groups.map(group => {
        const limit = shown.get(group.id) || PAGE;
        const style = group.open
            ? {icon: 'fa-triangle-exclamation', colour: 'warning'}
            : {icon: 'fa-circle-xmark', colour: 'danger'};
        return Templates.renderForPromise('tool_inspector/classgroup', {
            ...(group.usable ? {icon: 'fa-circle-check', colour: 'success'} : style),
            cause: group.usable ? fine : group.cause,
            count: group.people.length,
            open: !group.usable && group.people.length <= OPEN,
            people: group.people.slice(0, limit).map(row => {
                url.searchParams.set('user', row.userid);
                return {name: row.name, url: url.href};
            }),
            more: Math.max(0, group.people.length - limit),
        });
    }));
    if (number === drawing) {
        const region = root.querySelector('[data-region="groups"]');
        region.replaceChildren();
        parts.forEach(({html, js}, index) => {
            const holder = document.createElement('div');
            holder.dataset.group = groups[index].id;
            region.append(holder);
            Templates.replaceNodeContents(holder, html, js);
        });
    }
    pending.resolve();
};

/**
 * Checks everybody, one piece after the other.
 *
 * @param {HTMLElement} root
 */
const run = async(root) => {
    const pending = new Pending('tool_inspector/classcheck:run');
    const button = root.querySelector('[data-action="tool_inspector-run"]');
    const progress = root.querySelector('[data-region="progress"]');
    const status = root.querySelector('[data-region="status"]');
    const total = Number(root.dataset.count);
    button.disabled = true;
    progress.classList.remove('d-none');
    rows = [];
    shown.clear();
    try {
        let after = 0;
        do {
            const args = {cmid: Number(root.dataset.cmid), after};
            const part = await Ajax.call([{methodname: 'tool_inspector_check_class', args}])[0];
            rows.push(...part.rows);
            after = part.next;
            const percent = Math.min(100, Math.round(rows.length / total * 100));
            progress.setAttribute('aria-valuenow', percent);
            progress.firstElementChild.style.width = `${percent}%`;
        } while (after);
        const cannot = rows.filter(row => !row.usable).length;
        status.textContent = await getString('class_result', 'tool_inspector', {total: rows.length, cannot});
        root.querySelector('[data-region="output"]').classList.remove('d-none');
        await draw(root);
    } catch (error) {
        // Part of a class would look like the whole class.
        rows = [];
        status.textContent = await getString('class_failed', 'tool_inspector');
        showException(error);
    }
    progress.classList.add('d-none');
    button.disabled = false;
    pending.resolve();
};

/**
 * Starts the page.
 */
export const init = () => {
    const root = document.querySelector('.tool_inspector-class');
    if (!root) {
        return;
    }
    root.addEventListener('click', event => {
        if (event.target.closest('[data-action="tool_inspector-run"]')) {
            run(root).catch(showException);
        }
        if (event.target.closest('[data-action="tool_inspector-more"]')) {
            const id = event.target.closest('[data-group]').dataset.group;
            shown.set(id, (shown.get(id) || PAGE) + PAGE * 5);
            draw(root).catch(showException);
        }
    });
    root.addEventListener('input', event => {
        if (event.target.id === 'tool_inspector-filter') {
            draw(root).catch(showException);
        }
    });
};
