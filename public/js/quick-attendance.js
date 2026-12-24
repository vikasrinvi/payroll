/* Quick monthly attendance: leave / absent per employee (the rest is present), live payable days, leave balance limits. */
(() => {
    'use strict';

    // Days to the nearest half day (a leave of 0.5 = half leave + half present on one day).
    const number = (input) => Math.max(0, Math.round(Number(input?.value || 0) * 2) / 2);
    const sum = (values) => Object.values(values).reduce((total, value) => total + value, 0);

    const rowValues = (row) => {
        const values = { absent: 0, leave: {} };
        row.querySelectorAll('[data-qa-field]').forEach((input) => {
            if (input.dataset.qaField === 'leave') {
                values.leave[input.dataset.leaveId] = number(input);
            } else {
                values[input.dataset.qaField] = number(input);
            }
        });
        return values;
    };

    const refreshRow = (row) => {
        const values = rowValues(row);
        const days = Number(row.dataset.days || 0);
        const offs = Number(row.dataset.offs || 0);
        // Every working day that is not leave or absent is present; absent above the working days
        // takes Sundays / holidays (leave only working days, a .5 leave takes a whole date).
        const leaveDates = Object.values(values.leave).reduce((total, value) => total + Math.ceil(value), 0);
        // A .5 absent needs a working date too (half absent + half present).
        const tooMany = leaveDates > days || values.absent + sum(values.leave) > days + offs
            || (values.absent % 1 !== 0 && leaveDates >= days);
        const present = Math.max(0, days - values.absent - sum(values.leave));
        // Present is not shown on the sheet any more; too many days show red on Payable Days.
        const presentCell = row.querySelector('[data-qa-present]');
        if (presentCell) {
            presentCell.textContent = present;
        }
        const payable = Math.max(0, Number(row.dataset.salaryDays || 0) - Number(row.dataset.preJoining || 0) - values.absent);
        const payableCell = row.querySelector('[data-qa-payable]');
        payableCell.textContent = payable;
        payableCell.classList.toggle('text-danger', tooMany);

        // Each box can't go above what is left of the month after the other boxes: e.g. 31 absent in
        // a 31-day month leaves no day for EL / CL / ML, so a leave shows "cannot be more than 0".
        const absentInput = row.querySelector('[data-qa-field="absent"]');
        const leaveTotal = sum(values.leave);
        const monthDays = days + offs;
        if (absentInput) {
            absentInput.max = Math.max(0, Math.floor((monthDays - leaveTotal) * 2) / 2);
            absentInput.dataset.maxMessage = window.payrollText('qa_absent_max', { leave: leaveTotal, days: monthDays });
        }
        // EL above its balance takes what is left of CL, then ML (the server does the same on Save).
        const earned = row.querySelector('[data-qa-earned]');
        const covered = new Map();
        let earnedLimit = 0;
        if (earned) {
            earnedLimit = Math.floor(Number(earned.dataset.balance || 0) * 2) / 2;
            let over = Math.max(0, number(earned) - earnedLimit);
            row.querySelectorAll('[data-qa-covers-earned]').forEach((input) => {
                const room = Math.max(0, Math.floor((Number(input.dataset.balance || 0) - number(input)) * 2) / 2);
                const take = Math.min(over, room);
                earnedLimit += room;
                over -= take;
                covered.set(input, take);
            });
        }
        row.querySelectorAll('[data-qa-field="leave"]').forEach((input) => {
            const isEarned = input === earned;
            const balance = isEarned ? earnedLimit : Number(input.dataset.balance || 0);
            const own = number(input);
            const monthLeft = Math.min(days - (leaveDates - Math.ceil(own)), days + offs - values.absent - (leaveTotal - own));
            input.max = Math.max(0, Math.min(Math.floor(balance * 2) / 2, monthLeft));
            // Why it can't be more: the month's days are used up (by absent / other leave), or the balance.
            if (monthLeft < balance) {
                input.dataset.maxMessage = monthLeft <= 0
                    ? window.payrollText('qa_no_days_left', { absent: values.absent, days: monthDays })
                    : window.payrollText('qa_days_left', { days: monthDays });
            } else {
                input.dataset.maxMessage = isEarned
                    ? window.payrollText('qa_total_left')
                    : window.payrollText('qa_balance_left', { code: input.getAttribute('aria-label').split(' ')[0] });
            }
            const over = own > balance || own > Math.max(0, monthLeft);
            const left = input.closest('td').querySelector('[data-qa-balance]');
            input.classList.toggle('is-invalid', over);
            if (left) {
                const ownBalance = Number(input.dataset.balance || 0);
                const taken = covered.get(input) || 0;
                left.textContent = window.payrollText('leave_left', { days: Math.max(0, Math.round((ownBalance - own - taken) * 100) / 100) })
                    + (taken ? ' · ' + window.payrollText('qa_from_other', { days: taken, code: 'EL' }) : '');
                left.classList.toggle('text-danger', over);
            }
        });
        row.querySelector('[data-qa-field="absent"]')?.classList.toggle('is-invalid', tooMany);
    };

    // Picked options of a (multi-)select filter; none picked = no limit.
    const pickedOf = (select) => (select ? Array.from(select.selectedOptions).map((option) => option.value).filter(Boolean) : []);
    const clearPicks = (select) => {
        Array.from(select.options).forEach((option) => {
            option.selected = false;
        });
        window.jQuery?.(select).trigger('change.select2');
    };

    const filterRows = (card) => {
        if (!card) {
            return;
        }
        const term = (card.querySelector('[data-qa-search]').value || '').trim().toLowerCase();
        const departments = pickedOf(card.querySelector('[data-qa-department]'));
        const categories = pickedOf(card.querySelector('[data-qa-category]'));
        const ticked = card.querySelector('[data-qa-ticked]')?.value || '';
        card.querySelectorAll('[data-qa-row]').forEach((row) => {
            const matches = (!term || row.dataset.search.includes(term))
                && (!departments.length || departments.includes(row.dataset.department))
                && (!categories.length || categories.includes(row.dataset.category));
            // Left out by search / department / category: not saved. The Ticked filter only hides rows from view.
            row.dataset.qaOut = matches ? '0' : '1';
            const box = row.querySelector('[data-qa-pick]');
            const tickOk = ticked === '' || (box && !box.disabled && box.checked === (ticked === 'yes'));
            row.classList.toggle('d-none', !matches || !tickOk);
        });
        const clear = card.querySelector('[data-qa-clear]');
        if (clear) {
            clear.disabled = !term && !departments.length && !categories.length && !ticked;
        }
        window.renumberSerials?.(card);
        // The heading tick box follows the rows shown.
        syncPickAll(card.querySelector('table'));
    };

    // Monthly attendance sheet: everyone is shown; search / department / "show" narrow it down.
    const filterSheet = () => {
        const box = document.querySelector('[data-attendance-filters]');
        if (!box) {
            return;
        }
        const term = (box.querySelector('[data-att-search]').value || '').trim().toLowerCase();
        const departments = pickedOf(box.querySelector('[data-att-department]'));
        const shows = pickedOf(box.querySelector('[data-att-show]'));
        const categories = pickedOf(box.querySelector('[data-att-category]'));
        const rows = document.querySelectorAll('[data-employee-row]');
        let visibleCount = 0;
        rows.forEach((row) => {
            const count = (selector) => Number(row.querySelector(selector)?.textContent || 0);
            // Several "Show" picks: a row with any of them is shown.
            const has = {
                absent: () => count('[data-absent-count]') > 0,
                leave: () => count('[data-leave-count]') > 0,
                unmarked: () => !!row.querySelector('.attendance-toggle.is-unmarked'),
            };
            const visible = (!term || (row.dataset.search || '').includes(term))
                && (!departments.length || departments.includes(row.dataset.department))
                && (!categories.length || categories.includes(row.dataset.category))
                && (!shows.length || shows.some((show) => has[show]?.()));
            row.classList.toggle('d-none', !visible);
            visibleCount += visible ? 1 : 0;
        });
        const counter = box.querySelector('[data-att-count]');
        if (counter) {
            counter.textContent = window.payrollText('showing_employees', { shown: visibleCount, total: rows.length });
        }
        const clear = box.querySelector('[data-att-clear]');
        if (clear) {
            clear.disabled = !term && !departments.length && !categories.length && !shows.length;
        }
        window.renumberSerials?.(document.querySelector('.attendance-month-table') || document);
    };

    document.addEventListener('input', (event) => {
        const { target } = event;
        const row = target.closest('[data-qa-row]');
        if (row && target.matches('[data-qa-field]')) {
            row.dataset.dirty = '1';
            // Typing while a save runs: the page is not loaded again when it finishes (public/js/tasks.js).
            const sheet = row.closest('[data-quick-attendance-form]');
            if (sheet?.dataset.saving === '1') {
                sheet.dataset.keepEdits = '1';
            }
            refreshRow(row);
        }
        if (target.matches('[data-qa-search]')) {
            filterRows(target.closest('[data-quick-attendance]'));
        }
        if (target.matches('[data-att-search]')) {
            filterSheet();
        }
    });

    // jQuery also hears select2's change (multi-select filters).
    $(document).on('change', '[data-qa-department], [data-qa-category]', (event) => filterRows(event.currentTarget.closest('[data-quick-attendance]')));
    $(document).on('change', '[data-att-department], [data-att-category], [data-att-show]', () => filterSheet());

    document.addEventListener('click', (event) => {
        const qaClear = event.target.closest('[data-qa-clear]');
        if (qaClear) {
            const qaCard = qaClear.closest('[data-quick-attendance]');
            qaCard.querySelector('[data-qa-search]').value = '';
            clearPicks(qaCard.querySelector('[data-qa-department]'));
            clearPicks(qaCard.querySelector('[data-qa-category]'));
            const tickedFilter = qaCard.querySelector('[data-qa-ticked]');
            if (tickedFilter) {
                tickedFilter.value = '';
            }
            filterRows(qaCard);
            return;
        }

        const sheetClear = event.target.closest('[data-att-clear]');
        if (sheetClear) {
            const box = sheetClear.closest('[data-attendance-filters]');
            box.querySelector('[data-att-search]').value = '';
            clearPicks(box.querySelector('[data-att-department]'));
            clearPicks(box.querySelector('[data-att-show]'));
            clearPicks(box.querySelector('[data-att-category]'));
            filterSheet();
            return;
        }

        // Activity log: long change lists open on demand.
        const more = event.target.closest('.js-activity-more');
        if (more) {
            more.parentNode.querySelectorAll('[data-more-change]').forEach((item) => item.classList.remove('d-none'));
            more.remove();
        }
    });

    // Arrow keys move between boxes like a sheet: ↑ ↓ (and Enter) to the same column of the row
    // above / below, ← → to the box before / after. Locked boxes and hidden rows are skipped.
    const qaFields = (row) => Array.from(row.querySelectorAll('[data-qa-field]'));
    const usable = (input) => input && !input.disabled;
    const focusField = (input) => {
        input.focus();
        input.select?.();
        input.closest('td')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    };

    document.addEventListener('keydown', (event) => {
        const input = event.target;
        if (!input.matches?.('[data-quick-attendance] [data-qa-field]') || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }
        const row = input.closest('[data-qa-row]');
        const fields = qaFields(row);
        const index = fields.indexOf(input);
        let target = null;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp' || event.key === 'Enter') {
            const step = event.key === 'ArrowUp' ? -1 : 1;
            let other = step > 0 ? row.nextElementSibling : row.previousElementSibling;
            while (other && !target) {
                if (other.matches('[data-qa-row]') && !other.classList.contains('d-none') && usable(qaFields(other)[index])) {
                    target = qaFields(other)[index];
                }
                other = step > 0 ? other.nextElementSibling : other.previousElementSibling;
            }
        } else if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
            const step = event.key === 'ArrowLeft' ? -1 : 1;
            for (let i = index + step; i >= 0 && i < fields.length && !target; i += step) {
                target = usable(fields[i]) ? fields[i] : null;
            }
        } else {
            return;
        }
        // Never change the days with ↑ ↓, nor send the form with Enter.
        event.preventDefault();
        if (target) {
            focusField(target);
        }
    });

    // Tick boxes: only ticked rows are saved. The heading box ticks / unticks every row shown; it shows
    // "some" (half) when only some are ticked. An unticked row is dimmed.
    const syncPickAll = (table) => {
        const all = table?.querySelector('[data-qa-pick-all]');
        if (!all) {
            return;
        }
        const boxes = Array.from(table.querySelectorAll('[data-qa-row]:not(.d-none) [data-qa-pick]:not(:disabled)'));
        const ticked = boxes.filter((box) => box.checked).length;
        all.checked = boxes.length > 0 && ticked === boxes.length;
        all.indeterminate = ticked > 0 && ticked < boxes.length;
    };
    document.addEventListener('change', (event) => {
        const all = event.target.closest('[data-qa-pick-all]');
        const one = event.target.closest('[data-qa-pick]');
        if (!all && !one) {
            return;
        }
        const table = event.target.closest('table');
        if (all) {
            table.querySelectorAll('[data-qa-row]:not(.d-none) [data-qa-pick]:not(:disabled)').forEach((box) => {
                box.checked = all.checked;
                box.closest('tr').classList.toggle('qa-unpicked', !box.checked);
            });
        } else {
            one.closest('tr').classList.toggle('qa-unpicked', !one.checked);
        }
        syncPickAll(table);
        // With "Ticked only" / "Unticked only" picked, a row that changes side leaves the view.
        const card = table.closest('[data-quick-attendance]');
        if (card?.querySelector('[data-qa-ticked]')?.value) {
            filterRows(card);
        }
    });
    document.addEventListener('change', (event) => {
        if (event.target.matches('[data-qa-ticked]')) {
            filterRows(event.target.closest('[data-quick-attendance]'));
        }
    });

    // Runs before the AJAX submit, as one JSON field: changed rows, and rows with days not yet marked
    // (those become present, so the salary can be made).
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-quick-attendance-form]');
        if (!form) {
            return;
        }
        // Only rows that are ticked (and showing): an unticked employee is left exactly as it is.
        const rows = {};
        form.querySelectorAll('[data-qa-row][data-dirty="1"], [data-qa-row]:not([data-unfilled="0"])').forEach((row) => {
            if (row.dataset.qaOut === '1' || !row.querySelector('[data-qa-pick]')?.checked) {
                return;
            }
            rows[row.dataset.qaRow] = { ...rowValues(row), dirty: row.dataset.dirty === '1' };
        });
        form.querySelector('[data-qa-json]').value = JSON.stringify(rows);
        form.dataset.saving = '1';
        delete form.dataset.keepEdits;
    }, true);

    // Revert Attendance follows the Employee Category filter: its count, off when nothing is marked,
    // hidden (with a badge) when all of the picked categories' salary is transferred.
    const refreshMonthRevert = () => {
        const form = document.querySelector('[data-month-revert]');
        if (!form) {
            return;
        }
        const picked = pickedOf(document.querySelector('[data-qa-category], [data-att-category]'));
        const counts = JSON.parse(form.dataset.counts || '{}');
        let revert = 0;
        let transferred = 0;
        Object.entries(Array.isArray(counts) ? {} : counts).forEach(([key, row]) => {
            if (!picked.length || picked.includes(key)) {
                revert += row.revert;
                transferred += row.transferred;
            }
        });
        const button = form.querySelector('[data-revert-button]');
        button.disabled = !revert;
        button.classList.toggle('d-none', !revert && transferred > 0);
        form.querySelector('[data-revert-done]').classList.toggle('d-none', !!revert || !transferred);
        form.querySelector('[data-revert-count]').textContent = revert;
        form.dataset.confirm = form.dataset.confirmTemplate.replace('__count__', revert);
        form.querySelectorAll('[data-revert-cat]').forEach((input) => input.remove());
        picked.forEach((key) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'cat[]';
            input.value = key;
            input.setAttribute('data-revert-cat', '');
            form.appendChild(input);
        });
    };
    $(document).on('change', '[data-qa-category], [data-att-category]', refreshMonthRevert);

    // On load both sheets are filtered, as each opens with the default category picked.
    const initFilters = () => {
        refreshMonthRevert();
        filterSheet();
        document.querySelectorAll('[data-quick-attendance]').forEach(filterRows);
    };
    window.initAttendanceFilters = initFilters;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initFilters);
    } else {
        initFilters();
    }
})();
