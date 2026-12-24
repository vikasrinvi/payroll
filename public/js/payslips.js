/* Payroll → Payslips: one Print button — the ticked payslips, or (none ticked) all that match — in one PDF. */
(() => {
    'use strict';

    // Ticked payslip ids; kept while paging, searching and filtering.
    let ticked = new Set();

    const panel = () => document.querySelector('[data-payslip-print]');
    const tableRoot = () => document.querySelector('[data-server-table="payslips"]');

    const printUrl = (extra) => {
        const box = panel();
        const params = new URLSearchParams();
        box.querySelectorAll('[data-print-option]').forEach((select) => params.set(select.dataset.printOption, select.value));
        box.querySelectorAll('[data-print-check]').forEach((check) => {
            if (check.checked) {
                params.set(check.dataset.printCheck, '1');
            }
        });
        extra(params);
        return `${box.dataset.printUrl}?${params}`;
    };

    const open = (url) => window.open(url, '_blank', 'noopener');

    const refresh = () => {
        const box = panel();
        const root = tableRoot();
        if (!box || !root) {
            return;
        }
        const boxes = Array.from(root.querySelectorAll('[data-st-row-select]'));
        boxes.forEach((input) => {
            input.checked = ticked.has(input.value);
            input.closest('tr')?.classList.toggle('table-active', input.checked);
        });
        const all = root.querySelector('[data-st-select-all]');
        if (all) {
            const on = boxes.filter((input) => input.checked).length;
            all.checked = boxes.length > 0 && on === boxes.length;
            all.indeterminate = on > 0 && on < boxes.length;
        }
        const count = ticked.size;
        box.querySelector('[data-print-ticked-label]').textContent = count
            ? `${count} payslip${count === 1 ? '' : 's'} ticked`
            : 'No payslip ticked';
        box.querySelector('[data-print-untick]').disabled = count === 0;
        // Ticked ones if any; otherwise all that match the search / filters.
        const total = Number(root.querySelector('[data-st-foot]')?.dataset.total || 0);
        const button = box.querySelector('[data-print]');
        button.disabled = count === 0 && total === 0;
        box.querySelector('[data-print-label]').textContent = count ? `Print ticked (${count})` : `Print all (${total})`;
    };

    document.addEventListener('change', (event) => {
        const { target } = event;
        // "Payslip details" makes each payslip taller: 2 on a page when ticked, 3 when not.
        if (target.matches('[data-payslip-print] [data-print-check="details"]')) {
            const perPage = target.closest('[data-payslip-print]').querySelector('[data-print-option="slips_per_page"]');
            if (perPage) {
                perPage.value = target.checked ? perPage.dataset.details : perPage.dataset.plain;
            }
            return;
        }
        if (target.matches('[data-server-table="payslips"] [data-st-row-select]')) {
            if (target.checked) {
                ticked.add(target.value);
            } else {
                ticked.delete(target.value);
            }
            refresh();
        } else if (target.matches('[data-server-table="payslips"] [data-st-select-all]')) {
            tableRoot().querySelectorAll('[data-st-row-select]').forEach((input) => {
                if (target.checked) {
                    ticked.add(input.value);
                } else {
                    ticked.delete(input.value);
                }
            });
            refresh();
        }
    });

    document.addEventListener('server-table:shown', (event) => {
        if (event.target.matches?.('[data-server-table="payslips"]')) {
            refresh();
        }
    });

    document.addEventListener('click', (event) => {
        const box = panel();
        if (!box) {
            return;
        }
        const one = event.target.closest('[data-payslip-one]');
        if (one) {
            // The row's own payslip, on the paper chosen above.
            event.preventDefault();
            open(printUrl((params) => params.append('ids[]', one.dataset.payslipOne)));
            return;
        }
        if (event.target.closest('[data-print]')) {
            const max = Number(box.dataset.max || 0);
            if (ticked.size) {
                if (max && ticked.size > max) {
                    window.showPayrollToast?.(`At most ${max} payslips in one print.`, 'danger');
                    return;
                }
                open(printUrl((params) => ticked.forEach((id) => params.append('ids[]', id))));
                return;
            }
            const root = tableRoot();
            const total = Number(root.querySelector('[data-st-foot]')?.dataset.total || 0);
            if (max && total > max) {
                window.showPayrollToast?.(`${total} payslips match; at most ${max} in one print. Narrow the employee ID range or the months.`, 'danger');
                return;
            }
            open(printUrl((params) => params.set('table', root.getAttribute('data-state') || '')));
            return;
        }
        if (event.target.closest('[data-print-untick]')) {
            ticked.clear();
            refresh();
        }
    });

    window.initPayslips = () => {
        ticked = new Set();
        refresh();
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.initPayslips);
    } else {
        window.initPayslips();
    }
})();
