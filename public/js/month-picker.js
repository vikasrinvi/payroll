/*
 * Month boxes (<input type="month">) in browsers without a month calendar (Firefox): the box shows
 * "October 2026" and opens a small picker (year ‹ › and the 12 months). The real input stays in the
 * form (hidden) with the same name and value (YYYY-MM), and gets the same input / change events, so
 * forms, auto-submit and filters work as in Chrome. Browsers with their own month calendar are left as they are.
 */
(() => {
    'use strict';

    const probe = document.createElement('input');
    probe.setAttribute('type', 'month');
    if (probe.type === 'month') {
        return;
    }

    const NAMES = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    const parse = (value) => {
        const match = /^(\d{4})-(\d{2})$/.exec(value || '');
        return match ? { year: Number(match[1]), month: Number(match[2]) } : null;
    };
    const format = (year, month) => `${year}-${String(month).padStart(2, '0')}`;
    const label = (value) => {
        const picked = parse(value);
        return picked ? `${NAMES[picked.month - 1]} ${picked.year}` : '';
    };

    let open = null;
    const close = () => {
        if (open) {
            open.panel.remove();
            open.box.setAttribute('aria-expanded', 'false');
            open = null;
        }
    };

    // Under its box (kept there when the page scrolls).
    const place = () => {
        if (!open) {
            return;
        }
        const rect = open.box.getBoundingClientRect();
        open.panel.style.top = `${rect.bottom + window.scrollY + 4}px`;
        open.panel.style.left = `${Math.max(8, Math.min(rect.left + window.scrollX, window.scrollX + document.documentElement.clientWidth - open.panel.offsetWidth - 8))}px`;
    };

    const render = (state) => {
        const { input, panel } = state;
        const current = parse(input.value);
        const min = parse(input.min);
        const max = parse(input.max);
        const out = (month) => {
            const key = state.year * 12 + month;
            return (min && key < min.year * 12 + min.month) || (max && key > max.year * 12 + max.month);
        };
        panel.innerHTML = `<div class="month-picker-head">
                <button type="button" class="btn btn-sm btn-icon btn-text-secondary" data-mp-step="-1" aria-label="Previous year"><i class="ti ti-chevron-left"></i></button>
                <strong>${state.year}</strong>
                <button type="button" class="btn btn-sm btn-icon btn-text-secondary" data-mp-step="1" aria-label="Next year"><i class="ti ti-chevron-right"></i></button>
            </div>
            <div class="month-picker-grid">${NAMES.map((name, index) => {
                const month = index + 1;
                const active = current && current.year === state.year && current.month === month;
                return `<button type="button" class="month-picker-month${active ? ' is-active' : ''}" data-mp-month="${month}" ${out(month) ? 'disabled' : ''}>${name.slice(0, 3)}</button>`;
            }).join('')}</div>
            <div class="month-picker-foot">
                ${input.required ? '' : '<button type="button" class="btn btn-sm btn-text-secondary" data-mp-clear>Clear</button>'}
                <button type="button" class="btn btn-sm btn-text-primary" data-mp-today>This month</button>
            </div>`;
    };

    const pick = (input, box, value) => {
        input.value = value;
        box.querySelector('[data-mp-label]').textContent = label(value) || box.dataset.placeholder;
        box.classList.toggle('is-empty', !value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const toggle = (input, box) => {
        if (open && open.input === input) {
            close();
            return;
        }
        close();
        const today = new Date();
        const current = parse(input.value);
        const panel = document.createElement('div');
        panel.className = 'month-picker-panel';
        const state = { input, box, panel, year: current ? current.year : today.getFullYear() };
        render(state);
        document.body.appendChild(panel);
        box.setAttribute('aria-expanded', 'true');
        open = state;
        place();

        panel.addEventListener('click', (event) => {
            event.stopPropagation();
            const step = event.target.closest('[data-mp-step]');
            const month = event.target.closest('[data-mp-month]');
            if (step) {
                state.year += Number(step.dataset.mpStep);
                render(state);
            } else if (month && !month.disabled) {
                pick(input, box, format(state.year, Number(month.dataset.mpMonth)));
                close();
            } else if (event.target.closest('[data-mp-today]')) {
                pick(input, box, format(today.getFullYear(), today.getMonth() + 1));
                close();
            } else if (event.target.closest('[data-mp-clear]')) {
                pick(input, box, '');
                close();
            }
        });
    };

    const enhance = (input) => {
        if (input.dataset.monthPicker) {
            return;
        }
        input.dataset.monthPicker = '1';
        const box = document.createElement('button');
        box.type = 'button';
        box.className = `${input.className} month-picker-box`.replace(/\bmonth-picker-input\b/, '');
        box.dataset.placeholder = input.getAttribute('placeholder') || '-------- ----';
        box.setAttribute('aria-haspopup', 'dialog');
        box.setAttribute('aria-expanded', 'false');
        box.setAttribute('aria-label', input.getAttribute('aria-label') || 'Month');
        box.disabled = input.disabled;
        box.innerHTML = `<span data-mp-label>${label(input.value) || box.dataset.placeholder}</span><i class="ti ti-calendar"></i>`;
        box.classList.toggle('is-empty', !input.value);
        // A <label for="…"> opens the picker too.
        if (input.id) {
            document.querySelectorAll(`label[for="${CSS.escape(input.id)}"]`).forEach((item) => {
                item.addEventListener('click', (event) => {
                    event.preventDefault();
                    box.focus();
                });
            });
        }
        input.classList.add('month-picker-input');
        input.insertAdjacentElement('afterend', box);
        box.addEventListener('click', (event) => {
            event.stopPropagation();
            toggle(input, box);
        });
        // Value set by a script (e.g. a filter reset): show it.
        input.addEventListener('change', () => {
            box.querySelector('[data-mp-label]').textContent = label(input.value) || box.dataset.placeholder;
            box.classList.toggle('is-empty', !input.value);
        });
    };

    const scan = (root) => {
        (root.querySelectorAll ? root : document).querySelectorAll('input[type="month"]').forEach(enhance);
    };

    document.addEventListener('click', close);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            close();
        }
    });
    window.addEventListener('resize', place);
    document.addEventListener('scroll', place, true);
    // Pages and modals loaded by AJAX bring new month boxes.
    new MutationObserver((records) => {
        records.forEach((record) => record.addedNodes.forEach((node) => {
            if (node.nodeType === 1) {
                if (node.matches('input[type="month"]')) {
                    enhance(node);
                } else {
                    scan(node);
                }
            }
        }));
        if (open && !document.body.contains(open.box)) {
            close();
        }
    }).observe(document.documentElement, { childList: true, subtree: true });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => scan(document));
    } else {
        scan(document);
    }
})();
