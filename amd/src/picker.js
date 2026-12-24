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
 * Pickers with search for people, courses, activities and permissions.
 *
 * @module    tool_inspector/picker
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Autocomplete from 'core/form-autocomplete';
import Pending from 'core/pending';
import {exception as showException} from 'core/notification';
import {getStrings} from 'core/str';

const FORM = '.tool_inspector-picker';

/**
 * Turns plain text into HTML that shows exactly this text.
 *
 * @param {String} text
 * @returns {String}
 */
const escape = text => {
    const element = document.createElement('span');
    element.textContent = text;
    return element.innerHTML;
};

/**
 * Asks the server for matches. Called by the autocomplete field.
 *
 * @param {String} selector
 * @param {String} query
 * @param {Function} success
 * @param {Function} failure
 */
export const transport = (selector, query, success, failure) => {
    const field = document.querySelector(selector);
    const courseid = Number(field.closest(FORM).dataset.courseid);
    const request = {methodname: 'tool_inspector_search', args: {kind: field.dataset.toolInspectorPicker, query, courseid}};
    Promise.resolve(Ajax.call([request])[0]).then(success).catch(failure);
};

/**
 * Prepares the matches. The field expects HTML, names are plain text.
 *
 * @param {String} selector
 * @param {Array} results
 * @returns {Array}
 */
export const processResults = (selector, results) => results.map(result => ({
    value: result.id,
    label: escape(result.name) + (result.detail
        ? ' <small class="text-body-secondary">' + escape(result.detail) + '</small>' : ''),
}));

/**
 * Starts all pickers of the page.
 */
export const init = async() => {
    const pending = new Pending('tool_inspector/picker');
    try {
        const form = document.querySelector(FORM);
        const [placeholder, nothing] = await getStrings([
            {key: 'search'},
            {key: 'noselection', component: 'form'},
        ]);
        const fields = [...form.querySelectorAll('select[data-tool-inspector-picker]')];
        await Promise.all(fields.map(field => Promise.resolve(Autocomplete.enhance(
            '#' + field.id, false, 'tool_inspector/picker', placeholder, false, true, nothing, true
        ))));
        const course = form.querySelector('[data-tool-inspector-picker="course"]');
        const activity = form.querySelector('[data-tool-inspector-picker="activity"]');
        if (course && activity) {
            // Another course has other activities and people: load the page again for it.
            course.addEventListener('change', () => {
                if (course.value !== form.dataset.courseid && (course.value || form.dataset.courseid !== '0')) {
                    activity.disabled = true;
                    form.submit();
                }
            });
        }
    } catch (error) {
        showException(error);
    }
    pending.resolve();
};
