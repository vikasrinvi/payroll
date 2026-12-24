/*
 * App shell: AJAX page loads, AJAX form saves, toasts, confirmation popups and payslip printing.
 */
(() => {
    'use strict';

    const content = document.getElementById('ajax-content');
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const loader = document.getElementById('app-loader');
    const PAYSLIP_PRINT_CSS = '@page{size:A4;margin:12mm 8mm 8mm;@top-right{content:\"Page \" counter(page) \" of \" counter(pages);font-family:Arial,Helvetica,sans-serif;font-size:9px;color:#555}}body{background:#fff;padding:0}.keka-payslip{max-width:960px;margin:0 auto;font-size:10px;padding:0}.keka-payslip-top{margin-bottom:10px}.keka-payslip h2{font-size:20px;margin-bottom:8px}.keka-payslip-logo{max-height:42px;max-width:140px}.keka-employee-name{font-size:12px;margin-bottom:8px;padding-bottom:5px}.keka-info-grid{gap:5px 12px;margin-bottom:10px;padding-bottom:7px}.keka-info-grid label{font-size:9px;margin-bottom:1px}.keka-info-grid span{font-size:10px}.keka-section-title{font-size:12px;margin-bottom:8px;padding-bottom:5px}.keka-salary-columns{gap:14px;margin-bottom:10px}.keka-salary-panel + .keka-salary-panel{padding-left:14px}.keka-salary-panel h5{font-size:11px;margin:7px 0 4px}.keka-line{line-height:1.25;gap:8px}.keka-net-box{margin:10px 0 6px;padding:7px 10px}.keka-net-box .keka-line{font-size:11px}.keka-note{margin-bottom:8px}.keka-footer{font-size:9px;margin-top:8px}@media print{.payslip-actions{display:none!important}}';

    // Sr. No. of the rows a sheet shows: 1, 2, 3… in their order (by sequence number), counted again after a filter.
    window.renumberSerials = (scope) => {
        let serial = 0;
        (scope || document).querySelectorAll('[data-serial]').forEach((cell) => {
            if (!cell.closest('tr')?.classList.contains('d-none')) {
                serial += 1;
                cell.textContent = cell.hasAttribute('data-serial-dot') ? `${serial}.` : String(serial);
            }
        });
    };

    // The overlay shows only when a request is slow, so quick page loads don't flash the screen.
    let loaderTimer = null;
    const showLoader = () => {
        window.clearTimeout(loaderTimer);
        loaderTimer = window.setTimeout(() => loader?.classList.add('is-active'), 300);
    };
    const hideLoader = () => {
        window.clearTimeout(loaderTimer);
        loader?.classList.remove('is-active');
    };

    /*
     * Common "Are you sure?" popup for critical actions (SweetAlert2).
     * options: title, text, irreversible (adds "This cannot be undone."), confirmText, icon.
     * Resolves true only when the person presses the confirm button.
     */
    window.payrollConfirm = (options = {}) => {
        if (!window.Swal) {
            return Promise.resolve(window.confirm([options.title, options.text].filter(Boolean).join('\n\n')));
        }
        const body = document.createElement('div');
        const text = document.createElement('p');
        text.className = 'mb-0';
        text.textContent = options.text || '';
        body.appendChild(text);
        if (options.irreversible) {
            const note = document.createElement('div');
            note.className = 'payroll-confirm-irreversible mt-3';
            note.innerHTML = '<i class="ti ti-alert-triangle me-1"></i>';
            note.appendChild(document.createTextNode(window.payrollText('confirm_irreversible')));
            body.appendChild(note);
        }

        return window.Swal.fire({
            title: options.title || window.payrollText('confirm_title'),
            html: body,
            icon: options.icon || (options.irreversible ? 'warning' : 'question'),
            showCancelButton: true,
            focusCancel: true,
            reverseButtons: true,
            confirmButtonText: options.confirmText || window.payrollText('confirm_yes'),
            cancelButtonText: window.payrollText('confirm_cancel'),
            buttonsStyling: false,
            allowOutsideClick: false,
            allowEscapeKey: false,
            customClass: {
                popup: 'payroll-confirm',
                confirmButton: `btn ${options.irreversible ? 'btn-danger' : 'btn-primary'} ms-2`,
                cancelButton: 'btn btn-label-secondary',
            },
        }).then((result) => !!result.isConfirmed);
    };

    // Ask on a form marked data-confirm; it is submitted again only after "yes".
    const confirmForm = (form, submitter) => window.payrollConfirm({
        title: form.getAttribute('data-confirm-title'),
        text: form.getAttribute('data-confirm'),
        irreversible: form.hasAttribute('data-confirm-irreversible'),
        confirmText: form.getAttribute('data-confirm-button'),
    }).then((yes) => {
        if (!yes) {
            return;
        }
        form.dataset.confirmed = '1';
        if (form.requestSubmit) {
            form.requestSubmit(submitter?.form === form ? submitter : undefined);
        } else {
            form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
        }
    });

    const showToast = (message, type = 'primary') => {
        const el = document.createElement('div');
        el.className = `toast align-items-center text-bg-${type} border-0 show mb-2`;
        el.setAttribute('role', 'alert');
        el.innerHTML = '<div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
        el.querySelector('.toast-body').textContent = message;
        document.getElementById('toast-area').appendChild(el);
        // An error stays until it is closed: it may arrive after the user went to another page.
        if (type !== 'danger') {
            window.setTimeout(() => el.remove(), 3500);
        }
        el.querySelector('.btn-close').addEventListener('click', () => el.remove());
    };

    window.showPayrollToast = showToast;
    window.loadPayrollPage = (url) => loadPage(url, false);

    const handleUnauthorized = (response) => {
        if (![401, 403, 419].includes(response.status)) {
            return false;
        }
        if (response.status === 403) {
            const logoutForm = document.getElementById('logout-form');
            if (logoutForm) {
                logoutForm.submit();
                return true;
            }
        }
        window.location.href = '/login';
        return true;
    };

    // ONE side-menu entry lights up: the one whose address is the page's, else the longest one the page's
    // address starts with (/payroll/quick-adjust → Salary Register "/payroll", not Payslips "/payroll/payslips").
    const setActiveLink = (url) => {
        const menu = document.getElementById('layout-menu') || document;
        menu.querySelectorAll('.menu-item').forEach((item) => item.classList.remove('active', 'open'));
        const path = new URL(url, window.location.href).pathname.replace(/\/+$/, '') || '/';
        let best = null;
        let bestLength = -1;
        menu.querySelectorAll('.menu-item a[data-ajax-link]').forEach((link) => {
            const linkPath = new URL(link.href, window.location.href).pathname.replace(/\/+$/, '') || '/';
            const matches = path === linkPath || (linkPath !== '/' && path.startsWith(`${linkPath}/`));
            if (matches && linkPath.length > bestLength) {
                best = link;
                bestLength = linkPath.length;
            }
        });
        let item = best?.closest('.menu-item');
        item?.classList.add('active');
        // A sub-entry (e.g. Leaves → Applied Leaves) also opens and marks its group.
        while ((item = item?.parentElement?.closest('.menu-item'))) {
            item.classList.add('active', 'open');
        }
    };

    /*
     * Filters where several options can be picked (<select multiple class="js-multi-filter">):
     * shown as chips; nothing picked means "all". Pages listen to the usual "change" event.
     */
    window.initMultiFilters = (scope = document) => {
        if (!window.jQuery?.fn.select2) {
            return;
        }
        $(scope).find('select.js-multi-filter').each((index, select) => {
            const $select = $(select);
            if ($select.data('select2')) {
                $select.select2('destroy');
            }
            $select.select2({
                width: '100%',
                placeholder: select.getAttribute('data-placeholder') || '',
                closeOnSelect: false,
                allowClear: true,
                // Inside a modal: .modal-content (moves with a scrolled form), not the scrolling .modal.
                dropdownParent: $select.closest('.modal-content').length ? $select.closest('.modal-content') : $(document.body),
            });
        });
    };

    // Each page script exposes an init function; run whichever this page needs.
    const initCurrentPage = () => {
        window.initMultiFilters();
        ['initEmployeePickers', 'initEmployeeSheet', 'initReportBuilder', 'initServerTables', 'initDashboard', 'initAttendanceFilters', 'initQuickSalary', 'initQuickEmployee', 'initQuickAdjust', 'initPayslips', 'initEmployeeBulk', 'initMonthRanges', 'initCompanyStyle']
            .forEach((name) => {
                if (typeof window[name] === 'function') {
                    window[name]();
                }
            });
        window.applyAllCategoryLocks?.();
    };

    const cleanupOpenModals = () => {
        document.querySelectorAll('.modal.show').forEach((modal) => bootstrap.Modal.getInstance(modal)?.hide());
        document.querySelectorAll('.modal-backdrop').forEach((backdrop) => backdrop.remove());
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('overflow');
        document.body.style.removeProperty('padding-right');
    };

    // Clicking another link while a page is loading cancels the older request, so it can't overwrite the newer page.
    let pageRequest = null;
    const loadPage = (url, push) => {
        pageRequest?.abort();
        pageRequest = new AbortController();
        showLoader();
        content.classList.add('is-page-loading');
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: pageRequest.signal })
            .then((response) => {
                if (handleUnauthorized(response)) {
                    return '';
                }
                // The app's scripts changed since this tab opened: load the page in full, so the new
                // page does not run with the old scripts (e.g. a button they would never turn on).
                const version = response.headers.get('X-Asset-Version');
                if (version && window.PAYROLL_ASSET_VERSION && version !== window.PAYROLL_ASSET_VERSION) {
                    window.location.href = url;
                    return '';
                }
                return response.text();
            })
            .then((html) => {
                if (!html) {
                    return;
                }
                clearTooltips();
                content.innerHTML = html;
                content.classList.remove('is-page-loading');
                hideLoader();
                if (push) {
                    window.history.pushState({ url }, '', url);
                    window.scrollTo(0, 0);
                }
                setActiveLink(url);
                initCurrentPage();
            })
            .catch((error) => {
                if (error.name === 'AbortError') {
                    return;
                }
                content.classList.remove('is-page-loading');
                hideLoader();
                showToast(window.payrollText('page_load_failed'), 'danger');
            });
    };

    /*
     * Sort by heading (table[data-sortable]): a click on a heading sorts the rows by that column (again:
     * the other way). Boxes in cells sort by what is typed / picked; amounts as numbers; empty last.
     * The paysheet (cells with data-col / data-line) sorts by the heading line clicked, e.g. DA or Net Payable.
     * Rows marked data-sort-fixed (e.g. new rows) stay on top; Sr. No. counts 1, 2, 3 again.
     */
    const sortText = (node) => {
        if (!node) {
            return '';
        }
        const field = node.matches?.('input, select, textarea') ? node
            : node.querySelector('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), select, textarea');
        if (field) {
            return (field.tagName === 'SELECT' ? (field.selectedOptions[0]?.text || '') : field.value).trim();
        }
        // The Sr. No. in front of a name ("1.") is not part of what is sorted.
        let source = node;
        if (node.querySelector?.('[data-serial]')) {
            source = node.cloneNode(true);
            source.querySelectorAll('[data-serial]').forEach((serial) => serial.remove());
        }
        return (source.textContent || '').replace(/\s+/g, ' ').trim();
    };
    const sortNumber = (text) => {
        const plain = text.replace(/[₹,\s]/g, '').replace(/^\((.*)\)$/, '-$1');
        return /^-?\d+(\.\d+)?$/.test(plain) ? parseFloat(plain) : null;
    };
    // Column number of a heading, counting the cells before it (colspan / rowspan of the rows above included).
    const headingColumn = (th) => {
        const rows = Array.from(th.closest('thead').rows);
        const taken = [];
        for (let r = 0; r < rows.length; r += 1) {
            let col = 0;
            for (const cell of rows[r].cells) {
                while (taken[r]?.[col]) {
                    col += 1;
                }
                if (cell === th) {
                    return col;
                }
                for (let dr = 0; dr < (cell.rowSpan || 1); dr += 1) {
                    taken[r + dr] = taken[r + dr] || [];
                    for (let dc = 0; dc < (cell.colSpan || 1); dc += 1) {
                        taken[r + dr][col + dc] = true;
                    }
                }
                col += cell.colSpan || 1;
            }
        }
        return -1;
    };
    window.sortTableBy = (table, valueOf, direction) => {
        const body = table.tBodies[0];
        if (!body) {
            return;
        }
        const rows = Array.from(body.rows);
        const fixed = rows.filter((row) => row.matches('[data-sort-fixed], .quick-employee-new, template'));
        const sortable = rows.filter((row) => !fixed.includes(row) && row.cells.length > 1);
        const keyed = sortable.map((row, position) => {
            const text = valueOf(row);
            return { row, position, text, number: sortNumber(text) };
        });
        const numeric = keyed.every((item) => item.text === '' || item.number !== null);
        keyed.sort((a, b) => {
            if (a.text === '' || b.text === '') {
                return a.text === b.text ? a.position - b.position : (a.text === '' ? 1 : -1);
            }
            const result = numeric ? a.number - b.number : a.text.localeCompare(b.text, undefined, { numeric: true, sensitivity: 'base' });
            return (result || a.position - b.position) * (result ? direction : 1);
        });
        const others = rows.filter((row) => !fixed.includes(row) && !sortable.includes(row));
        [...fixed, ...keyed.map((item) => item.row), ...others].forEach((row) => body.appendChild(row));
        // Paysheet SL No. and the sheets' Sr. No. count again in the new order.
        let serial = 0;
        keyed.forEach(({ row }) => {
            const sl = row.querySelector('[data-col="sl"] [data-line="0"]');
            if (sl) {
                serial += 1;
                sl.textContent = String(serial);
            }
        });
        window.renumberSerials?.(table);
    };
    document.addEventListener('click', (event) => {
        const th = event.target.closest('table[data-sortable] thead th');
        if (!th || event.target.closest('input, button, a, select, label, .dropdown-menu, [data-no-sort]') || th.hasAttribute('data-no-sort')) {
            return;
        }
        const table = th.closest('table');
        let valueOf;
        let id;
        if (th.hasAttribute('data-col')) {
            // Paysheet: the line of the heading clicked (or its first line).
            const key = th.getAttribute('data-col');
            const line = event.target.closest('[data-line]')?.getAttribute('data-line') || '0';
            id = `${key}:${line}`;
            valueOf = (row) => sortText(row.querySelector(`td[data-col="${key}"] [data-line="${line}"]`));
        } else {
            const column = headingColumn(th);
            if (column < 0 || sortText(th) === '') {
                return;
            }
            id = String(column);
            valueOf = (row) => sortText(row.cells[column]);
        }
        const direction = table.dataset.sortBy === id && table.dataset.sortDir === 'asc' ? -1 : 1;
        table.dataset.sortBy = id;
        table.dataset.sortDir = direction === 1 ? 'asc' : 'desc';
        table.querySelectorAll('thead [data-sort-dir]').forEach((node) => node.removeAttribute('data-sort-dir'));
        const marker = th.hasAttribute('data-col') ? (event.target.closest('[data-line]') || th.querySelector('[data-line]') || th) : th;
        marker.setAttribute('data-sort-dir', table.dataset.sortDir);
        window.sortTableBy(table, valueOf, direction);
    });

    /*
     * Salary Register → Untransfer (once): 1) the user's own email + password in a window, checked on the
     * server; 2) a confirm popup; OK untransfers (same saving as the row's other buttons), Cancel does nothing.
     */
    let untransferButton = null;
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-untransfer]');
        const modalEl = document.getElementById('untransferAuthModal');
        if (!button || !modalEl) {
            return;
        }
        untransferButton = button;
        const form = modalEl.querySelector('[data-untransfer-auth]');
        form.reset();
        form.querySelector('[data-untransfer-error]').textContent = '';
        form.querySelector('[data-untransfer-name]').textContent = button.dataset.who || `the salary of ${button.dataset.name || ''}`;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        modalEl.addEventListener('shown.bs.modal', () => form.elements.email.focus(), { once: true });
    });
    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-untransfer-auth]');
        if (!form) {
            return;
        }
        event.preventDefault();
        const button = untransferButton;
        const error = form.querySelector('[data-untransfer-error]');
        const check = form.querySelector('[data-untransfer-check]');
        if (!button) {
            return;
        }
        error.textContent = '';
        check.disabled = true;
        let verified = false;
        try {
            const response = await fetch(button.dataset.verifyUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
                // Untransfer All also sends its month.
                body: JSON.stringify({ email: form.elements.email.value, password: form.elements.password.value, month: button.dataset.month || undefined }),
            });
            const body = await response.json().catch(() => ({}));
            if (response.ok) {
                verified = true;
            } else {
                error.textContent = body.errors ? Object.values(body.errors).flat()[0] : (response.status === 429 ? 'Too many tries; wait a minute.' : (body.message || 'Could not check the login.'));
            }
        } catch (e) {
            error.textContent = 'Could not check the login.';
        } finally {
            check.disabled = false;
            form.elements.password.value = '';
        }
        if (!verified) {
            return;
        }
        bootstrap.Modal.getInstance(document.getElementById('untransferAuthModal'))?.hide();
        const confirmed = await window.payrollConfirm({
            title: button.dataset.month ? 'Untransfer all these salaries?' : 'Untransfer this salary?',
            text: button.dataset.confirmText || `${button.dataset.name}: ₹${button.dataset.amount} goes back to not transferred. Its amounts, payslip, loan EMIs and corrections stay exactly as paid, and it can then only be transferred again. This can be done only once for this salary.`,
            icon: 'warning',
            confirmText: 'Yes, untransfer',
        });
        if (!confirmed) {
            return;
        }
        // Saved like the row's other buttons (PUT, then the register refreshes with the message).
        const action = document.createElement('form');
        action.method = 'POST';
        action.action = button.dataset.untransferUrl;
        action.setAttribute('data-ajax-form', '');
        action.className = 'd-none';
        action.innerHTML = `<input type="hidden" name="_token" value="${token}"><input type="hidden" name="_method" value="PUT">`;
        (button.closest('td') || button.parentElement).appendChild(action);
        action.requestSubmit();
    });

    /*
     * Employee Category decides PF / ESIC: for a category with PF (or ESIC) off, the employee's PF / ESIC box is
     * covered by a locked "No PF — set by category" box. The employee's own choice stays underneath (sent as it
     * is, not lost), so moving to another category or switching the category back brings it back.
     * Employee form (name="…") and Quick Employee rows (data-qe-field="…") alike.
     */
    const categorySwitches = () => {
        try {
            return JSON.parse(document.querySelector('[data-category-switches]')?.textContent || '{}');
        } catch (error) {
            return {};
        }
    };
    const lockField = (field, locked, text) => {
        const holder = field.closest('td') || field.parentElement;
        // A select made pretty by select2 has its own box next to it (found wherever it is among the siblings).
        const select2 = Array.from(field.parentElement.children).find((child) => child !== field && child.classList.contains('select2')) || null;
        let cover = holder.querySelector(`[data-category-lock="${field.dataset.qeField || field.name}"]`);
        if (locked && !cover) {
            cover = document.createElement('div');
            cover.className = `${field.classList.contains('form-select-sm') || field.closest('td') ? 'form-control form-control-sm' : 'form-control'} bg-light text-muted text-truncate`;
            cover.setAttribute('data-category-lock', field.dataset.qeField || field.name);
            (select2 || field).insertAdjacentElement('afterend', cover);
        }
        if (cover) {
            cover.textContent = text;
            cover.title = text;
            cover.classList.toggle('d-none', !locked);
        }
        field.classList.toggle('d-none', locked);
        select2?.classList.toggle('d-none', locked);
    };
    window.applyCategoryLock = (scope) => {
        const switches = categorySwitches();
        const category = scope.querySelector('[name="employee_category_id"], [data-qe-field="employee_category_id"]');
        if (!category) {
            return;
        }
        const picked = switches[category.value] || null;
        // The numbers that only go with PF / ESIC are hidden in the form while it is locked (kept as they are).
        const related = { pf: ['pf_member_id', 'uan_number', 'eps_applicable'], esic: ['esic_ip_number'] };
        [['pf_rule_id', 'pf', 'No PF'], ['esic_applicable', 'esic', 'No ESIC']].forEach(([name, key, label]) => {
            const field = scope.querySelector(`[name="${name}"]:not([type="hidden"]), [data-qe-field="${name}"]`);
            const locked = !!picked && picked[key] === false;
            if (field) {
                lockField(field, locked, `${label} — set by category: ${picked?.name || ''}`);
            }
            if (!scope.matches('[data-qe-row]')) {
                related[key].forEach((other) => {
                    scope.querySelector(`[name="${other}"]:not([type="hidden"])`)?.closest('[class*="col-"]')?.classList.toggle('category-hidden', locked);
                });
            }
        });
    };
    const applyAllCategoryLocks = (root = document) => {
        root.querySelectorAll('[data-qe-row]').forEach((row) => window.applyCategoryLock(row));
        root.querySelectorAll('form').forEach((form) => {
            if (form.querySelector('[name="employee_category_id"]')) {
                window.applyCategoryLock(form);
            }
        });
    };
    window.jQuery?.(document).on('change', '[name="employee_category_id"], [data-qe-field="employee_category_id"]', (event) => {
        window.applyCategoryLock(event.currentTarget.closest('[data-qe-row]') || event.currentTarget.closest('form'));
    });
    // The employee form is filled when it opens (add or edit): lock after that.
    document.addEventListener('shown.bs.modal', (event) => applyAllCategoryLocks(event.target));
    window.applyAllCategoryLocks = applyAllCategoryLocks;

    // Statutory Rules → Professional Tax: only the picked state's heading and slabs.
    document.addEventListener('change', (event) => {
        const pick = event.target.closest('[data-pt-state]');
        if (!pick) {
            return;
        }
        pick.closest('[data-pt-slabs]').querySelectorAll('[data-pt-row]').forEach((row) => {
            row.classList.toggle('d-none', pick.value !== '' && row.getAttribute('data-pt-row') !== pick.value);
        });
    });

    // A list row with data-row-href (e.g. a department / grade / category with its employees) opens that
    // link when clicked anywhere but its buttons, links, boxes or Actions cell; Ctrl / ⌘ + click opens a new tab.
    document.addEventListener('click', (event) => {
        const row = event.target.closest('tr[data-row-href]');
        if (!row || event.target.closest('a, button, input, select, textarea, label, form, .dropdown-menu, [data-bs-toggle]')
            || event.target.closest('td') === row.lastElementChild && row.lastElementChild.querySelector('button, form, a')
            || window.getSelection()?.toString()) {
            return;
        }
        const url = row.getAttribute('data-row-href');
        if (event.ctrlKey || event.metaKey) {
            window.open(url, '_blank');
            return;
        }
        loadPage(url, true);
    });

    /*
     * Filter forms (data-ajax-get): search waits until typing stops, a filter applies when picked.
     * With data-ajax-target="#id" only that part of the page is swapped, so the search box keeps
     * focus while typing; older requests are cancelled. The URL keeps the filters.
     */
    let filterTimer = null;
    let filterRequest = null;
    const loadFiltered = (form) => {
        window.clearTimeout(filterTimer);
        loadRegion(`${form.action}?${new URLSearchParams(new FormData(form)).toString()}`, form.getAttribute('data-ajax-target'));
    };
    // Loads a URL and swaps only the part matching selector (a list); its loader shows on that part only.
    const loadRegion = (url, selector) => {
        const target = selector ? document.querySelector(selector) : null;
        if (!target) {
            loadPage(url, true);
            return;
        }
        filterRequest?.abort();
        filterRequest = new AbortController();
        target.classList.add('is-loading');
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: filterRequest.signal })
            .then((response) => (handleUnauthorized(response) ? '' : response.text()))
            .then((html) => {
                const doc = html ? new DOMParser().parseFromString(html, 'text/html') : null;
                const fresh = doc ? doc.querySelector(selector) : null;
                if (!fresh) {
                    return;
                }
                target.replaceWith(fresh);
                // Parts of the page that follow the same filter (data-ajax-follow), e.g. the register's checklist.
                document.querySelectorAll('[data-ajax-follow]').forEach((part) => {
                    const freshPart = part.id ? doc.getElementById(part.id) : null;
                    if (freshPart) {
                        part.replaceWith(freshPart);
                    }
                });
                window.history.replaceState({ url }, '', url);
                initCurrentPage();
            })
            .catch((error) => {
                if (error.name !== 'AbortError') {
                    target.classList.remove('is-loading');
                    showToast(window.payrollText('page_load_failed'), 'danger');
                }
            });
    };
    document.addEventListener('input', (event) => {
        const form = event.target.closest('form[data-ajax-get]');
        if (form && event.target.matches('input[type="search"], input[type="text"]')) {
            window.clearTimeout(filterTimer);
            filterTimer = window.setTimeout(() => loadFiltered(form), window.PAYROLL_SEARCH_DELAY || 450);
        }
    });
    // jQuery also hears select2's change (multi-select filters), not only the browser's.
    $(document).on('change', 'form[data-ajax-get] select, form[data-ajax-get] input[type="month"], form[data-ajax-get] input[type="date"]', (event) => {
        loadFiltered(event.currentTarget.form);
    });

    /*
     * Tables with a column chooser and print (data-col-table="<key>"): cells carry data-col,
     * checkboxes data-col-toggle. The choice is remembered in this browser per table key.
     */
    const colStoreKey = (table) => `payroll-columns:${table.getAttribute('data-col-table')}`;
    // One line of a stacked column (e.g. DA under Basic / DA / Other Allow.): heading, every row and the total.
    const showLine = (table, key, index, visible) => {
        table.querySelectorAll(`[data-col="${key}"] [data-line="${index}"]`).forEach((line) => line.classList.toggle('d-none', !visible));
    };
    const showColumn = (table, key, visible) => {
        table.querySelectorAll(`[data-col="${key}"]`).forEach((cell) => cell.classList.toggle('d-none', !visible));
        table.querySelector(`[data-line-toggles="${key}"]`)?.classList.toggle('is-off', !visible);
        // A band heading (Earnings…) spans its columns that are shown; hidden when none is.
        table.querySelectorAll('[data-band]').forEach((band) => {
            const shown = band.dataset.band.split(' ').filter((col) => {
                const head = table.querySelector(`thead th[data-col="${col}"]`);
                return head && !head.classList.contains('d-none');
            }).length;
            band.colSpan = Math.max(1, shown);
            band.classList.toggle('d-none', shown === 0);
        });
    };
    const saveColumns = (table) => {
        const chosen = {};
        table.querySelectorAll('[data-col-toggle]').forEach((box) => {
            chosen[box.getAttribute('data-col-toggle')] = box.checked;
        });
        table.querySelectorAll('[data-line-toggle]').forEach((box) => {
            chosen[`line:${box.getAttribute('data-line-toggle')}`] = box.checked;
        });
        try {
            localStorage.setItem(colStoreKey(table), JSON.stringify(chosen));
        } catch (error) {
            // Storage blocked: the choice just lasts until the page closes.
        }
    };
    window.applyColumnPrefs = (root = document) => {
        restorePaper(root);
        root.querySelectorAll('[data-col-table]').forEach((table) => {
            let chosen = null;
            try {
                chosen = JSON.parse(localStorage.getItem(colStoreKey(table)) || 'null');
            } catch (error) {
                chosen = null;
            }
            table.querySelectorAll('[data-col-toggle]').forEach((box) => {
                const key = box.getAttribute('data-col-toggle');
                if (chosen && key in chosen) {
                    box.checked = !!chosen[key];
                }
                showColumn(table, key, box.checked);
            });
            table.querySelectorAll('[data-line-toggle]').forEach((box) => {
                const [key, index] = box.getAttribute('data-line-toggle').split(':');
                if (chosen && `line:${key}:${index}` in chosen) {
                    box.checked = !!chosen[`line:${key}:${index}`];
                }
                showLine(table, key, index, box.checked);
            });
        });
    };
    document.addEventListener('change', (event) => {
        const box = event.target.closest('[data-col-toggle]');
        const table = box?.closest('[data-col-table]');
        if (!table) {
            return;
        }
        showColumn(table, box.getAttribute('data-col-toggle'), box.checked);
        saveColumns(table);
    });
    document.addEventListener('change', (event) => {
        const box = event.target.closest('[data-line-toggle]');
        const table = box?.closest('[data-col-table]');
        if (!table) {
            return;
        }
        const [key, index] = box.getAttribute('data-line-toggle').split(':');
        showLine(table, key, index, box.checked);
        // Every line of a column unticked: the column itself goes; ticking one again brings it back.
        const lineBoxes = Array.from(table.querySelectorAll(`[data-line-toggle^="${key}:"]`));
        const columnBox = table.querySelector(`[data-col-toggle="${key}"]`);
        const anyLine = lineBoxes.some((line) => line.checked);
        if (columnBox && columnBox.checked !== anyLine) {
            columnBox.checked = anyLine;
            showColumn(table, key, anyLine);
            table.querySelector(`[data-line-toggles="${key}"]`)?.classList.remove('is-off');
        }
        saveColumns(table);
    });
    // Payroll run paysheet: reload it with the "Paysheet details" tick and the Emp. Code From / To range.
    // clear: 'range' empties the code range and category; 'filters' the Filters panel; 'all' (Reset) goes back
    // to how the sheet opens (default category, nothing else).
    let paysheetLoad = 0;
    const reloadPaysheet = (table, clear = '') => {
        const box = table.querySelector('[data-paysheet-details]');
        const range = table.querySelector('[data-paysheet-range]');
        const url = new URL(table.getAttribute('data-paysheet-url'), window.location.href);
        if (box?.checked) {
            url.searchParams.set('details', '1');
        }
        if (clear !== 'all') {
            ['from', 'to', 'category'].forEach((name) => {
                const value = clear === 'range' || clear === true ? '' : (range?.elements[name]?.value || '').trim();
                // The category is always sent: empty = all categories (not sent = the default one).
                if (value || name === 'category') {
                    url.searchParams.set(name, value);
                }
            });
            const searching = (table.querySelector('[data-paysheet-search]')?.value || '').trim();
            if (searching) {
                url.searchParams.set('f_search', searching);
            }
            // Filters panel (bank, PF, ESIC, department, dates…): only those in use.
            if (clear !== 'filters') {
                const filters = table.querySelector('[data-paysheet-filters]');
                new FormData(filters || undefined).forEach((value, name) => {
                    if (String(value).trim() !== '') {
                        url.searchParams.set(name, String(value).trim());
                    }
                });
            }
        }
        const holder = table.parentElement;
        // Only the latest reload counts (typing in Search starts one after another).
        paysheetLoad += 1;
        const thisLoad = paysheetLoad;
        table.querySelectorAll('[data-paysheet-details], [data-paysheet-range] input, [data-paysheet-range] button, [data-paysheet-category]').forEach((input) => { input.disabled = true; });
        return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((response) => (handleUnauthorized(response) ? '' : (response.ok ? response.text() : Promise.reject(response))))
            .then((html) => {
                if (html && thisLoad === paysheetLoad) {
                    // Search keeps what is being typed and the cursor.
                    const search = holder.querySelector('[data-paysheet-search]');
                    const typing = search && document.activeElement === search;
                    const typed = search ? search.value : '';
                    holder.innerHTML = html;
                    window.applyColumnPrefs(holder);
                    if (typing) {
                        const fresh = holder.querySelector('[data-paysheet-search]');
                        fresh.value = typed;
                        fresh.focus();
                        fresh.setSelectionRange(typed.length, typed.length);
                    }
                }
            })
            .catch(() => {
                table.querySelectorAll('[data-paysheet-details], [data-paysheet-range] input, [data-paysheet-range] button, [data-paysheet-category]').forEach((input) => { input.disabled = false; });
                showToast(window.payrollText('page_load_failed'), 'danger');
                return Promise.reject();
            });
    };
    // Search: the sheet follows a moment after typing stops (at once with Enter).
    let paysheetSearchTimer = null;
    const searchPaysheet = (input, wait) => {
        const holder = input.closest('[data-col-table]')?.parentElement;
        window.clearTimeout(paysheetSearchTimer);
        paysheetSearchTimer = window.setTimeout(() => {
            const table = holder?.querySelector('[data-col-table]');
            if (table) {
                reloadPaysheet(table).catch(() => {});
            }
        }, wait);
    };
    document.addEventListener('input', (event) => {
        if (event.target.matches?.('[data-paysheet-search]')) {
            searchPaysheet(event.target, 400);
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target.matches?.('[data-paysheet-search]')) {
            event.preventDefault();
            searchPaysheet(event.target, 0);
        }
    });
    document.addEventListener('change', (event) => {
        const pick = event.target.closest('[data-paysheet-category]');
        if (pick?.closest('[data-col-table]')) {
            reloadPaysheet(pick.closest('[data-col-table]')).catch(() => {});
        }
    });
    document.addEventListener('change', (event) => {
        const box = event.target.closest('[data-paysheet-details]');
        const table = box?.closest('[data-col-table]');
        if (table) {
            reloadPaysheet(table).catch(() => { box.checked = !box.checked; });
        }
    });
    // Paysheet Filters window (<dialog>, on top of the paysheet's own window). Cancel / ✕ / Esc / a click outside
    // close it and put back what was picked before; Apply and Clear close it and reload the sheet.
    const closeFilterDialog = (dialog, keep) => {
        if (!dialog?.open) {
            return;
        }
        if (!keep) {
            dialog.querySelector('[data-paysheet-filters]')?.reset();
        }
        dialog.close();
    };
    document.addEventListener('click', (event) => {
        const open = event.target.closest('[data-paysheet-filters-open]');
        if (open) {
            const dialog = open.closest('[data-col-table]')?.querySelector('[data-paysheet-filter-dialog]');
            if (dialog && !dialog.open) {
                dialog.showModal();
                dialog.querySelector('select, input')?.focus();
            }
            return;
        }
        if (event.target.closest('[data-paysheet-filters-close]')) {
            closeFilterDialog(event.target.closest('[data-paysheet-filter-dialog]'));
            return;
        }
        // A click on the dimmed area around the window (the dialog itself, not its content).
        if (event.target.matches?.('[data-paysheet-filter-dialog]')) {
            closeFilterDialog(event.target);
        }
    });
    document.addEventListener('cancel', (event) => {
        if (event.target.matches?.('[data-paysheet-filter-dialog]')) {
            event.preventDefault();
            closeFilterDialog(event.target);
        }
    }, true);
    // Esc closes only the Filters window: the paysheet's Bootstrap window under it must not hear the key.
    document.addEventListener('keydown', (event) => {
        const dialog = event.key === 'Escape' ? event.target.closest?.('[data-paysheet-filter-dialog]') : null;
        if (dialog?.open) {
            event.preventDefault();
            event.stopPropagation();
            closeFilterDialog(dialog);
        }
    }, true);

    document.addEventListener('submit', (event) => {
        closeFilterDialog(event.target.closest('[data-paysheet-filter-dialog]'), true);
        const range = event.target.closest('[data-paysheet-range], [data-paysheet-filters]');
        const table = range?.closest('[data-col-table]');
        if (table) {
            event.preventDefault();
            reloadPaysheet(table).catch(() => {});
        }
    });
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-paysheet-range-clear], [data-paysheet-filters-clear], [data-paysheet-reset]');
        const table = button?.closest('[data-col-table]');
        if (table) {
            closeFilterDialog(button.closest('[data-paysheet-filter-dialog]'), true);
            const clear = button.matches('[data-paysheet-reset]') ? 'all' : (button.matches('[data-paysheet-filters-clear]') ? 'filters' : 'range');
            reloadPaysheet(table, clear).catch(() => {});
        }
    });
    const downloadTable = async (button) => {
        const table = button.closest('[data-col-table]');
        const cols = Array.from(table.querySelectorAll('[data-col-toggle]:checked')).map((box) => box.getAttribute('data-col-toggle'));
        const url = new URL(table.getAttribute('data-download-url'), window.location.href);
        url.searchParams.set('format', button.getAttribute('data-col-download'));
        url.searchParams.set('cols', cols.join(','));
        // Lines unticked under a column (e.g. DA): left out of the file too.
        const hide = Array.from(table.querySelectorAll('[data-line-toggle]')).filter((box) => !box.checked).map((box) => box.getAttribute('data-line-toggle'));
        if (hide.length) {
            url.searchParams.set('hide', hide.join(','));
        }
        // The order sorted on screen (heading clicked), e.g. "net:0:desc".
        const sorted = table.querySelector('table[data-sortable]');
        if (sorted?.dataset.sortBy) {
            url.searchParams.set('sort', `${sorted.dataset.sortBy}:${sorted.dataset.sortDir}`);
        }
        if (table.querySelector('[data-print-paper]')) {
            const { paper, orientation } = paperChoice(table);
            url.searchParams.set('paper', paper);
            url.searchParams.set('orientation', orientation);
        }
        showLoader();
        try {
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (handleUnauthorized(response)) {
                return;
            }
            // A big PDF is made in the background: downloaded by itself when it is ready.
            if ((response.headers.get('Content-Type') || '').includes('application/json')) {
                const json = await response.json();
                if (!response.ok || !json.task) {
                    throw new Error(json.message || window.payrollText('something_wrong'));
                }
                showToast(json.message, 'info');
                window.trackTask?.(json.task, { download: true });
                return;
            }
            if (!response.ok) {
                throw new Error(window.payrollText('something_wrong'));
            }
            const name = (response.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)"?/)?.[1] || 'paysheet';
            const link = document.createElement('a');
            link.href = URL.createObjectURL(await response.blob());
            link.download = name;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(link.href), 10000);
        } catch (error) {
            showToast(error.message || window.payrollText('something_wrong'), 'danger');
        } finally {
            hideLoader();
        }
    };
    // Page size / orientation picked for a table's Print and PDF (remembered in this browser).
    const PAPER_STORE = 'payroll-print-paper';
    const paperChoice = (table) => ({
        paper: table.querySelector('[data-print-paper]')?.value || 'a4',
        orientation: table.querySelector('[data-print-orientation]')?.value || 'landscape',
    });
    const pageSize = (table) => {
        const { paper, orientation } = paperChoice(table);
        return `${paper} ${orientation}`;
    };
    // The Page button says what is picked ("A4 · Landscape").
    const showPaper = (root) => {
        root.querySelectorAll('[data-col-table]').forEach((table) => {
            const label = table.querySelector('[data-print-page-label]');
            const paper = table.querySelector('[data-print-paper]');
            const orientation = table.querySelector('[data-print-orientation]');
            if (label && paper && orientation) {
                label.textContent = `${paper.selectedOptions[0].text.split(' (')[0]} · ${orientation.selectedOptions[0].text}`;
            }
        });
    };
    const restorePaper = (root) => {
        let saved = null;
        try {
            saved = JSON.parse(localStorage.getItem(PAPER_STORE) || 'null');
        } catch (error) {
            saved = null;
        }
        if (!saved) {
            showPaper(root);
            return;
        }
        root.querySelectorAll('[data-print-paper]').forEach((select) => {
            if (Array.from(select.options).some((option) => option.value === saved.paper)) {
                select.value = saved.paper;
            }
        });
        root.querySelectorAll('[data-print-orientation]').forEach((select) => {
            if (['landscape', 'portrait'].includes(saved.orientation)) {
                select.value = saved.orientation;
            }
        });
        showPaper(root);
    };
    document.addEventListener('change', (event) => {
        const table = event.target.closest('[data-print-paper], [data-print-orientation]')?.closest('[data-col-table]');
        if (table) {
            showPaper(table.parentElement);
            try {
                localStorage.setItem(PAPER_STORE, JSON.stringify(paperChoice(table)));
            } catch (error) {
                // Storage blocked: kept until the page closes.
            }
        }
    });

    // The same margin on all four sides of a printed sheet, whatever the paper.
    const PRINT_MARGIN_MM = 10;

    // A table wider than the page is made smaller to fit its width (nothing cut at the right, e.g. Remark).
    const fitToPage = (doc, table) => {
        const option = table.querySelector('[data-print-paper]')?.selectedOptions[0];
        const { orientation } = paperChoice(table);
        const width = Number(option?.dataset.width || 210);
        const height = Number(option?.dataset.height || 297);
        // Page width less the margins at the two sides, in CSS pixels.
        const available = ((orientation === 'portrait' ? width : height) - 2 * PRINT_MARGIN_MM) * (96 / 25.4);
        const sheet = doc.querySelector('table');
        // The heading and page number on every page (the paysheet with details has a heading too tall for Chrome
        // to repeat): the page height less the margins at the top and bottom.
        if (table.querySelector('.paysheet-stack')) {
            const pageHeight = ((orientation === 'portrait' ? height : width) - 2 * PRINT_MARGIN_MM) * (96 / 25.4);
            window.fitPaysheetToPage?.(doc, sheet, available, pageHeight);
            return;
        }
        const needed = sheet ? sheet.scrollWidth : 0;
        const zoom = needed > available ? Number((available / needed).toFixed(3)) : 1;
        if (zoom < 1) {
            doc.body.style.zoom = zoom;
        }
    };

    // Print and Close at the top of a print window: it stays open after the browser's print box closes, to print again.
    // Added after the page is fitted and never printed. The buttons run in that window, so they work whatever this page does next.
    const addPrintBar = (doc) => {
        doc.head.insertAdjacentHTML('beforeend', '<style>@media print{.print-window-bar{display:none!important}}</style>');
        const button = 'padding:6px 18px;border-radius:6px;font:600 14px Arial,Helvetica,sans-serif;cursor:pointer';
        doc.body.insertAdjacentHTML('afterbegin', '<div class="print-window-bar" style="position:sticky;top:0;z-index:10;display:flex;justify-content:flex-end;gap:8px;padding:8px;margin-bottom:8px;background:#f1f1f1;border-bottom:1px solid #ccc">'
            + `<button type="button" data-print-again onclick="window.print()" style="${button};color:#fff;background:#1a56c4;border:1px solid #1a56c4">${window.payrollText('print_window_print')}</button>`
            + `<button type="button" data-print-close onclick="window.close()" style="${button};color:#222;background:#fff;border:1px solid #999">${window.payrollText('print_window_close')}</button>`
            + '</div>');
        // The sheet may be made smaller to fit the page; the buttons keep their size.
        const zoom = Number(doc.body.style.zoom) || 1;
        doc.querySelector('.print-window-bar').style.zoom = 1 / zoom;
    };

    const printTable = (table) => {
        const printWindow = window.open('', '_blank', 'width=1100,height=800');
        if (!printWindow) {
            showToast(window.payrollText('allow_popups'), 'warning');
            return;
        }
        const header = table.querySelector('[data-print-header]')?.cloneNode(true);
        header?.querySelectorAll('[data-print-only]').forEach((node) => node.classList.remove('d-none'));
        header?.querySelectorAll('[data-no-print]').forEach((node) => node.remove());
        const body = table.querySelector('[data-print-body]').cloneNode(true);
        // Print-only rows (e.g. a title repeated on every page) show; then only the chosen columns, no buttons.
        body.querySelectorAll('[data-print-only]').forEach((node) => node.classList.remove('d-none'));
        body.querySelectorAll('.d-none, [data-no-print]').forEach((node) => node.remove());
        // Printed in the order sorted on screen, without the ↑ / ↓ mark.
        body.querySelectorAll('[data-sort-dir]').forEach((node) => node.removeAttribute('data-sort-dir'));
        // A sticky header (for scrolling on screen) loses its lines when printed.
        body.querySelectorAll('thead').forEach((head) => head.removeAttribute('style'));
        // Totals once at the end (a table footer would repeat on every printed page).
        body.querySelectorAll('tfoot').forEach((foot) => {
            const rows = body.querySelector('tbody');
            Array.from(foot.rows).forEach((row) => {
                row.classList.add('print-total');
                rows?.appendChild(row);
            });
            foot.remove();
        });
        // Columns of a body row (the header has two rows when a band heading spans columns).
        const columnCount = body.querySelector('tbody tr')?.children.length || body.querySelector('thead tr:last-child')?.children.length || 1;
        body.querySelectorAll('[data-print-colspan]').forEach((cell) => {
            cell.colSpan = columnCount;
        });
        // Many columns: a smaller font so they fit the page (A4 landscape unless another is picked).
        const stacked = !!body.querySelector('.paysheet-stack');
        // Legal: the paysheet set closer, so more employees come on a page.
        const dense = stacked && paperChoice(table).paper === 'legal';
        const fontSize = columnCount > 24 ? 8 : (stacked ? (dense ? 9 : 11) : (columnCount > 16 ? 9 : 10));
        const title = table.getAttribute('data-print-title') || document.title;
        const css = `body{font-family:Arial,Helvetica,sans-serif;font-size:${fontSize}px;color:#222;margin:12px}`
            + 'h4{font-size:16px;margin:0 0 2px}.row{display:flex;flex-wrap:wrap;gap:8px 28px;margin:8px 0 10px}.row>div{flex:0 0 auto}'
            + '.text-muted,.small{color:#666;font-size:10px}.fw-semibold,.fw-bold{font-weight:700}.fs-5{font-size:13px}.badge{font-weight:600}'
            + 'table{width:100%;border-collapse:collapse}th,td{border:1px solid #bbb;padding:3px 5px;vertical-align:top}'
            + 'thead th{background:#f1f1f1;text-transform:none;text-align:left}.print-total td{font-weight:700;background:#f7f7f7}tfoot td{background:#f7f7f7;font-weight:700}.text-end{text-align:right}'
            + `td,th{white-space:nowrap;padding:${columnCount > 24 ? '2px 3px' : '3px 5px'}}`
            // Long text may wrap so wide sheets still fit the page width.
            + '[data-col="name"],[data-col="designation"],[data-col="department"],[data-col="other_deductions"]{white-space:normal;min-width:60px}'
            // Paysheet: headings and values one under the other in a cell.
            + '.paysheet-stack{vertical-align:top}.paysheet-stack>div,.paysheet-stack>div>div{white-space:nowrap;line-height:1.25}th.paysheet-stack{font-weight:700}'
            + '.paysheet-table th,.paysheet-table td{border-color:#999}'
            // Paysheet: columns share the width by their contents, Remark stays narrow; (A), (B), (A-B) centred under their words.
            + '.paysheet-table [data-col="sign"]{width:48px}.paysheet-lines.has-mark{display:inline-block;text-align:right}.paysheet-mark{text-align:center!important}'
            + '.paysheet-table td.paysheet-stack{font-weight:500;color:#111}'
            + '.paysheet-band{text-align:center!important;font-weight:800;letter-spacing:1px;text-transform:uppercase}'
            + '[data-print-colspan]{background:#fff!important;border:0!important;padding-bottom:4px}.paysheet-sign{min-width:48px;height:26px}'
            + (dense ? '.paysheet-table th,.paysheet-table td{padding:2px 4px}.paysheet-stack>div,.paysheet-stack>div>div{line-height:1.12}' : '')
            + `@page{size:${pageSize(table)};margin:${PRINT_MARGIN_MM}mm${stacked ? '}' : ';@top-right{content:"Page " counter(page) " of " counter(pages);font-family:Arial,Helvetica,sans-serif;font-size:9px;color:#555}}'}`
            // On paper only the page margin counts; the sheet in the middle, so left and right match in any margin Chrome is set to.
            + '@media print{body{margin:0}}table{margin-left:auto;margin-right:auto}'
            + 'thead{display:table-header-group}tr{page-break-inside:avoid}';
        printWindow.document.open();
        printWindow.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${title}</title><style>${css}</style></head><body>${header ? header.outerHTML : ''}${body.outerHTML}</body></html>`);
        printWindow.document.close();
        printWindow.focus();
        window.setTimeout(() => {
            fitToPage(printWindow.document, table);
            addPrintBar(printWindow.document);
            printWindow.print();
        }, 300);
    };

    /*
     * Icon buttons (.btn-icon with a title) show their name in a tooltip on hover / focus.
     * Created on first hover, so it also works for content loaded later by AJAX.
     */
    /*
     * Pagination "…" (shared/pager.blade.php): the hidden pages are listed by the server. With very
     * many pages "Go to page" reaches any page; it works like that table's own page buttons / links.
     */
    const pagerGo = (box) => {
        const nav = box.closest('.payroll-pager');
        const input = box.querySelector('input');
        const page = Math.trunc(Number(input.value));
        if (!nav || !(page >= 1 && page <= Number(nav.getAttribute('data-pager-last')))) {
            input.classList.add('is-invalid');
            return;
        }
        const template = nav.getAttribute('data-pager-url');
        const item = document.createElement(template ? 'a' : 'button');
        item.className = 'pager-menu-item d-none';
        if (template) {
            item.href = template.replace('987654321', page);
            item.setAttribute('data-pager-link', '');
        } else {
            item.type = 'button';
            item.setAttribute(nav.getAttribute('data-pager-attr'), page);
        }
        box.appendChild(item);
        item.click();
    };
    document.addEventListener('click', (event) => {
        const go = event.target.closest('[data-pager-go]');
        if (go) {
            pagerGo(go.closest('[data-pager-jump]'));
            return;
        }
        // A picked page closes the "…" list.
        if (event.target.closest('.pager-menu-item')) {
            const toggle = event.target.closest('.pager-gap')?.querySelector('[data-bs-toggle="dropdown"]');
            if (toggle && window.bootstrap?.Dropdown) {
                window.bootstrap.Dropdown.getOrCreateInstance(toggle).hide();
            }
        }
    });
    document.addEventListener('keydown', (event) => {
        const box = event.target.closest?.('[data-pager-jump]');
        if (box && event.key === 'Enter') {
            event.preventDefault();
            pagerGo(box);
        }
    });

    /*
     * List loaders: while a table / list has .is-loading (page change, rows per page, filters, search)
     * a spinner covers only that list, not the whole page. Works for every list that sets the class.
     */
    const areaLoaders = new Map();
    const placeAreaLoader = (area) => {
        let overlay = areaLoaders.get(area);
        const host = area.offsetParent;
        if (!host) {
            return;
        }
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.className = 'area-loader';
            overlay.innerHTML = '<span class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading…</span></span>';
            areaLoaders.set(area, overlay);
        }
        if (overlay.parentElement !== host) {
            host.appendChild(overlay);
        }
        Object.assign(overlay.style, {
            top: `${area.offsetTop}px`, left: `${area.offsetLeft}px`, width: `${area.offsetWidth}px`, height: `${area.offsetHeight}px`,
        });
    };
    const syncAreaLoaders = () => {
        document.querySelectorAll('.is-loading').forEach(placeAreaLoader);
        areaLoaders.forEach((overlay, area) => {
            if (!area.isConnected || !area.classList.contains('is-loading')) {
                overlay.remove();
                areaLoaders.delete(area);
            }
        });
    };
    new MutationObserver(syncAreaLoaders).observe(document.body, { attributes: true, attributeFilter: ['class'], subtree: true, childList: true });

    const clearTooltips = () => document.querySelectorAll('.tooltip').forEach((tip) => tip.remove());
    const showTooltip = (event) => {
        const el = event.target.closest?.('.btn-icon[title], .btn-icon[data-bs-original-title]');
        if (!el || !window.bootstrap?.Tooltip) {
            return;
        }
        window.bootstrap.Tooltip.getOrCreateInstance(el, { trigger: 'hover focus', container: 'body', placement: 'top' }).show();
    };
    document.addEventListener('mouseover', showTooltip);
    document.addEventListener('focusin', showTooltip);
    // A click usually re-renders the row or opens a modal: never leave a tooltip behind.
    document.addEventListener('click', clearTooltips, true);

    const printPayslip = (button) => {
        const container = button.closest('.modal-body') || document;
        const payslip = container.querySelector('.keka-payslip');
        if (!payslip) {
            showToast(window.payrollText('payslip_not_found'), 'danger');
            return;
        }
        const printWindow = window.open('', '_blank', 'width=1000,height=800');
        if (!printWindow) {
            showToast(window.payrollText('allow_popups'), 'warning');
            return;
        }
        const styles = Array.from(document.querySelectorAll('link[rel="stylesheet"], style'))
            .map((node) => node.outerHTML)
            .join('');
        printWindow.document.open();
        printWindow.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>Payslip</title>${styles}<style>${PAYSLIP_PRINT_CSS}</style></head><body>${payslip.outerHTML}</body></html>`);
        printWindow.document.close();
        printWindow.focus();
        window.setTimeout(() => {
            addPrintBar(printWindow.document);
            printWindow.print();
        }, 300);
    };

    // The error message to show for a failed save.
    const failure = async (response, form) => {
        if (response.status === 422) {
            const json = await response.json();
            const errors = json.errors || {};
            // Show each server message under its field as well.
            window.payrollFieldErrors?.(form, errors);
            // Part of it was saved all the same (Quick Attendance): followed like any save, its message says all.
            if (json.task) {
                window.trackTask?.(json.task);
            }
            if (json.some_refused) {
                return json.message;
            }
            return Object.values(errors).map((messages) => messages[0])[0] || json.message || window.payrollText('check_form');
        }
        const json = await response.json().catch(() => ({}));
        let fallback = window.payrollText('something_wrong');
        if (response.status === 403) {
            fallback = window.payrollText('no_permission');
        } else if (response.status === 404) {
            fallback = window.payrollText('record_missing');
        }
        return json.message && response.status !== 500 ? json.message : fallback;
    };

    document.addEventListener('click', (event) => {
        const printButton = event.target.closest('.js-print-payslip');
        if (printButton) {
            event.preventDefault();
            printPayslip(printButton);
            return;
        }

        const printButton2 = event.target.closest('[data-print-table]');
        if (printButton2 && printButton2.closest('[data-col-table]')) {
            event.preventDefault();
            printTable(printButton2.closest('[data-col-table]'));
            return;
        }
        // Download → CSV / PDF made by the server with the columns ticked here.
        const downloadButton = event.target.closest('[data-col-download]');
        if (downloadButton && downloadButton.closest('[data-col-table]')) {
            event.preventDefault();
            downloadTable(downloadButton);
            return;
        }
        const resetButton = event.target.closest('[data-col-reset]');
        if (resetButton && resetButton.closest('[data-col-table]')) {
            const table = resetButton.closest('[data-col-table]');
            table.querySelectorAll('[data-col-toggle]').forEach((box) => {
                box.checked = box.defaultChecked;
                showColumn(table, box.getAttribute('data-col-toggle'), box.checked);
            });
            table.querySelectorAll('[data-line-toggle]').forEach((box) => {
                const [key, index] = box.getAttribute('data-line-toggle').split(':');
                box.checked = true;
                showLine(table, key, index, true);
            });
            saveColumns(table);
            return;
        }

        // data-view-modal: read-only details (e.g. a payroll run) in the common modal.
        const viewLink = event.target.closest('[data-view-modal]');
        if (viewLink) {
            event.preventDefault();
            const modal = document.getElementById('appViewModal');
            const body = modal.querySelector('[data-view-modal-body]');
            modal.querySelector('[data-view-modal-title]').textContent = viewLink.getAttribute('data-title') || '';
            // data-view-size="wide": nearly the whole screen (e.g. the paysheet).
            modal.querySelector('.modal-dialog').classList.toggle('modal-view-wide', viewLink.getAttribute('data-view-size') === 'wide');
            body.innerHTML = '<div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm me-2"></div>Loading…</div>';
            bootstrap.Modal.getOrCreateInstance(modal).show();
            fetch(viewLink.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then((response) => (handleUnauthorized(response) ? '' : (response.ok ? response.text() : Promise.reject(response))))
                .then((html) => {
                    body.innerHTML = html;
                    window.applyColumnPrefs(body);
                })
                .catch(() => {
                    body.innerHTML = '';
                    bootstrap.Modal.getInstance(modal)?.hide();
                    showToast(window.payrollText('page_load_failed'), 'danger');
                });
            return;
        }

        // data-ajax-pages: Laravel pagination links load in place too.
        const link = event.target.closest('[data-ajax-link], [data-ajax-pages] a.page-link[href], [data-ajax-pages] a[data-pager-link]');
        if (link) {
            event.preventDefault();
            const region = link.closest('[data-ajax-pages]')?.getAttribute('data-ajax-pages');
            if (region && region.startsWith('#') && !link.matches('[data-ajax-link]')) {
                loadRegion(link.href, region);
                return;
            }
            loadPage(link.href, true);
        }
    });

    document.addEventListener('submit', async (event) => {
        // Not possible yet (e.g. last month's salary is not transferred): says so and offers the way there.
        const blocked = event.target.closest('[data-blocked-text]');
        if (blocked) {
            event.preventDefault();
            event.stopImmediatePropagation();
            window.payrollConfirm({
                title: blocked.dataset.blockedTitle,
                text: blocked.dataset.blockedText,
                confirmText: blocked.dataset.blockedButton,
                icon: 'warning',
            }).then((yes) => {
                if (yes) {
                    loadPage(blocked.dataset.blockedUrl, true);
                }
            });
            return;
        }

        const askForm = event.target.closest('[data-confirm]');
        if (askForm) {
            if (askForm.dataset.confirmed !== '1') {
                event.preventDefault();
                event.stopImmediatePropagation();
                confirmForm(askForm, event.submitter);
                return;
            }
            delete askForm.dataset.confirmed;
        }

        // GET filter forms (data-ajax-get) load the filtered list in place.
        const getForm = event.target.closest('form[data-ajax-get]');
        if (getForm) {
            event.preventDefault();
            loadFiltered(getForm);
            return;
        }

        const form = event.target.closest('[data-ajax-form]');
        if (!form) {
            return;
        }
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        if (button) {
            button.disabled = true;
        }
        showLoader();

        try {
            const response = await fetch(form.action, {
                method: form.method || 'POST',
                body: new FormData(form),
                headers: {
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                },
            });
            if (handleUnauthorized(response)) {
                return;
            }
            if (!response.ok) {
                throw new Error(await failure(response, form));
            }
            const json = await response.json();
            if (!Object.keys(json).length) {
                return;
            }
            if (json.reload) {
                window.location.reload();
                return;
            }
            if (json.html) {
                cleanupOpenModals();
                content.innerHTML = json.html;
                initCurrentPage();
            } else if (json.refresh) {
                // The page reloads just its own part (e.g. a server-side table) and keeps its filters.
                cleanupOpenModals();
                document.dispatchEvent(new CustomEvent('payroll:refresh', { detail: json.refresh }));
            }
            // Long work started in the background: followed until it is done (public/js/tasks.js).
            showToast(json.message || window.payrollText('saved'), json.task && !json.task.finished ? 'info' : 'success');
            if (json.task && !json.task.finished) {
                window.trackTask?.(json.task);
            }
        } catch (error) {
            showToast(error.message || 'Request failed.', 'danger');
        } finally {
            hideLoader();
            if (button) {
                button.disabled = false;
            }
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        window.initMultiFilters();
        window.applyAllCategoryLocks?.();
    });

    window.addEventListener('popstate', (event) => {
        loadPage(event.state?.url || window.location.href, false);
    });
})();
