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
 * Web service calls of the Academic Toolkit.
 *
 * @module     qbank_academictoolkit/repository
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {request} from './request';

export const setBankPurpose = (contextid, purpose) => request('qbank_academictoolkit_set_bank_purpose', {contextid, purpose});
export const getXray = (questionid) => request('qbank_academictoolkit_get_xray', {questionid});
export const getLintReport = (questionid) => request('qbank_academictoolkit_get_lint_report', {questionid});
export const quickfixAltText = (questionid, index, alttext) =>
    request('qbank_academictoolkit_quickfix_alt_text', {questionid, index, alttext});
export const reviewItem = (questionid, decision, comment) =>
    request('qbank_academictoolkit_review_item', {questionid, decision, comment});
export const getUsage = (questionid) => request('qbank_academictoolkit_get_usage', {questionid});
export const setClassification = (questionid, outcomecode, bloomlevel) =>
    request('qbank_academictoolkit_set_classification', {questionid, outcomecode, bloomlevel});
/** Fails when the session has ended or the server cannot be reached, before a form with input leaves the page. */
export const checkSession = () => request('core_session_touch', {});
export const getPoolDepth = (contextid, rules, quizcmid) =>
    request('qbank_academictoolkit_get_pool_depth', {contextid, rules: JSON.stringify(rules), quizcmid});
