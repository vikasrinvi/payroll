/* Quick Employee: one row per employee, one box per field; new rows add employees. Only changed / new rows are saved. */
(() => {
    'use strict';

    const GROUP_STORE = 'payroll-quick-employee-groups';
    const COLUMN_STORE = 'payroll-quick-employee-columns';
    const BOXES = '[data-qe-field]';
    const ROWS = 'tbody [data-qe-row]';

    const isChanged = (box) => box.value !== box.dataset.original;

    // Same rule as the Employees form: with PF = No PF the UAN / PF Member ID are not kept, with ESIC = No
    // the ESIC IP number is not. Here those boxes are locked and show the saved number; Yes unlocks them.
    const CHOICES = ['pf_rule_id', 'esic_applicable'];
    const followChoice = (row, clear) => {
        const box = (field) => row.querySelector(`[data-qe-field="${field}"]`);
        const noPf = box('pf_rule_id') && box('pf_rule_id').value === '';
        const noEsic = box('esic_applicable') && box('esic_applicable').value === '0';
        [['uan_number', noPf], ['pf_member_id', noPf], ['esic_ip_number', noEsic]].forEach(([field, off]) => {
            const input = box(field);
            if (!input || input.dataset.locked === (off ? '1' : '0')) {
                return;
            }
            if (off) {
                // Keep what was typed, to give it back if the choice is changed again; the box shows the saved
                // number again (locked), as when the page opened.
                input.dataset.before = input.value;
                if (clear) {
                    input.value = input.dataset.original;
                }
            } else if (clear && input.dataset.before !== undefined) {
                input.value = input.dataset.before;
            }
            input.dataset.locked = off ? '1' : '0';
            input.readOnly = off;
            input.classList.toggle('quick-employee-off', off);
            input.title = off ? (field === 'esic_ip_number' ? 'ESIC is No: no IP number is kept' : 'PF is No PF: no UAN / Member ID is kept') : '';
        });
    };

    // {employee id or "new-N": {field: value}}: every box of a new row, the changed boxes of the others.
    const changedRows = (card) => {
        const rows = {};
        let added = 0;
        let changed = 0;
        card.querySelectorAll(ROWS).forEach((row) => {
            const boxes = Array.from(row.querySelectorAll(BOXES));
            boxes.forEach((box) => box.classList.toggle('is-changed', isChanged(box)));
            const isNew = row.dataset.qeRow.startsWith('new-');
            const used = boxes.some(isChanged);
            row.classList.toggle('is-changed', used);
            if (!used) {
                return;
            }
            const values = {};
            boxes.filter((box) => isNew || isChanged(box)).forEach((box) => {
                values[box.dataset.qeField] = box.value;
            });
            rows[row.dataset.qeRow] = values;
            if (isNew) {
                added += 1;
            } else {
                changed += 1;
            }
        });
        return { rows, added, changed };
    };

    const refreshChanged = (card) => {
        const { added, changed } = changedRows(card);
        const note = card.querySelector('[data-qe-changed]');
        if (note) {
            const parts = [];
            if (added) {
                parts.push(`${added} new`);
            }
            if (changed) {
                parts.push(`${changed} changed`);
            }
            note.textContent = parts.length ? `${parts.join(', ')} employee(s) to save` : 'No changes yet';
            note.classList.toggle('text-warning', parts.length > 0);
        }
        const save = card.querySelector('[data-qe-save]');
        if (save) {
            save.disabled = added + changed === 0;
        }
    };

    const pickedOf = (select) => (select ? Array.from(select.selectedOptions).map((option) => option.value).filter(Boolean) : []);

    // Codes compare as on the paysheet: numbers as numbers (9007 < 90070 < 900700), letters ignoring case.
    const compareCodes = (a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });

    // New rows always stay in view; search, Emp. Code From / To and category filter the employees.
    const filterRows = (card) => {
        const term = (card.querySelector('[data-qe-search]').value || '').trim().toLowerCase();
        const from = (card.querySelector('[data-qe-code-from]')?.value || '').trim();
        const to = (card.querySelector('[data-qe-code-to]')?.value || '').trim();
        const categories = pickedOf(card.querySelector('[data-qe-category]'));
        const rows = card.querySelectorAll('[data-qe-row]:not(.quick-employee-new)');
        let shown = 0;
        rows.forEach((row) => {
            const code = row.dataset.code || '';
            const visible = (!term || row.dataset.search.includes(term))
                && (!from || compareCodes(code, from) >= 0)
                && (!to || compareCodes(code, to) <= 0)
                && (!categories.length || categories.includes(row.dataset.category));
            row.classList.toggle('d-none', !visible);
            shown += visible ? 1 : 0;
        });
        const count = card.querySelector('[data-qe-count]');
        if (count) {
            count.textContent = `Showing ${shown} of ${rows.length} employees`;
        }
        const clear = card.querySelector('[data-qe-clear]');
        if (clear) {
            clear.disabled = !term && !from && !to && !categories.length;
        }
        window.renumberSerials?.(card);
    };

    // Hidden columns (field names); the older setting was whole groups, turned into their columns.
    const hiddenColumns = (card) => {
        try {
            const columns = JSON.parse(localStorage.getItem(COLUMN_STORE) || 'null');
            if (Array.isArray(columns)) {
                return columns;
            }
            const groups = JSON.parse(localStorage.getItem(GROUP_STORE) || '[]');
            return Array.from(card.querySelectorAll('[data-qe-column-toggle]'))
                .filter((box) => groups.includes(box.dataset.group)).map((box) => box.value);
        } catch (error) {
            return [];
        }
    };
    const keepColumns = (card) => {
        const hidden = Array.from(card.querySelectorAll('[data-qe-column-toggle]')).filter((box) => !box.checked && !box.disabled).map((box) => box.value);
        try {
            localStorage.setItem(COLUMN_STORE, JSON.stringify(hidden));
        } catch (error) {
            // Storage blocked: kept until the page closes.
        }
    };

    // Columns shown one by one; a group box ticks / unticks all of its columns (half ticked when some are shown).
    // Code, Name and Joining Date are always shown.
    const applyGroups = (card) => {
        const hidden = hiddenColumns(card);
        card.querySelectorAll('[data-qe-column-toggle]').forEach((box) => {
            box.checked = box.disabled || !hidden.includes(box.value);
        });
        card.querySelectorAll('[data-qe-group]').forEach((box) => {
            const columns = Array.from(card.querySelectorAll(`[data-qe-column-toggle][data-group="${box.value}"]`));
            const shown = columns.filter((column) => column.checked).length;
            box.checked = shown === columns.length;
            box.indeterminate = shown > 0 && shown < columns.length;
        });
        card.querySelectorAll('[data-qe-column]').forEach((cell) => {
            cell.classList.toggle('d-none', hidden.includes(cell.dataset.qeColumn));
        });
    };

    document.addEventListener('input', (event) => {
        const card = event.target.closest('[data-quick-employee]');
        if (!card) {
            return;
        }
        if (event.target.matches(BOXES)) {
            refreshChanged(card);
        }
        if (event.target.matches('[data-qe-search], [data-qe-code-from], [data-qe-code-to]')) {
            filterRows(card);
        }
    });
    document.addEventListener('change', (event) => {
        const card = event.target.closest('[data-quick-employee]');
        if (!card) {
            return;
        }
        if (event.target.matches(BOXES)) {
            if (CHOICES.includes(event.target.dataset.qeField)) {
                followChoice(event.target.closest('[data-qe-row]'), true);
            }
            refreshChanged(card);
        }
        if (event.target.matches('[data-qe-group]')) {
            card.querySelectorAll(`[data-qe-column-toggle][data-group="${event.target.value}"]`).forEach((box) => {
                box.checked = box.disabled || event.target.checked;
            });
            keepColumns(card);
            applyGroups(card);
        }
        if (event.target.matches('[data-qe-column-toggle]')) {
            keepColumns(card);
            applyGroups(card);
        }
    });
    // select2 multi-select filters fire jQuery's change.
    window.jQuery?.(document).on('change', '[data-qe-category]', (event) => filterRows(event.currentTarget.closest('[data-quick-employee]')));

    document.addEventListener('click', (event) => {
        const card = event.target.closest('[data-quick-employee]');
        if (!card) {
            return;
        }
        if (event.target.closest('[data-qe-clear]')) {
            card.querySelector('[data-qe-search]').value = '';
            card.querySelectorAll('[data-qe-code-from], [data-qe-code-to]').forEach((input) => {
                input.value = '';
            });
            const select = card.querySelector('[data-qe-category]');
            Array.from(select.options).forEach((option) => {
                option.selected = false;
            });
            window.jQuery?.(select).trigger('change.select2');
            filterRows(card);
        }
        // A row for a new employee, at the top under the other new rows; the next one each time.
        if (event.target.closest('[data-qe-add]')) {
            const template = card.querySelector('[data-qe-template]');
            const row = template?.content.firstElementChild?.cloneNode(true);
            if (!row) {
                return;
            }
            const rows = card.querySelectorAll('.quick-employee-new');
            row.dataset.qeRow = `new-${Math.max(0, ...Array.from(rows).map((other) => Number(other.dataset.qeRow.slice(4)) || 0)) + 1}`;
            const body = card.querySelector('.quick-employee-table tbody');
            if (rows.length) {
                rows[rows.length - 1].after(row);
            } else {
                body.prepend(row);
            }
            applyGroups(card);
            followChoice(row, false);
            row.querySelector('[data-qe-field="employee_code"]')?.focus();
        }
    });

    // Arrow keys ↑ ↓ (and Enter) move to the same column of the row above / below, like a sheet.
    // ← → stay inside the box (names are typed), except in a select.
    document.addEventListener('keydown', (event) => {
        const box = event.target;
        if (!box.matches?.('[data-quick-employee] [data-qe-field]') || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }
        if (!['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key) || (box.tagName === 'SELECT' && event.key !== 'Enter')) {
            return;
        }
        const row = box.closest('[data-qe-row]');
        const index = Array.from(row.querySelectorAll(BOXES)).indexOf(box);
        let next = event.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling;
        while (next && next.classList.contains('d-none')) {
            next = event.key === 'ArrowUp' ? next.previousElementSibling : next.nextElementSibling;
        }
        event.preventDefault();
        const target = next?.querySelectorAll(BOXES)[index];
        if (target) {
            target.focus();
            target.select?.();
        }
    });

    // Before the AJAX submit: only changed / new rows travel, as one JSON field.
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-quick-employee-form]');
        if (form) {
            form.querySelector('[data-qe-json]').value = JSON.stringify(changedRows(form.closest('[data-quick-employee]')).rows);
        }
    }, true);

    window.addEventListener('beforeunload', (event) => {
        const card = document.querySelector('[data-quick-employee]');
        if (card) {
            const { added, changed } = changedRows(card);
            if (added + changed) {
                event.preventDefault();
                event.returnValue = '';
            }
        }
    });

    const init = () => {
        const card = document.querySelector('[data-quick-employee]');
        if (!card) {
            return;
        }
        applyGroups(card);
        card.querySelectorAll(ROWS).forEach((row) => followChoice(row, false));
        filterRows(card);
        refreshChanged(card);
    };
    window.initQuickEmployee = init;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
