/*
 * Month range from one calendar ([data-month-range]): click the first month, then the last.
 * Writes two hidden inputs ([data-mr-from] / [data-mr-to], "YYYY-MM") and fires "change" on them
 * once the range is complete, so a server table reloads.
 */
(() => {
    'use strict';

    const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const label = (value) => (value ? `${MONTHS[Number(value.slice(5, 7)) - 1]} ${value.slice(0, 4)}` : '');
    const key = (year, month) => `${year}-${String(month).padStart(2, '0')}`;
    const today = () => {
        const now = new Date();
        return { year: now.getFullYear(), month: now.getMonth() + 1 };
    };
    const shift = (value, months) => {
        const year = Number(value.slice(0, 4));
        const index = year * 12 + Number(value.slice(5, 7)) - 1 + months;
        return key(Math.floor(index / 12), (index % 12) + 1);
    };

    const parts = (box) => ({
        from: box.querySelector('[data-mr-from]'),
        to: box.querySelector('[data-mr-to]'),
        text: box.querySelector('[data-mr-text]'),
        toggle: box.querySelector('[data-mr-toggle]'),
    });

    // The button shows the chosen range (from the hidden inputs).
    const sync = (box) => {
        const { from, to, text } = parts(box);
        if (!from.value && !to.value) {
            text.textContent = 'All months';
        } else if (from.value === to.value || !to.value) {
            text.textContent = label(from.value || to.value);
        } else if (!from.value) {
            text.textContent = `Up to ${label(to.value)}`;
        } else {
            text.textContent = `${label(from.value)} – ${label(to.value)}`;
        }
    };

    const close = (box) => {
        box.querySelector('.month-range-panel')?.remove();
        parts(box).toggle.setAttribute('aria-expanded', 'false');
        box.mrState = null;
    };
    const closeAll = (except) => document.querySelectorAll('[data-month-range]').forEach((box) => {
        if (box !== except) {
            close(box);
        }
    });

    const commit = (box, fromValue, toValue) => {
        const { from, to } = parts(box);
        const [first, last] = fromValue && toValue && fromValue > toValue ? [toValue, fromValue] : [fromValue, toValue];
        from.value = first || '';
        to.value = last || '';
        sync(box);
        close(box);
        // One change is enough for the table to reload with both values.
        from.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const draw = (box) => {
        const state = box.mrState;
        const panel = box.querySelector('.month-range-panel');
        const { from, to } = parts(box);
        const start = state.start || from.value;
        const end = state.start ? (state.hover || state.start) : to.value;
        const [low, high] = start && end && start > end ? [end, start] : [start, end];
        const now = today();
        panel.innerHTML = `
            <div class="month-range-head">
                <button type="button" class="btn btn-sm btn-icon" data-mr-year="-1" aria-label="Previous year"><i class="ti ti-chevron-left"></i></button>
                <strong>${state.year}</strong>
                <button type="button" class="btn btn-sm btn-icon" data-mr-year="1" aria-label="Next year"><i class="ti ti-chevron-right"></i></button>
            </div>
            <div class="month-range-grid">${MONTHS.map((name, index) => {
                const value = key(state.year, index + 1);
                const edge = value === low || value === high;
                const between = low && high && value > low && value < high;
                const current = state.year === now.year && index + 1 === now.month;
                return `<button type="button" data-mr-month="${value}" class="${edge ? 'is-edge' : ''} ${between ? 'is-between' : ''} ${current ? 'fw-bold' : ''}">${name}</button>`;
            }).join('')}</div>
            <div class="month-range-hint">${state.start ? `From ${label(state.start)}: now click the last month (or the same month again).` : 'Click the first month, then the last month.'}</div>
            <div class="month-range-presets">
                <button type="button" class="btn btn-xs btn-sm btn-label-secondary" data-mr-preset="this">This month</button>
                <button type="button" class="btn btn-xs btn-sm btn-label-secondary" data-mr-preset="last">Last month</button>
                <button type="button" class="btn btn-xs btn-sm btn-label-secondary" data-mr-preset="three">Last 3 months</button>
                <button type="button" class="btn btn-xs btn-sm btn-label-secondary" data-mr-preset="fy">This FY</button>
                <button type="button" class="btn btn-xs btn-sm btn-label-danger" data-mr-preset="clear">All months</button>
            </div>`;
    };

    const open = (box) => {
        closeAll(box);
        const { from, toggle } = parts(box);
        const panel = document.createElement('div');
        panel.className = 'month-range-panel';
        box.appendChild(panel);
        box.mrState = { year: from.value ? Number(from.value.slice(0, 4)) : today().year, start: null, hover: null };
        toggle.setAttribute('aria-expanded', 'true');
        draw(box);
    };

    document.addEventListener('click', (event) => {
        const box = event.target.closest('[data-month-range]');
        if (!box) {
            closeAll(null);
            return;
        }
        if (event.target.closest('[data-mr-toggle]')) {
            if (box.mrState) {
                close(box);
            } else {
                open(box);
            }
            return;
        }
        const state = box.mrState;
        if (!state) {
            return;
        }
        const year = event.target.closest('[data-mr-year]');
        if (year) {
            state.year += Number(year.dataset.mrYear);
            draw(box);
            return;
        }
        const month = event.target.closest('[data-mr-month]');
        if (month) {
            if (!state.start) {
                state.start = month.dataset.mrMonth;
                draw(box);
            } else {
                commit(box, state.start, month.dataset.mrMonth);
            }
            return;
        }
        const preset = event.target.closest('[data-mr-preset]');
        if (preset) {
            const now = key(today().year, today().month);
            const fyStart = key(today().month >= 4 ? today().year : today().year - 1, 4);
            const ranges = {
                this: [now, now],
                last: [shift(now, -1), shift(now, -1)],
                three: [shift(now, -3), shift(now, -1)],
                fy: [fyStart, now],
                clear: ['', ''],
            };
            commit(box, ...ranges[preset.dataset.mrPreset]);
        }
    });

    // Range follows the mouse after the first click.
    document.addEventListener('mouseover', (event) => {
        const month = event.target.closest?.('[data-mr-month]');
        const box = month?.closest('[data-month-range]');
        if (box?.mrState?.start && box.mrState.hover !== month.dataset.mrMonth) {
            box.mrState.hover = month.dataset.mrMonth;
            draw(box);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeAll(null);
        }
    });

    // Values can change from outside (Clear button, a remembered URL): keep the button text in step.
    window.initMonthRanges = () => document.querySelectorAll('[data-month-range]').forEach(sync);
    document.addEventListener('server-table:shown', window.initMonthRanges);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.initMonthRanges);
    } else {
        window.initMonthRanges();
    }
})();
