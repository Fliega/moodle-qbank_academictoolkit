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
 * Variant Studio grid: paste from a spreadsheet, upload CSV, validate and preview.
 *
 * @module     qbank_academictoolkit/variant_studio
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import Pending from 'core/pending';

let root = null;
let tokens = [];
let maxrows = 100;
let focusrow = 0;
let validation = 0;

/**
 * Split pasted or uploaded text into rows of cells (tab separated wins over commas).
 *
 * @param {String} text
 * @returns {Array<Array<String>>}
 */
export const parseTable = (text) => {
    const lines = text.replace(/\r\n?/g, '\n').split('\n').filter((l) => l.trim() !== '');
    if (!lines.length) {
        return [];
    }
    const separator = lines[0].includes(';') && !lines[0].includes(',') ? ';' : ',';
    const delimiter = lines[0].includes('\t') ? '\t' : separator;
    return lines.map((line) => {
        const cells = [];
        let cell = '';
        let quoted = false;
        for (let i = 0; i < line.length; i++) {
            const ch = line[i];
            if (ch === '"') {
                if (quoted && line[i + 1] === '"') {
                    cell += '"';
                    i++;
                } else {
                    quoted = !quoted;
                }
            } else if (ch === delimiter && !quoted) {
                cells.push(cell.trim());
                cell = '';
            } else {
                cell += ch;
            }
        }
        cells.push(cell.trim());
        return cells;
    });
};

/**
 * Current rows from the grid.
 *
 * @returns {Array<Array<String>>}
 */
const readRows = () => [...root.querySelectorAll('[data-region="qbat-grid-body"] tr')]
    .map((tr) => [...tr.querySelectorAll('input')].map((input) => input.value));

/**
 * Append a row to the grid.
 *
 * @param {String[]} values
 */
const addRow = async(values = []) => {
    const body = root.querySelector('[data-region="qbat-grid-body"]');
    const index = body.children.length;
    const tr = document.createElement('tr');
    const num = document.createElement('th');
    num.scope = 'row';
    num.className = 'qbat-rownum';
    num.textContent = String(index + 1);
    tr.appendChild(num);
    for (let col = 0; col < tokens.length; col++) {
        const td = document.createElement('td');
        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'form-control form-control-sm';
        input.value = values[col] ?? '';
        input.setAttribute('aria-label', await getString('cellfor', 'qbank_academictoolkit', {row: index + 1, token: tokens[col]}));
        td.appendChild(input);
        tr.appendChild(td);
    }
    const td = document.createElement('td');
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'btn btn-sm btn-link text-danger';
    remove.dataset.action = 'qbat-remove-row';
    remove.textContent = '×';
    remove.setAttribute('aria-label', await getString('removerow', 'qbank_academictoolkit', index + 1));
    td.appendChild(remove);
    tr.appendChild(td);
    body.appendChild(tr);
};

/**
 * Renumber rows after a removal.
 */
const renumber = () => {
    root.querySelectorAll('[data-region="qbat-grid-body"] tr').forEach((tr, i) => {
        tr.querySelector('.qbat-rownum').textContent = String(i + 1);
    });
};

/**
 * Validate the grid, mark problems inline and update the mint button.
 *
 * The messages may have to be fetched first, so only the latest run may write its result.
 */
const validate = async() => {
    const run = ++validation;
    const rows = readRows();
    const messages = [];
    const seen = new Map();
    const trs = root.querySelectorAll('[data-region="qbat-grid-body"] tr');
    rows.forEach((row, i) => {
        const inputs = trs[i].querySelectorAll('input');
        row.forEach((value, col) => {
            const empty = value.trim() === '';
            inputs[col].classList.toggle('is-invalid', empty);
            inputs[col].setAttribute('aria-invalid', empty ? 'true' : 'false');
        });
        const key = JSON.stringify(row);
        if (seen.has(key)) {
            trs[i].classList.add('table-warning');
            messages.push({key: 'variantduplicaterow', param: {row: i + 1, other: seen.get(key)}});
        } else {
            trs[i].classList.remove('table-warning');
            seen.set(key, i + 1);
        }
        if (row.some((v) => v.trim() === '')) {
            messages.push({key: 'variantrowempty', param: i + 1});
        }
    });
    if (rows.length > maxrows) {
        messages.push({key: 'varianttoomanyrows', param: maxrows});
    }
    const strings = await Promise.all(messages.map((m) => getString(m.key, 'qbank_academictoolkit', m.param)));
    const label = await getString('mintvariants', 'qbank_academictoolkit', rows.length);
    if (run !== validation) {
        return;
    }
    root.querySelector('[data-region="qbat-grid-errors"]').textContent = strings.join(' ');
    const valid = rows.length > 0 && messages.length === 0;
    const button = root.querySelector('[data-region="qbat-mint"]');
    button.disabled = !valid;
    button.textContent = label;
    preview();
};

/**
 * Fill the placeholders of the question with the values of a row.
 *
 * Values are only ever written as text or as attribute values, never parsed as HTML. Attributes that hold code or
 * markup keep their placeholders, and an address that a value turns into a script is removed.
 *
 * @param {String} source Question HTML with placeholders
 * @param {String[]} row
 * @returns {DocumentFragment}
 */
const fillPlaceholders = (source, row) => {
    const holder = document.createElement('template');
    holder.innerHTML = source;
    const pattern = new RegExp(`\\{\\{\\s*(${tokens.join('|')})\\s*\\}\\}`, 'g');
    const valueOf = (token) => row[tokens.indexOf(token)] ?? '';

    const textnodes = [];
    const walker = document.createTreeWalker(holder.content);
    while (walker.nextNode()) {
        const node = walker.currentNode;
        if (node.nodeType === Node.TEXT_NODE) {
            textnodes.push(node);
        }
        if (node.nodeType !== Node.ELEMENT_NODE) {
            continue;
        }
        [...node.attributes].forEach((attribute) => {
            const filled = attribute.value.replace(pattern, (match, token) => valueOf(token));
            if (filled === attribute.value || /^(on|srcdoc$)/i.test(attribute.name)) {
                return;
            }
            // Browsers ignore spaces and control characters in the scheme of an address.
            if (/^(javascript|vbscript|data):/i.test(filled.replace(/[^\x21-\x7e]/g, ''))) {
                node.removeAttribute(attribute.name);
                return;
            }
            attribute.value = filled;
        });
    }
    textnodes.forEach((node) => {
        // Every second part is the name of a placeholder.
        const parts = node.data.split(pattern);
        if (parts.length > 1) {
            node.replaceWith(...parts.map((part, i) => {
                if (i % 2 === 0) {
                    return part;
                }
                const mark = document.createElement('mark');
                mark.textContent = valueOf(part);
                return mark;
            }));
        }
    });
    return holder.content;
};

/**
 * Show the question text with the values of the focused row.
 */
const preview = async() => {
    const rows = readRows();
    const source = root.querySelector('[data-region="qbat-preview-source"]').innerHTML;
    const row = rows[focusrow] ?? rows[0];
    const target = root.querySelector('[data-region="qbat-preview"]');
    if (row) {
        target.replaceChildren(fillPlaceholders(source, row));
    } else {
        target.innerHTML = source;
    }
    root.querySelector('[data-region="qbat-preview-row"]').textContent = row
        ? await getString('previewrow', 'qbank_academictoolkit', Math.min(focusrow, rows.length - 1) + 1) : '';
};

/**
 * Load rows into the grid, skipping a header row that names the tokens.
 *
 * @param {Array<Array<String>>} table
 */
const loadRows = async(table) => {
    if (table.length && table[0].every((cell) => tokens.includes(cell.replace(/[{}\s]/g, '')))) {
        const header = table.shift().map((cell) => cell.replace(/[{}\s]/g, ''));
        table = table.map((row) => tokens.map((token) => row[header.indexOf(token)] ?? ''));
    }
    for (const row of table) {
        await addRow(row);
    }
    validate();
};

/**
 * Initialise the studio.
 *
 * @param {String} selector
 */
export const init = async(selector) => {
    root = document.querySelector(selector);
    if (!root || !root.querySelector('[data-region="qbat-grid"]')) {
        return;
    }
    const pending = new Pending('qbank_academictoolkit/variant_studio:init');
    tokens = JSON.parse(root.dataset.tokens || '[]');
    maxrows = parseInt(root.dataset.maxrows, 10) || 100;
    await addRow();
    await validate();
    pending.resolve();

    const body = root.querySelector('[data-region="qbat-grid-body"]');
    body.addEventListener('paste', async(e) => {
        const text = e.clipboardData?.getData('text/plain') ?? '';
        if (!text.includes('\t') && !text.includes('\n')) {
            return;
        }
        e.preventDefault();
        // Replace the empty starter row instead of keeping it.
        const rows = readRows();
        if (rows.length === 1 && rows[0].every((v) => v === '')) {
            body.innerHTML = '';
        }
        await loadRows(parseTable(text));
    });
    body.addEventListener('input', () => validate());
    body.addEventListener('focusin', (e) => {
        const tr = e.target.closest('tr');
        focusrow = [...body.children].indexOf(tr);
        preview();
    });
    root.addEventListener('click', async(e) => {
        const action = e.target.closest('[data-action]')?.dataset.action;
        if (action === 'qbat-add-row') {
            await addRow();
            validate();
        } else if (action === 'qbat-remove-row') {
            e.target.closest('tr').remove();
            renumber();
            validate();
        } else if (action === 'qbat-clear') {
            body.innerHTML = '';
            await addRow();
            validate();
        }
    });
    root.querySelector('[data-action="qbat-upload-csv"]').addEventListener('change', async(e) => {
        const file = e.target.files[0];
        if (!file) {
            return;
        }
        body.innerHTML = '';
        await loadRows(parseTable(await file.text()));
        e.target.value = '';
    });
    root.querySelector('[data-region="qbat-mint-form"]').addEventListener('submit', (e) => {
        const rows = readRows();
        if (!rows.length || rows.some((row) => row.some((v) => v.trim() === ''))) {
            e.preventDefault();
            validate();
            return;
        }
        root.querySelector('[data-region="qbat-table-json"]').value = JSON.stringify({header: tokens, rows});
    });
};
