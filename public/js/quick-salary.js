/* Quick Salary: one row per employee, one input per salary head; live gross, only changed cells are saved. */
(() => {
    'use strict';

    const money = (value) => Number(value || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const numberOf = (input) => Number(input?.value || 0);

    // Wage of a PF / ESIC rule from the row: its parts (basic, da, head_hra…), or the gross.
    const ruleWage = (rule, amounts, gross) => {
        const parts = rule.parts || ['gross'];
        if (parts.includes('gross') || parts.includes('ctc')) {
            return gross;
        }
        return parts.reduce((sum, part) => sum + (amounts[part] || 0), 0);
    };

    // Gross = the Add heads; a % head is worked on the row's Basic. PF / ESIC, deduct and in hand follow (full month),
    // as the salary is made: PF to the nearest rupee, ESIC rounded up and none above its wage limit.
    const refreshRow = (row) => {
        const basic = numberOf(row.querySelector('[data-code="basic"]'));
        const amounts = {};
        let gross = 0;
        let deducted = 0;
        row.querySelectorAll('[data-qs-head]').forEach((input) => {
            const amount = input.dataset.type === 'percent' ? Math.round(basic * numberOf(input)) / 100 : numberOf(input);
            amounts[input.dataset.var] = amount;
            if (input.dataset.add === '1') {
                gross += amount;
            } else {
                deducted += amount;
            }
            input.classList.toggle('is-changed', input.value !== input.dataset.original);
        });
        row.querySelector('[data-qs-gross]').textContent = money(gross);

        const pf = JSON.parse(row.dataset.pf || '{}');
        let pfAmount = 0;
        if (pf.on) {
            const wage = ruleWage(pf, amounts, gross);
            pfAmount = Math.round((pf.ceiling > 0 ? Math.min(wage, pf.ceiling) : wage) * pf.rate);
            row.querySelector('[data-qs-pf]').textContent = money(pfAmount);
        }
        const esic = JSON.parse(row.dataset.esic || '{}');
        let esicAmount = 0;
        if (esic.on) {
            const wage = ruleWage(esic, amounts, gross);
            // Above the limit ESIC stops, unless its contribution period (Apr / Oct) began within the limit.
            esicAmount = ! esic.covered && esic.ceiling > 0 && wage > esic.ceiling ? 0 : Math.ceil(wage * esic.rate - 0.0001);
            row.querySelector('[data-qs-esic]').textContent = money(esicAmount);
        }
        const cut = deducted + pfAmount + esicAmount;
        row.querySelector('[data-qs-cut]').textContent = money(cut);
        const netCell = row.querySelector('[data-qs-net]');
        netCell.textContent = money(gross - cut);
        netCell.classList.toggle('text-danger', gross - cut < 0);
    };

    // {employee id: {from: the row's own date or '', cells: {head id: {value, type}}}}
    const changedCells = (card) => {
        const rows = {};
        let count = 0;
        let undated = 0;
        card.querySelectorAll('[data-qs-row]').forEach((row) => {
            const cells = {};
            row.querySelectorAll('[data-qs-head]').forEach((input) => {
                if (input.value !== input.dataset.original) {
                    cells[input.dataset.qsHead] = { value: input.value, type: input.dataset.type };
                    count += 1;
                }
            });
            const changed = Object.keys(cells).length > 0;
            row.classList.toggle('is-changed', changed);
            if (changed) {
                const from = row.querySelector('[data-qs-from]')?.value || '';
                rows[row.dataset.qsRow] = { from, cells };
                undated += from ? 0 : 1;
            }
        });
        return { rows, count, employees: Object.keys(rows).length, undated };
    };

    const refreshChanged = (card) => {
        const { count, employees, undated } = changedCells(card);
        const note = card.querySelector('[data-qs-changed]');
        if (note) {
            note.textContent = count ? `${count} change(s) for ${employees} employee(s)` : 'No changes yet';
            note.classList.toggle('text-warning', count > 0);
        }
        // The date above is needed only for changed rows without a date of their own.
        const allFrom = card.querySelector('[data-qs-all-from]');
        if (allFrom) {
            allFrom.required = undated > 0;
            allFrom.classList.toggle('is-invalid', undated > 0 && !allFrom.value);
        }
        const save = card.querySelector('[data-qs-save]');
        if (save) {
            save.disabled = count === 0;
        }
    };

    const pickedOf = (select) => (select ? Array.from(select.selectedOptions).map((option) => option.value).filter(Boolean) : []);

    const filterRows = (card) => {
        if (!card) {
            return;
        }
        const term = (card.querySelector('[data-qs-search]').value || '').trim().toLowerCase();
        const categories = pickedOf(card.querySelector('[data-qs-category]'));
        const rows = card.querySelectorAll('[data-qs-row]');
        let shown = 0;
        rows.forEach((row) => {
            const visible = (!term || row.dataset.search.includes(term))
                && (!categories.length || categories.includes(row.dataset.category));
            row.classList.toggle('d-none', !visible);
            shown += visible ? 1 : 0;
        });
        const count = card.querySelector('[data-qs-count]');
        if (count) {
            count.textContent = `Showing ${shown} of ${rows.length} employees`;
        }
        const clear = card.querySelector('[data-qs-clear]');
        if (clear) {
            clear.disabled = !term && !categories.length;
        }
        window.renumberSerials?.(card);
    };

    document.addEventListener('input', (event) => {
        const { target } = event;
        const card = target.closest('[data-quick-salary]');
        if (!card) {
            return;
        }
        if (target.matches('[data-qs-head]')) {
            refreshRow(target.closest('[data-qs-row]'));
            refreshChanged(card);
        }
        if (target.matches('[data-qs-from], [data-qs-all-from]')) {
            target.classList.toggle('is-changed', target.matches('[data-qs-from]') && target.value !== '');
            refreshChanged(card);
        }
        if (target.matches('[data-qs-search]')) {
            filterRows(card);
        }
    });

    // select2 multi-select filters fire jQuery's change.
    $(document).on('change', '[data-qs-category]', (event) => filterRows(event.currentTarget.closest('[data-quick-salary]')));

    document.addEventListener('click', (event) => {
        const clear = event.target.closest('[data-qs-clear]');
        if (!clear) {
            return;
        }
        const card = clear.closest('[data-quick-salary]');
        card.querySelector('[data-qs-search]').value = '';
        const select = card.querySelector('[data-qs-category]');
        Array.from(select.options).forEach((option) => {
            option.selected = false;
        });
        window.jQuery?.(select).trigger('change.select2');
        filterRows(card);
    });

    // ---- Columns: only the heads chosen to change are shown (popup on opening, Columns button) ----
    let chosenColumns = null; // head ids shown, null = all
    let savedAt = 0; // a save re-renders the page: keep the choice then, without asking again

    const applyColumns = (card, ids) => {
        const all = Array.from(card.querySelectorAll('[data-qs-col-check]')).map((box) => box.value);
        chosenColumns = ids && ids.length && ids.length < all.length ? ids.map(String) : null;
        card.querySelectorAll('[data-qs-col]').forEach((cell) => {
            cell.classList.toggle('d-none', !!chosenColumns && !chosenColumns.includes(cell.dataset.qsCol));
        });
        card.querySelectorAll('[data-qs-col-check]').forEach((box) => {
            box.checked = !chosenColumns || chosenColumns.includes(box.value);
        });
        const count = card.querySelector('[data-qs-col-count]');
        if (count) {
            count.textContent = chosenColumns ? `${chosenColumns.length} of ${all.length}` : 'All';
        }
    };
    const checkedIn = (scope, selector) => Array.from(scope.querySelectorAll(`${selector}:checked`)).map((box) => box.value);
    const columnsModal = () => document.querySelector('[data-qs-columns-modal]');

    const askColumns = (card) => {
        const modal = columnsModal();
        if (!modal || !window.bootstrap) {
            return;
        }
        modal.querySelectorAll('[data-qs-pick]').forEach((box) => {
            box.checked = false;
        });
        refreshPickCount();
        bootstrap.Modal.getOrCreateInstance(modal).show();
    };

    // "3 of 12 chosen" in the popup.
    const refreshPickCount = () => {
        const modal = columnsModal();
        const label = modal?.querySelector('[data-qs-pick-count]');
        if (label) {
            const boxes = modal.querySelectorAll('[data-qs-pick]');
            const chosen = modal.querySelectorAll('[data-qs-pick]:checked').length;
            label.textContent = chosen ? `${chosen} of ${boxes.length} chosen` : 'None chosen (all will show)';
        }
    };

    document.addEventListener('change', (event) => {
        if (event.target.matches('[data-qs-pick]')) {
            refreshPickCount();
        }
        if (event.target.matches('[data-qs-col-check]')) {
            const card = event.target.closest('[data-quick-salary]');
            // Nothing ticked = every column (as when the popup is closed).
            applyColumns(card, checkedIn(card, '[data-qs-col-check]'));
        }
    });

    document.addEventListener('click', (event) => {
        const card = document.querySelector('[data-quick-salary]');
        if (!card) {
            return;
        }
        const { target } = event;
        if (target.closest('[data-qs-col-all]')) {
            applyColumns(card, null);
        } else if (target.closest('[data-qs-col-none]')) {
            card.querySelectorAll('[data-qs-col-check]').forEach((box) => {
                box.checked = false;
            });
        } else if (target.closest('[data-qs-pick-all], [data-qs-pick-none]')) {
            const on = !!target.closest('[data-qs-pick-all]');
            columnsModal()?.querySelectorAll('[data-qs-pick]').forEach((box) => {
                box.checked = on;
            });
            refreshPickCount();
        } else if (target.closest('[data-qs-pick-show]')) {
            applyColumns(card, checkedIn(columnsModal(), '[data-qs-pick]'));
            bootstrap.Modal.getInstance(columnsModal())?.hide();
        } else if (target.closest('[data-qs-col-show-all]')) {
            applyColumns(card, null);
        }
    });

    // Arrow keys move between cells like a sheet: ↑ ↓ (and Enter) to the same column of the
    // row above / below, ← → to the cell before / after. Dates are typed, never changed by arrows.
    const CELLS = '[data-qs-from], [data-qs-head]';

    // Brings the cell into view without leaving it under the sticky employee column or header row.
    const showCell = (input) => {
        const wrap = input.closest('.quick-salary-wrap');
        const cell = input.closest('td');
        if (!wrap || !cell) {
            return;
        }
        const box = wrap.getBoundingClientRect();
        const rect = cell.getBoundingClientRect();
        const left = box.left + (wrap.querySelector('tbody .quick-salary-employee')?.offsetWidth || 0);
        const top = box.top + (wrap.querySelector('thead')?.offsetHeight || 0);
        if (rect.left < left) {
            wrap.scrollLeft -= left - rect.left;
        } else if (rect.right > box.left + wrap.clientWidth) {
            wrap.scrollLeft += rect.right - (box.left + wrap.clientWidth);
        }
        if (rect.top < top) {
            wrap.scrollTop -= top - rect.top;
        } else if (rect.bottom > box.top + wrap.clientHeight) {
            wrap.scrollTop += rect.bottom - (box.top + wrap.clientHeight);
        }
    };
    const focusCell = (input) => {
        if (!input) {
            return;
        }
        input.focus({ preventScroll: true });
        input.select?.();
        showCell(input);
    };
    const nextRow = (row, step) => {
        let next = step > 0 ? row.nextElementSibling : row.previousElementSibling;
        while (next && (next.classList.contains('d-none') || !next.matches('[data-qs-row]'))) {
            next = step > 0 ? next.nextElementSibling : next.previousElementSibling;
        }
        return next;
    };

    document.addEventListener('keydown', (event) => {
        const input = event.target;
        if (!input.matches?.('[data-quick-salary] [data-qs-head], [data-quick-salary] [data-qs-from]') || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }
        const row = input.closest('[data-qs-row]');
        // Hidden columns are skipped.
        const shown = (scope) => Array.from(scope.querySelectorAll(CELLS)).filter((cell) => !cell.closest('td')?.classList.contains('d-none'));
        const cells = shown(row);
        const index = cells.indexOf(input);
        let target = null;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp' || event.key === 'Enter') {
            const other = nextRow(row, event.key === 'ArrowUp' ? -1 : 1);
            target = other ? shown(other)[index] : null;
        } else if (event.key === 'ArrowRight') {
            target = cells[index + 1] || null;
        } else if (event.key === 'ArrowLeft') {
            target = cells[index - 1] || null;
        } else {
            return;
        }
        // Never change an amount or a date with the arrows, nor send the form with Enter.
        event.preventDefault();
        focusCell(target);
    });

    // A click or Tab into a cell under the sticky column also brings it into view.
    document.addEventListener('focusin', (event) => {
        if (event.target.matches?.('[data-quick-salary] [data-qs-head], [data-quick-salary] [data-qs-from]')) {
            showCell(event.target);
        }
    });

    // Before the AJAX submit: only the changed cells travel, as one JSON field.
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-quick-salary-form]');
        if (!form) {
            return;
        }
        form.querySelector('[data-qs-json]').value = JSON.stringify(changedCells(form.closest('[data-quick-salary]')).rows);
        savedAt = Date.now();
    }, true);

    // Leaving with unsaved changes asks first (in-app links and the browser).
    window.addEventListener('beforeunload', (event) => {
        const card = document.querySelector('[data-quick-salary]');
        if (card && changedCells(card).count) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    // Each time the page opens: ask which columns to change. After a save keep the same columns.
    const init = () => {
        const card = document.querySelector('[data-quick-salary]');
        if (!card) {
            return;
        }
        filterRows(card);
        card.querySelectorAll('[data-qs-row]').forEach(refreshRow);
        if (Date.now() - savedAt < 15000) {
            applyColumns(card, chosenColumns);
        } else {
            applyColumns(card, null);
            askColumns(card);
        }
        savedAt = 0;
    };
    window.initQuickSalary = init;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
