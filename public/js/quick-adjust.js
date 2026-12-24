/*
 * Salary Register → Quick Arrears & Deductions: change tracking, Net Pay worked out as you type,
 * filters (search, Emp. Code From / To, category), ↑ ↓ / Enter between rows, and Save as one JSON field.
 */
(() => {
    'use strict';

    const ROWS = '[data-qa2-row]';
    const card = () => document.querySelector('[data-quick-adjust]');
    const amount = (input) => Math.max(0, Number(input?.value || 0) || 0);
    const money = (value) => Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const changed = (input) => (input.value || '').trim() !== (input.dataset.original || '').trim();
    const compareCodes = (a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });

    // Net = the salary before its old arrears / deduction + the new ones; an extra deduction is in whole rupees.
    const refreshRow = (row) => {
        const field = (name) => row.querySelector(`[data-qa2-field="${name}"]`);
        const was = (name) => Math.max(0, Number(field(name)?.dataset.original || 0) || 0);
        const exact = Number(row.dataset.exact || 0)
            - was('extra_earning') + amount(field('extra_earning'))
            + Math.round(was('extra_deduction')) - Math.round(amount(field('extra_deduction')));
        row.querySelector('[data-qa2-net]').textContent = money(Math.round(Math.max(0, exact)));
        const boxes = Array.from(row.querySelectorAll('[data-qa2-field]'));
        boxes.forEach((box) => box.classList.toggle('is-changed', changed(box)));
        row.classList.toggle('is-changed', boxes.some(changed));
    };

    const refreshChanged = (root) => {
        const count = root.querySelectorAll(`${ROWS}.is-changed`).length;
        root.querySelector('[data-qa2-changed]').textContent = count ? `${count} employee(s) to save` : 'No changes yet';
        const save = root.querySelector('[data-qa2-save]');
        if (save) {
            save.disabled = count === 0;
        }
    };

    const pickedOf = (select) => (select ? Array.from(select.selectedOptions).map((option) => option.value).filter(Boolean) : []);
    const filterRows = (root) => {
        const term = (root.querySelector('[data-qa2-search]').value || '').trim().toLowerCase();
        const from = (root.querySelector('[data-qa2-code-from]').value || '').trim();
        const to = (root.querySelector('[data-qa2-code-to]').value || '').trim();
        const categories = pickedOf(root.querySelector('[data-qa2-category]'));
        const rows = root.querySelectorAll(ROWS);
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
        root.querySelector('[data-qa2-count]').textContent = `Showing ${shown} of ${rows.length} salaries`;
        root.querySelector('[data-qa2-clear]').disabled = !term && !from && !to && !categories.length;
        window.renumberSerials?.(root);
    };

    document.addEventListener('input', (event) => {
        const root = event.target.closest('[data-quick-adjust]');
        if (!root) {
            return;
        }
        if (event.target.matches('[data-qa2-field]')) {
            refreshRow(event.target.closest(ROWS));
            refreshChanged(root);
        }
        if (event.target.matches('[data-qa2-search], [data-qa2-code-from], [data-qa2-code-to]')) {
            filterRows(root);
        }
    });
    window.jQuery?.(document).on('change', '[data-qa2-category]', (event) => filterRows(event.currentTarget.closest('[data-quick-adjust]')));

    document.addEventListener('click', (event) => {
        const root = event.target.closest('[data-quick-adjust]');
        if (root && event.target.closest('[data-qa2-clear]')) {
            root.querySelectorAll('[data-qa2-search], [data-qa2-code-from], [data-qa2-code-to]').forEach((input) => {
                input.value = '';
            });
            const select = root.querySelector('[data-qa2-category]');
            Array.from(select.options).forEach((option) => {
                option.selected = false;
            });
            window.jQuery?.(select).trigger('change.select2');
            filterRows(root);
        }
    });

    // ↑ ↓ (and Enter) to the same box of the row above / below; hidden and locked rows are skipped.
    document.addEventListener('keydown', (event) => {
        const input = event.target;
        if (!input.matches?.('[data-quick-adjust] [data-qa2-field]') || !['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) {
            return;
        }
        event.preventDefault();
        const name = input.dataset.qa2Field;
        let other = input.closest(ROWS);
        do {
            other = event.key === 'ArrowUp' ? other.previousElementSibling : other.nextElementSibling;
        } while (other && (other.classList.contains('d-none') || other.querySelector(`[data-qa2-field="${name}"]`)?.disabled));
        const target = other?.querySelector(`[data-qa2-field="${name}"]`);
        if (target) {
            target.focus();
            target.select?.();
        }
    });

    // Save: every box of each changed row (a row is saved whole, as in the Adjust form).
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-quick-adjust-form]');
        if (!form) {
            return;
        }
        const rows = {};
        form.querySelectorAll(`${ROWS}.is-changed`).forEach((row) => {
            const values = {};
            row.querySelectorAll('[data-qa2-field]').forEach((box) => {
                values[box.dataset.qa2Field] = box.value.trim();
            });
            rows[row.dataset.qa2Row] = values;
        });
        form.querySelector('[data-qa2-json]').value = JSON.stringify(rows);
    }, true);

    window.initQuickAdjust = () => {
        const root = card();
        if (root) {
            filterRows(root);
            refreshChanged(root);
        }
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.initQuickAdjust);
    } else {
        window.initQuickAdjust();
    }
})();
