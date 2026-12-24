/*
 * Shared sheets and forms: select2 lists, add/edit modals filled from data-record,
 * DataTables sheets, the monthly attendance sheet, and Salary Master (form preview,
 * employee pre-fill, server-side table with accordion rows).
 */
(() => {
    'use strict';

    // ---- Salary Master table state ----
    const SALARY_SEARCH_DELAY = window.PAYROLL_SEARCH_DELAY || 450; // wait this long after the last key before searching
    const SALARY_CACHE_TTL = 60 * 1000;   // reuse a loaded page for one minute
    const salaryPageCache = new Map();    // query string -> { html, at }
    let salarySearchTimer = null;
    let salaryController = null;          // aborts the previous request when a newer one starts
    let salaryShownKey = null;            // query currently on screen

    const yes = (value) => value !== 'no';
    const numberOf = (form, name) => Number(form.querySelector(`[name="${name}"]`)?.value || 0);
    const money = (value) => Number(value || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const escapeHtml = (value) => {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    };

    const cleanExportData = (inner) => {
        if (!inner) {
            return inner;
        }
        return $.parseHTML(inner).map((item) => {
            if (item.classList?.contains('user-name')) {
                return item.querySelector('.emp_name').textContent;
            }
            return item.innerText === undefined ? item.textContent : item.innerText;
        }).join('').trim();
    };

    const initSelects = (scope, modal) => {
        if (!$.fn.select2) {
            return;
        }
        $(scope).find('.js-common-select').each((index, select) => {
            const $select = $(select);
            if ($select.data('select2')) {
                $select.select2('destroy');
            }
            // A dropdown inside a modal must open inside it (else the modal blocks its search box),
            // and inside .modal-content, which moves with the form: the scrolling .modal itself
            // would leave the dropdown behind (or off screen) once a long form is scrolled.
            const ownModal = $select.closest('.modal');
            const holder = (ownModal.length ? ownModal : $(modal || [])).find('.modal-content').first();
            const parent = holder.length ? holder : $(document.body);
            $select.select2({ dropdownParent: parent, width: '100%' });
        });
    };

    const parseRecord = (recordText) => {
        const decoder = document.createElement('textarea');
        decoder.innerHTML = recordText;
        const attempts = [
            recordText,
            recordText.replace(/\\"/g, '"'),
            recordText.replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&amp;/g, '&'),
            decoder.value || '{}',
        ];
        for (const attempt of attempts) {
            try {
                return JSON.parse(attempt || '{}');
            } catch (error) {
                // Try the next representation.
            }
        }
        console.error('Invalid edit record JSON', recordText);
        return {};
    };

    const fillFields = (form, record) => {
        Object.entries(record).forEach(([name, value]) => {
            // A checkbox list (name[]): tick the boxes whose value is in the array.
            const list = form.querySelectorAll(`input[type="checkbox"][name="${name}[]"]`);
            if (list.length) {
                const picked = (Array.isArray(value) ? value : [value]).map(String);
                list.forEach((box) => {
                    box.checked = picked.includes(box.value);
                });
                return;
            }
            // A checkbox has a hidden "0" input with the same name: set the box itself.
            const box = form.querySelector(`input[type="checkbox"][name="${name}"]`);
            if (box) {
                box.checked = Boolean(Number(value));
                return;
            }
            // A multi-select (name[]): pick every option whose value is in the array.
            const multi = form.querySelector(`select[multiple][name="${name}[]"]`);
            if (multi) {
                $(multi).val((Array.isArray(value) ? value : [value]).map(String)).trigger('change');
                return;
            }
            const field = form.querySelector(`[name="${name}"]`);
            if (field) {
                $(field).val(value).trigger('change');
            }
        });
    };

    // A select with data-depends-on="other": only the options whose data-parent is the value picked in "other"
    // (e.g. Users → Group, then that group's roles). Options are rebuilt so the searchable list shows them too.
    const syncDependentSelects = (form, parentName) => {
        const parent = form?.querySelector(`[name="${parentName}"]`);
        if (!parent) {
            return;
        }
        form.querySelectorAll(`select[data-depends-on="${parentName}"]`).forEach((select) => {
            if (!select.allOptions) {
                select.allOptions = Array.from(select.options).map((option) => option.cloneNode(true));
            }
            const current = select.value;
            select.replaceChildren(...select.allOptions
                .filter((option) => option.value === '' || option.getAttribute('data-parent') === parent.value)
                .map((option) => option.cloneNode(true)));
            const kept = Array.from(select.options).some((option) => option.value === current);
            $(select).val(kept ? current : '').trigger('change.select2');
        });
    };

    // Current value of a form field (a checkbox counts as "1" / "0").
    const fieldValue = (form, name) => {
        const box = form.querySelector(`input[type="checkbox"][name="${name}"]`);
        if (box) {
            return box.checked ? '1' : '0';
        }
        const field = form.querySelector(`[name="${name}"]`);

        return field ? String(field.value) : null;
    };

    // PF Member ID filled -> its last 4 digits become the employee code (locked while it is filled).
    const syncPfMemberCode = (form) => {
        const memberField = form?.querySelector('[name="pf_member_id"]');
        const codeField = form?.querySelector('[name="employee_code"]');
        if (!memberField || !codeField) {
            return;
        }

        const memberId = memberField.value.toUpperCase().replace(/[\s/-]+/g, '');
        const match = memberId.match(/(\d{4})$/);
        let help = form.querySelector('[data-field-help="employee_code"]');
        if (!help) {
            help = document.createElement('div');
            help.className = 'form-text';
            help.setAttribute('data-field-help', 'employee_code');
            codeField.insertAdjacentElement('afterend', help);
        }

        if (match) {
            codeField.value = match[1];
            codeField.readOnly = true;
            codeField.dataset.fromMemberId = 'yes';
            help.textContent = window.payrollText('code_from_member');
        } else {
            if (codeField.dataset.fromMemberId === 'yes') {
                codeField.value = '';
            }
            codeField.readOnly = false;
            codeField.dataset.fromMemberId = '';
            help.textContent = memberId ? window.payrollText('member_needs_digits') : '';
        }
    };

    // Fields shown only for one value of another field (e.g. Separated On for status Separated):
    // hidden ones are switched off so they are neither required nor sent.
    const syncShowIf = (form) => {
        form?.querySelectorAll('[data-show-if]').forEach((box) => {
            const controller = form.querySelector(`[name="${box.dataset.showIf}"]:not([type="hidden"])`);
            const current = fieldValue(form, box.dataset.showIf);
            // "*" = shown when anything is chosen (e.g. any PF type).
            const matches = box.dataset.showIfValue === '*' ? (current ?? '') !== '' : current === box.dataset.showIfValue;
            const visible = !controller?.disabled && matches;
            const optional = box.hasAttribute('data-show-if-optional');
            box.classList.toggle('d-none', !visible);
            box.querySelectorAll('input, select, textarea').forEach((input) => {
                input.disabled = !visible;
                input.required = visible && !optional;
            });
        });
    };

    const syncHolidayWeeklyOffForm = (modal) => {
        if (modal?.id !== 'holidayModal') {
            return;
        }
        const type = modal.querySelector('[name="type"]');
        const date = modal.querySelector('[name="holiday_date"]');
        const name = modal.querySelector('[name="name"]');
        if (!type || !date) {
            return;
        }

        // A weekly off needs no date: its weekday is picked in "Off Every".
        const isWeeklyOff = type.value === 'weekly_off';
        date.disabled = isWeeklyOff;
        date.required = !isWeeklyOff;
        date.toggleAttribute('required', !isWeeklyOff);
        date.classList.toggle('bg-light', isWeeklyOff);
        // The weekly off is the whole company's: no "Holiday For".
        const forBox = modal.querySelector('[name="categories[]"]')?.closest('[class*="col-"]');
        forBox?.classList.toggle('d-none', isWeeklyOff);
        if (isWeeklyOff) {
            date.value = '';
            const weekday = modal.querySelector('[name="weekday"]');
            const autoName = /^Every \w+day$/.test(name?.value || '');
            if (name && (!name.value || autoName) && weekday) {
                name.value = `Every ${weekday.options[weekday.selectedIndex].text}`;
            }
        }
    };

    // ---- Salary Master form: live preview of allocation, PF, ESIC and CTC ----

    // PF rule list only matters while PF is Yes; an empty choice falls back to the default rule.
    const syncPfRuleBox = (form, pfEnabled) => {
        const box = form.querySelector('[data-pf-rule-box]');
        const select = form.querySelector('[data-pf-rule-select]');
        if (!box || !select) {
            return;
        }
        box.classList.toggle('d-none', !pfEnabled);
        select.disabled = !pfEnabled;
        if (!select.value && select.dataset.default) {
            select.value = select.dataset.default;
        }
    };

    // Monthly amount of one head input: an amount, or a % of the Basic in the form.
    const headAmount = (form, input) => {
        const value = Number(input.value || 0);
        const type = input.closest('.input-group')?.querySelector('[data-rate-type]')?.value || 'amount';
        if (type !== 'percent') {
            return value;
        }
        const basic = Number(form.querySelector('[data-rate-input][data-head-code="basic"]')?.value || 0);
        return Math.round(basic * value) / 100;
    };

    const updateSalaryIndicator = (form) => {
        if (!form?.matches('[data-salary-master-form]')) {
            return;
        }

        const amounts = {};
        let gross = 0;
        let deduction = 0;
        form.querySelectorAll('[data-rate-input]').forEach((input) => {
            const amount = headAmount(form, input);
            amounts[input.dataset.headCode] = amount;
            if (input.dataset.add === '1') {
                gross += amount;
            } else if (input.dataset.headCode !== 'tds') {
                deduction += amount;
            }
        });
        const basic = amounts.basic || 0;
        const da = amounts.da || 0;
        const pfEnabled = String(form.querySelector('[name="pf_applicable"]')?.value || '0') === '1';
        const esicEnabled = String(form.querySelector('[name="esic_applicable"]')?.value || '0') === '1';
        const indicator = form.querySelector('[data-salary-indicator]');
        const data = indicator?.dataset || {};
        // The PF rule chosen for this salary (e.g. upto 15,000 or 25,000) decides ceiling and rates.
        const pfOption = form.querySelector('[data-pf-rule-select]')?.selectedOptions[0];
        const pfCeiling = pfOption ? Number(pfOption.dataset.ceiling || 0) : Number(data.pfCeiling || 25000);
        const pfRate = pfOption ? Number(pfOption.dataset.rate || 0) : Number(data.pfRate || 0.12);
        syncPfRuleBox(form, pfEnabled);
        const esicCeiling = Number(data.esicCeiling || 21000);
        const esicRate = Number(data.esicRate || 0.0075);

        // Gross is not entered: it is always the total of the Add heads.
        const grossField = form.querySelector('[data-salary-gross]');
        if (grossField) {
            grossField.value = money(gross);
        }
        const pfBasis = basic + da;
        const pfWage = pfCeiling > 0 ? Math.min(pfBasis, pfCeiling) : pfBasis;
        const employeePf = pfEnabled ? pfWage * pfRate : 0;
        // Above the limit ESIC stops, unless its contribution period (Apr / Oct) began within the limit.
        const esicEligible = data.esicCovered === '1' || esicCeiling <= 0 || gross <= esicCeiling;
        const esic = esicEnabled && esicEligible ? gross * esicRate : 0;

        Object.entries({
            '[data-salary-indicator-gross]': gross,
            '[data-salary-indicator-deduction]': deduction,
            '[data-salary-indicator-pf-wage]': pfWage,
            '[data-salary-indicator-pf]': employeePf,
            '[data-salary-indicator-esic]': esic,
            '[data-salary-indicator-net]': gross - deduction - employeePf - esic - (amounts.tds || 0),
        }).forEach(([selector, value]) => {
            const node = form.querySelector(selector);
            if (node) {
                node.textContent = money(value);
            }
        });
    };

    const resetForm = (modal) => {
        const form = modal.querySelector('[data-common-modal-form]');
        if (!form) {
            return;
        }
        form.reset(); // also puts checkboxes back to their default (e.g. "Same as present" ticked)
        form.action = form.getAttribute('data-store-action');
        form.querySelector('[data-method-field]').value = 'POST';
        // Back to each list's default (e.g. Status = Active), not blank.
        $(form).find('.js-common-select').each((index, select) => {
            $(select).val(select.querySelector('option[selected]')?.value ?? '').trigger('change');
        });
        syncShowIf(form);
        syncHolidayWeeklyOffForm(modal);
        updateSalaryIndicator(form);
        syncPfMemberCode(form);
    };

    const fillForm = (button) => {
        const modal = document.getElementById(button.getAttribute('data-modal-id'));
        const form = modal?.querySelector('[data-common-modal-form]');
        if (!form) {
            return;
        }
        form.action = button.getAttribute('data-action');
        form.querySelector('[data-method-field]').value = 'PUT';
        modal.querySelector('[data-modal-title]').textContent = button.getAttribute('data-title') || window.payrollText('edit_record_title');

        // The saved code belongs to this record: never clear it because of a previous form's state.
        const codeField = form.querySelector('[name="employee_code"]');
        if (codeField) {
            codeField.dataset.fromMemberId = '';
        }

        fillFields(form, parseRecord(button.getAttribute('data-record') || '{}'));
        // e.g. "Mark Separated" opens the edit form with status already set to Separated.
        fillFields(form, parseRecord(button.getAttribute('data-preset') || '{}'));
        syncShowIf(form);
        syncHolidayWeeklyOffForm(modal);
        updateSalaryIndicator(form);
        syncPfMemberCode(form);
        bootstrap.Modal.getOrCreateInstance(modal).show();
        const focus = button.getAttribute('data-focus');
        if (focus) {
            modal.addEventListener('shown.bs.modal', () => form.querySelector(`[name="${focus}"]`)?.focus(), { once: true });
        }
    };

    const openCorrection = async (button) => {
        button.disabled = true;
        try {
            const response = await fetch(button.getAttribute('data-difference-url'), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            });
            const json = await response.json().catch(() => ({}));
            if (!response.ok) {
                const firstError = Object.values(json.errors || {})[0];
                throw new Error((firstError && firstError[0]) || json.message || window.payrollText('request_failed'));
            }
            button.setAttribute('data-record', JSON.stringify(json.record));
            fillForm(button);
            const modal = document.getElementById(button.getAttribute('data-modal-id'));
            const note = modal?.querySelector('[data-form-note="summary"]');
            if (note) {
                note.textContent = json.summary;
                note.classList.toggle('alert-warning', json.difference !== 0);
                note.classList.toggle('alert-info', json.difference === 0);
            }
        } catch (error) {
            window.showPayrollToast?.(error.message, 'danger');
        } finally {
            button.disabled = false;
        }
    };

    // "Add" buttons of server-side lists open the table's empty form.
    window.openCreateModal = (modalId, title) => {
        const modal = document.getElementById(modalId);
        if (!modal) {
            return;
        }
        resetForm(modal);
        const heading = modal.querySelector('[data-modal-title]');
        if (heading && title) {
            heading.textContent = title;
        }
        bootstrap.Modal.getOrCreateInstance(modal).show();
    };

    // ---- DataTables sheets ----

    const buildColumnChooser = (table, datatable, startColumn, hasActions) => {
        const chooser = $('<div class="btn-group me-2">'
            + '<button type="button" class="btn btn-label-secondary dropdown-toggle" data-bs-toggle="dropdown">'
            + '<i class="ti ti-columns me-sm-1"></i><span class="d-none d-sm-inline-block">Columns</span>'
            + '</button><div class="dropdown-menu dropdown-menu-end"></div></div>');

        const menu = chooser.find('.dropdown-menu');
        const lastIndex = table.find('thead th').length - 1;
        table.find('thead th').each((index, th) => {
            if (index < startColumn || (hasActions && index === lastIndex)) {
                return;
            }
            const label = $(th).text().trim() || `Column ${index}`;
            const id = `col-toggle-${index}-${Math.random().toString(36).slice(2)}`;
            menu.append(`<label class="dropdown-item" for="${id}">`
                + `<input id="${id}" type="checkbox" class="form-check-input me-2" checked data-column-index="${index}">`
                + `${label}</label>`);
        });

        menu.on('change', 'input[data-column-index]', (event) => {
            const input = event.currentTarget;
            datatable.column(Number(input.getAttribute('data-column-index'))).visible(input.checked);
        });

        return chooser;
    };

    const initDataTable = (index, element) => {
        const table = $(element);
        if (!$.fn.DataTable) {
            return;
        }
        if ($.fn.DataTable.isDataTable(table)) {
            table.DataTable().destroy();
        }

        const modalId = table.data('modal-id');
        const modal = modalId ? document.getElementById(modalId) : null;
        const hasCheckbox = yes(table.data('checkbox'));
        const hasActions = yes(table.data('actions'));
        const exportColumns = String(table.data('export-columns') || '').split(',').filter(Boolean).map(Number);
        const startColumn = hasCheckbox ? 2 : 0;
        const columnDefs = [];

        if (hasCheckbox) {
            columnDefs.push({ className: 'control', orderable: false, searchable: false, responsivePriority: 2, targets: 0 });
            columnDefs.push({
                targets: 1,
                orderable: false,
                searchable: false,
                responsivePriority: 3,
                render: () => '<input type="checkbox" class="dt-checkboxes form-check-input">',
                checkboxes: { selectAllRender: '<input type="checkbox" class="form-check-input">' },
            });
        }
        columnDefs.push({ responsivePriority: 1, targets: startColumn });
        if (hasActions) {
            columnDefs.push({ orderable: false, searchable: false, targets: -1 });
        }

        initSelects(document, modal);

        const exportOptions = { columns: exportColumns, format: { body: cleanExportData } };
        const buttons = [];
        if (yes(table.data('export'))) {
            buttons.push({
                extend: 'collection',
                className: 'btn btn-label-primary dropdown-toggle me-2',
                text: '<i class="ti ti-file-export me-sm-1"></i> <span class="d-none d-sm-inline-block">Export</span>',
                buttons: [
                    { extend: 'print', text: '<i class="ti ti-printer me-1"></i>Print', className: 'dropdown-item', exportOptions },
                    { extend: 'csv', text: '<i class="ti ti-file-text me-1"></i>CSV', className: 'dropdown-item', exportOptions },
                    { extend: 'excel', text: '<i class="ti ti-file-spreadsheet me-1"></i>Excel', className: 'dropdown-item', exportOptions },
                    { extend: 'pdf', text: '<i class="ti ti-file-description me-1"></i>PDF', className: 'dropdown-item', exportOptions },
                    { extend: 'copy', text: '<i class="ti ti-copy me-1"></i>Copy', className: 'dropdown-item', exportOptions },
                ],
            });
        }
        if (yes(table.data('add')) && modal) {
            buttons.push({
                text: '<i class="ti ti-plus me-sm-1"></i> <span class="d-none d-sm-inline-block">Add New Record</span>',
                className: 'create-new btn btn-primary',
                action: () => {
                    resetForm(modal);
                    modal.querySelector('[data-modal-title]').textContent = table.data('add-title') || 'Add Record';
                    bootstrap.Modal.getOrCreateInstance(modal).show();
                },
            });
        }

        const lengthPart = yes(table.data('length')) ? '<"col-sm-12 col-md-6"l>' : '<"col-sm-12 col-md-6">';
        const searchPart = yes(table.data('search'))
            ? '<"col-sm-12 col-md-6 d-flex justify-content-center justify-content-md-end"f>'
            : '<"col-sm-12 col-md-6">';
        const dom = '<"card-header flex-column flex-md-row"<"head-label text-center"><"dt-action-buttons text-end pt-3 pt-md-0"B>>'
            + `<"row"${lengthPart}${searchPart}>t<"row"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>`;

        const datatable = table.DataTable({
            columnDefs,
            order: [[startColumn, 'asc']],
            dom,
            displayLength: 10,
            lengthMenu: [10, 20, 50, 100, 200, 500],
            buttons,
            responsive: {
                details: {
                    display: $.fn.dataTable.Responsive.display.modal({ header: () => 'Row Details' }),
                    type: 'column',
                    renderer: (api, rowIdx, columns) => {
                        const data = columns
                            .filter((col) => col.title !== '')
                            .map((col) => `<tr data-dt-row="${col.rowIndex}" data-dt-column="${col.columnIndex}"><td>${col.title}:</td><td>${col.data}</td></tr>`)
                            .join('');
                        return data ? $('<table class="table"/><tbody />').append(data) : false;
                    },
                },
            },
        });

        const card = table.closest('.common-sheet-card');
        card.find('div.head-label').html(`<h5 class="card-title mb-0">${table.data('title') || 'DataTable'}</h5>`);
        $('.dataTables_filter .form-control').removeClass('form-control-sm');
        $('.dataTables_length .form-select').removeClass('form-select-sm');
        if (yes(table.data('column-chooser'))) {
            card.find('.dt-action-buttons').prepend(buildColumnChooser(table, datatable, startColumn, hasActions));
        }
    };

    // ---- Monthly attendance sheet ----

    const STATUS_TEXT = { present: 'P', leave: 'L', absent: 'A' };
    const NEXT_STATUS = { present: 'absent', absent: 'leave' };

    const setAttendanceButton = (button, status) => {
        const cell = button.closest('td');
        const input = cell.querySelector('[data-attendance-status]');
        if (!input) {
            return;
        }
        input.value = status;
        // A half-absent day (Quick Attendance) stays half while it is absent.
        button.textContent = status === 'absent' && button.hasAttribute('data-half-absent') ? '½A' : (STATUS_TEXT[status] || '–');
        button.classList.toggle('is-present', status === 'present');
        button.classList.toggle('is-absent', status === 'absent');
        button.classList.toggle('is-leave', status === 'leave');
        button.classList.toggle('is-unmarked', !status);
        cell.classList.toggle('is-leave-cell', status === 'leave');
    };

    // Leave days of a cell: a half day is .5.
    const leaveDays = (cell) => {
        const part = cell.querySelector('[data-leave-part-hidden]')?.value || 'full';
        return part === 'first_half' || part === 'second_half' ? 0.5 : 1;
    };
    const leaveCells = (row) => Array.from(row.querySelectorAll('[data-attendance-status]'))
        .filter((input) => input.value === 'leave')
        .map((input) => input.closest('td'));
    // Leave still free in this month (from the row's balance), leaving out one cell: per paid type and in all.
    const leaveLeft = (row, exceptCell = null) => {
        let balance = {};
        try {
            balance = JSON.parse(row.dataset.leaveBalance || '{}');
        } catch (error) {
            balance = {};
        }
        const left = { ...balance };
        let total = Object.values(balance).reduce((sum, days) => sum + Number(days), 0);
        leaveCells(row).forEach((cell) => {
            if (cell === exceptCell) {
                return;
            }
            const days = leaveDays(cell);
            const type = cell.querySelector('[data-leave-type-hidden]')?.value || '';
            if (type in left) {
                left[type] -= days;
            }
            // Auto and paid types use up the balance; an unpaid type (LOP) does not.
            if (!type || type in left) {
                total -= days;
            }
        });
        return { left, total };
    };
    // Leave types with nothing left for this cell can't be picked (the one already chosen stays).
    const refreshLeaveOptions = (row) => {
        leaveCells(row).forEach((cell) => {
            const select = cell.querySelector('[data-leave-type-select]');
            if (!select) {
                return;
            }
            const need = leaveDays(cell);
            const { left, total } = leaveLeft(row, cell);
            Array.from(select.options).forEach((option) => {
                const selected = option.value === select.value;
                const out = option.value === '' ? total < need : (option.value in left && left[option.value] < need);
                option.disabled = out && !selected;
            });
        });
    };

    const updateAttendanceRowCounts = (row) => {
        // Only changed rows are sent on Save.
        row.dataset.dirty = '1';
        const counts = { present: 0, absent: 0, leave: 0 };
        row.querySelectorAll('[data-attendance-status]').forEach((input) => {
            if (input.value === 'leave') {
                const days = leaveDays(input.closest('td'));
                counts.leave += days;
                // Half-day leave: the other half is worked (Present 0.5); the leave half is paid too.
                counts.present += days < 1 ? 0.5 : 0;
            } else if (input.value === 'absent' && input.closest('td').querySelector('[data-half-absent]')) {
                counts.absent += 0.5;
                counts.present += 0.5;
            } else if (input.value in counts) {
                counts[input.value] += 1;
            }
        });
        // Weekly offs marked absent are not paid: they count as absent, not as weekly off.
        const weekly = Array.from(row.querySelectorAll('[data-weekly-status]'));
        counts.absent += weekly.filter((input) => input.value === 'absent').length;
        const weeklyCount = row.querySelector('[data-weekly-count]');
        if (weeklyCount) {
            weeklyCount.textContent = weekly.filter((input) => input.value !== 'absent').length;
        }
        refreshLeaveOptions(row);
        Object.entries(counts).forEach(([status, count]) => {
            const el = row.querySelector(`[data-${status}-count]`);
            if (el) {
                el.textContent = count;
            }
        });
    };

    const setRows = (scope, status, onlyBlank = false) => {
        scope.querySelectorAll('[data-employee-row]').forEach((row) => {
            row.querySelectorAll('.js-attendance-toggle').forEach((button) => {
                const input = button.closest('td').querySelector('[data-attendance-status]');
                if (!onlyBlank || (input && !input.value)) {
                    setAttendanceButton(button, status);
                }
            });
            updateAttendanceRowCounts(row);
        });
    };

    // Save: the changed rows as one JSON field (status / leave type / leave part per employee and date),
    // so a big sheet is not cut off by the server's limit on form fields. Runs before the AJAX submit.
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-attendance-sheet-form]');
        if (!form) {
            return;
        }
        const sheet = { status: {}, leave_type: {}, leave_part: {} };
        form.querySelectorAll('[data-employee-row][data-dirty="1"]').forEach((row) => {
            row.querySelectorAll('input[data-field]').forEach((input) => {
                const match = /^(status|leave_type|leave_part)\[(\d+)\]\[([\d-]+)\]$/.exec(input.dataset.field);
                if (!match) {
                    return;
                }
                const [, field, employee, date] = match;
                const status = input.closest('td').querySelector('[data-attendance-status], [data-weekly-status]')?.value;
                // Leave type / part only matter on leave days.
                if (field !== 'status' && status !== 'leave') {
                    return;
                }
                sheet[field][employee] = sheet[field][employee] || {};
                sheet[field][employee][date] = input.value;
            });
            delete row.dataset.dirty;
        });
        form.querySelector('[data-sheet-json]').value = JSON.stringify(sheet);
    }, true);

    window.initAttendanceSheet = () => {
        $(document)
            .off('click.attendanceSheet', '.js-attendance-toggle')
            .on('click.attendanceSheet', '.js-attendance-toggle', (event) => {
                event.preventDefault();
                const button = event.currentTarget;
                const cell = button.closest('td');
                const row = button.closest('[data-employee-row]');
                const input = cell.querySelector('[data-attendance-status]');
                let next = NEXT_STATUS[input?.value || ''] || 'present';
                // No leave left (of any paid type): absent goes back to present instead of leave.
                if (next === 'leave') {
                    const { total } = leaveLeft(row, cell);
                    if (total < 0.5) {
                        next = 'present';
                    } else if (total < 1) {
                        // Only half a day left: a half-day leave.
                        cell.querySelector('[data-leave-part-hidden]').value = 'first_half';
                        cell.querySelector('[data-leave-part-select]').value = 'first_half';
                    }
                }
                setAttendanceButton(button, next);
                updateAttendanceRowCounts(row);
            });

        // Weekly off: WO ↔ A (absent on the weekly off = that day is not paid).
        $(document)
            .off('click.attendanceSheet', '.js-weekly-toggle')
            .on('click.attendanceSheet', '.js-weekly-toggle', (event) => {
                event.preventDefault();
                const button = event.currentTarget;
                const input = button.closest('td').querySelector('[data-weekly-status]');
                const absent = input.value !== 'absent';
                input.value = absent ? 'absent' : 'weekly_off';
                button.textContent = absent ? 'A' : 'WO';
                button.classList.toggle('is-absent', absent);
                button.classList.toggle('attendance-mark-weekly', !absent);
                updateAttendanceRowCounts(button.closest('[data-employee-row]'));
            });

        document.querySelectorAll('[data-employee-row]').forEach((row) => {
            if (row.querySelector('.is-leave-cell')) {
                refreshLeaveOptions(row);
            }
        });

        $(document)
            .off('click.attendanceSheet', '.js-attendance-fill-present')
            .on('click.attendanceSheet', '.js-attendance-fill-present', (event) => {
                event.preventDefault();
                setRows(event.currentTarget.closest('.attendance-bulk-card') || document, 'present', true);
            });

        $(document)
            .off('click.attendanceSheet', '.js-attendance-row-present')
            .on('click.attendanceSheet', '.js-attendance-row-present', (event) => {
                event.preventDefault();
                const row = event.currentTarget.closest('[data-employee-row]');
                row.querySelectorAll('.js-attendance-toggle').forEach((button) => setAttendanceButton(button, 'present'));
                updateAttendanceRowCounts(row);
            });

        const allButtons = '.js-attendance-all-present, .js-attendance-all-absent, .js-attendance-all-leave';
        $(document)
            .off('click.attendanceSheet', allButtons)
            .on('click.attendanceSheet', allButtons, (event) => {
                event.preventDefault();
                const { classList } = event.currentTarget;
                let status = 'absent';
                if (classList.contains('js-attendance-all-present')) {
                    status = 'present';
                } else if (classList.contains('js-attendance-all-leave')) {
                    status = 'leave';
                }
                setRows(event.currentTarget.closest('.attendance-bulk-card') || document, status);
            });

        $(document)
            .off('change.attendanceSheet', '[data-leave-part-select], [data-leave-type-select]')
            .on('change.attendanceSheet', '[data-leave-part-select], [data-leave-type-select]', (event) => {
                const cell = event.currentTarget.closest('td');
                const partSelect = cell.querySelector('[data-leave-part-select]');
                const partHidden = cell.querySelector('[data-leave-part-hidden]');
                const typeSelect = cell.querySelector('[data-leave-type-select]');
                const typeHidden = cell.querySelector('[data-leave-type-hidden]');
                if (partSelect && partHidden) {
                    partHidden.value = partSelect.value || 'full';
                }
                if (typeSelect && typeHidden) {
                    typeHidden.value = typeSelect.value || '';
                }
                updateAttendanceRowCounts(cell.closest('[data-employee-row]'));
            });
    };

    // ---- Salary Master: add / edit modal ----

    const salaryHint = (form, html) => {
        const hint = form.querySelector('[data-salary-employee-hint]');
        if (hint) {
            hint.innerHTML = html || '';
            hint.classList.toggle('d-none', !html);
        }
    };

    const salaryModalForm = () => {
        const modal = document.getElementById('salaryMasterModal');
        if (!modal) {
            return null;
        }
        resetForm(modal);
        return modal.querySelector('[data-salary-master-form]');
    };

    const prepareSalaryModal = () => {
        const form = salaryModalForm();
        if (!form) {
            return;
        }
        const title = document.querySelector('#salaryMasterModal [data-salary-modal-title]');
        if (title) {
            title.textContent = window.payrollText('add_salary_title');
        }
        form.elements.effective_from.min = '2000-01-01';
        form.elements.effective_from.required = false;
        const fromNote = form.querySelector('[data-salary-from-note]');
        if (fromNote) {
            fromNote.textContent = window.payrollText('salary_from_all');
        }
        form.querySelectorAll('[data-rate-current]').forEach((cell) => {
            cell.textContent = '-';
        });
        salaryHint(form, '');
        updateSalaryIndicator(form);
    };

    // ---- Salary Master: server-side table (search / filter / sort / page) + accordion rows ----

    const salaryCard = () => document.querySelector('[data-salary-master]');
    const salaryFilters = () => salaryCard()?.querySelector('[data-salary-filters]');

    const salaryQuery = (form, overrides = {}) => {
        const params = new URLSearchParams(new FormData(form));
        params.set('search', (params.get('search') || '').trim());
        Object.entries(overrides).forEach(([key, value]) => params.set(key, value));
        return params.toString();
    };

    const cachedSalaryPage = (key) => {
        const hit = salaryPageCache.get(key);
        if (hit && Date.now() - hit.at < SALARY_CACHE_TTL) {
            return hit.html;
        }
        salaryPageCache.delete(key);
        return null;
    };

    const fetchSalaryPage = (card, key, signal) => fetch(`${card.getAttribute('data-table-url')}?${key}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        signal,
    })
        .then((response) => {
            if (!response.ok) {
                throw new Error(window.payrollText('salaries_load_failed'));
            }
            return response.json();
        })
        .then((json) => {
            salaryPageCache.set(key, { html: json.html, at: Date.now() });
            return json.html;
        });

    const syncSalarySortHeaders = (card) => {
        const form = card.querySelector('[data-salary-filters]');
        const asc = form.elements.dir.value === 'asc';
        card.querySelectorAll('[data-salary-sort]').forEach((button) => {
            const active = button.getAttribute('data-salary-sort') === form.elements.sort.value;
            button.classList.toggle('is-active', active);
            button.closest('th').setAttribute('aria-sort', active ? (asc ? 'ascending' : 'descending') : 'none');
            button.querySelector('.ti').className = `ti ${active ? (asc ? 'ti-arrow-up' : 'ti-arrow-down') : 'ti-arrows-sort'}`;
        });
    };

    // Quietly load the next page in the background so "Next" opens instantly.
    const prefetchNextSalaryPage = (card) => {
        const next = card.querySelector('[data-salary-page]:not([disabled])[data-salary-next]');
        if (!next) {
            return;
        }
        const key = salaryQuery(card.querySelector('[data-salary-filters]'), { page: next.getAttribute('data-salary-page') });
        if (cachedSalaryPage(key)) {
            return;
        }
        const idle = window.requestIdleCallback || ((callback) => window.setTimeout(callback, 200));
        idle(() => fetchSalaryPage(card, key).catch(() => { /* prefetch is best-effort */ }));
    };

    const showSalaryPage = (card, key, html) => {
        const table = card.querySelector('.salary-master-table');
        table.querySelectorAll('tbody[data-salary-table-body], tfoot[data-salary-table-footer]').forEach((node) => node.remove());
        table.insertAdjacentHTML('beforeend', html);
        salaryShownKey = key;
        syncSalarySortHeaders(card);
        window.history.replaceState(window.history.state, '', `${window.location.pathname}?${key}`);
        prefetchNextSalaryPage(card);
    };

    const loadSalaryTable = (resetPage, force = false) => {
        const card = salaryCard();
        if (!card) {
            return;
        }
        const form = card.querySelector('[data-salary-filters]');
        if (resetPage) {
            form.elements.page.value = 1;
        }

        const key = salaryQuery(form);
        if (!force && key === salaryShownKey) {
            return; // same search as on screen: nothing to do
        }

        salaryController?.abort();
        const cached = force ? null : cachedSalaryPage(key);
        if (cached) {
            showSalaryPage(card, key, cached);
            return;
        }

        salaryController = window.AbortController ? new AbortController() : null;
        const controller = salaryController;
        const wrap = card.querySelector('.salary-master-table-wrap');
        wrap.classList.add('is-loading');

        fetchSalaryPage(card, key, controller?.signal)
            .then((html) => showSalaryPage(card, key, html))
            .catch((error) => {
                if (error.name !== 'AbortError') { // AbortError: replaced by a newer search
                    window.showPayrollToast?.(error.message, 'danger');
                }
            })
            .finally(() => {
                if (controller === salaryController) {
                    wrap.classList.remove('is-loading');
                }
            });
    };

    const toggleSalaryRow = (row) => {
        const id = row.getAttribute('data-salary-row');
        const table = row.closest('table');
        const detail = table.querySelector(`[data-salary-detail="${id}"]`);
        const opening = detail?.classList.contains('d-none');

        // Only one employee stays open at a time.
        table.querySelectorAll('[data-salary-detail]').forEach((node) => node.classList.add('d-none'));
        table.querySelectorAll('[data-salary-row]').forEach((node) => {
            node.classList.remove('is-open');
            node.setAttribute('aria-expanded', 'false');
        });

        if (opening) {
            detail.classList.remove('d-none');
            row.classList.add('is-open');
            row.setAttribute('aria-expanded', 'true');
        }
    };

    const initSalaryMaster = () => {
        const card = salaryCard();
        if (!card) {
            return;
        }
        // Fresh page from the server: forget pages remembered from an earlier visit.
        salaryPageCache.clear();
        salaryShownKey = salaryQuery(card.querySelector('[data-salary-filters]'));
        const table = card.querySelector('.salary-master-table');
        const body = table.querySelector('tbody[data-salary-table-body]');
        const footer = table.querySelector('tfoot[data-salary-table-footer]');
        if (body && footer) {
            // Remember the page the server already sent, so clearing a search needs no request.
            salaryPageCache.set(salaryShownKey, { html: body.outerHTML + footer.outerHTML, at: Date.now() });
        }
        prefetchNextSalaryPage(card);
    };

    // Picking an employee in "Add Salary" pre-fills their latest salary.
    // PF / ESIC are set on the employee; the salary form only shows them.
    const employeeStatutory = (employee) => ({
        pf_applicable: employee.pf_applicable ?? 1,
        pf_rule_id: employee.pf_rule_id ?? '',
        esic_applicable: employee.esic_applicable ?? 1,
        income_tax_applicable: employee.income_tax_applicable ?? 0,
    });

    const prefillSalary = async (select) => {
        const form = select.closest('[data-salary-master-form]');
        const card = salaryCard();
        if (!form || !card || form.querySelector('[data-method-field]').value !== 'POST') {
            return;
        }
        if (!select.value) {
            salaryHint(form, '');
            return;
        }

        const selectedId = select.value;
        try {
            const response = await fetch(card.getAttribute('data-latest-url').replace('__ID__', encodeURIComponent(selectedId)), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            });
            if (!response.ok) {
                throw new Error(window.payrollText('employee_salary_load_failed'));
            }
            const { employee, salary, other_heads: otherHeads = [] } = await response.json();
            if (form.elements.employee_id.value !== selectedId) {
                return; // another employee was picked meanwhile
            }
            // Heads for other Employee Categories only are not this employee's: hidden and not sent.
            form.querySelectorAll('[data-rate-row]').forEach((row) => {
                const other = otherHeads.map(String).includes(row.getAttribute('data-rate-row'));
                row.classList.toggle('d-none', other);
                row.querySelectorAll('input, select').forEach((field) => {
                    field.disabled = other;
                });
            });
            const fromField = form.elements.effective_from;
            fromField.min = employee.joining_date || '2000-01-01';
            form.querySelectorAll('[data-rate-from]').forEach((input) => {
                input.value = '';
                input.min = fromField.min;
            });
            form.querySelectorAll('[data-rate-current]').forEach((cell) => {
                cell.textContent = '-';
            });
            // Every head: clear, then fill this employee's amount or % of Basic.
            form.querySelectorAll('[data-rate-input]').forEach((input) => {
                input.value = '';
            });
            form.querySelectorAll('[data-rate-type]').forEach((select) => {
                select.value = 'amount';
            });
            const setValues = (values) => Object.entries(values).forEach(([name, value]) => {
                if (form.elements[name]) {
                    $(form.elements[name]).val(value);
                }
            });

            // Effective From above: needed for a first salary; later it only fills heads without a date.
            const fromNote = form.querySelector('[data-salary-from-note]');
            fromField.required = !salary;
            if (fromNote) {
                fromNote.textContent = salary ? window.payrollText('salary_from_optional') : window.payrollText('salary_from_first');
            }
            if (salary) {
                Object.entries(salary.rates || {}).forEach(([headId, rate]) => {
                    const current = form.querySelector(`[data-rate-row="${headId}"] [data-rate-current]`);
                    if (current) {
                        current.textContent = `${rate.label} · since ${rate.since}`;
                    }
                    const input = form.querySelector(`[name="rates[${headId}][value]"]`);
                    const type = form.querySelector(`[name="rates[${headId}][type]"]`);
                    if (input) {
                        input.value = rate.rate !== null ? rate.rate : rate.amount;
                    }
                    if (type && type.tagName === 'SELECT') {
                        type.value = rate.rate !== null ? 'percent' : 'amount';
                    }
                });
                setValues(employeeStatutory(employee));
                fromField.value = '';
                salaryHint(form, window.payrollText('salary_current', {
                    name: escapeHtml(employee.name),
                    amount: money(salary.gross_monthly),
                    date: escapeHtml(salary.effective_from_label),
                }));
            } else {
                // Clear amounts left over from a previously picked employee.
                // First salary: PF / ESIC as chosen on the employee.
                setValues(employeeStatutory(employee));
                fromField.value = employee.joining_date || '';
                salaryHint(form, window.payrollText('salary_first', {
                    name: escapeHtml(employee.name),
                    date: escapeHtml(employee.joining_label),
                }));
            }
            const indicator = form.querySelector('[data-salary-indicator]');
            if (indicator) {
                indicator.dataset.esicCovered = employee.esic_covered ? '1' : '0';
            }
            updateSalaryIndicator(form);
        } catch (error) {
            salaryHint(form, escapeHtml(error.message));
        }
    };

    // ---- Formula Rules form: live meaning + sample amount under the formula box ----

    let formulaTimer = null;
    let formulaRequest = 0;
    const showFormulaPreview = (input) => {
        const url = document.querySelector('[data-formula-preview-url]')?.getAttribute('data-formula-preview-url');
        if (!url || !input) {
            return;
        }
        let box = input.parentElement.querySelector('[data-formula-preview]');
        if (!box) {
            box = document.createElement('div');
            box.className = 'form-text';
            box.setAttribute('data-formula-preview', '');
            input.parentElement.appendChild(box);
        }
        const formula = input.value.trim();
        if (formula === '') {
            box.textContent = '';
            return;
        }
        const request = ++formulaRequest;
        clearTimeout(formulaTimer);
        formulaTimer = setTimeout(async () => {
            try {
                const response = await fetch(`${url}?formula=${encodeURIComponent(formula)}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                });
                const json = await response.json();
                if (request !== formulaRequest) {
                    return; // an older answer arrived after a newer one
                }
                box.textContent = json.message || '';
                box.classList.toggle('text-success', !!json.ok);
                box.classList.toggle('text-danger', !json.ok);
            } catch (error) {
                box.textContent = '';
            }
        }, 350);
    };

    // ---- Formula box: suggests field names while typing (↑ ↓ to move, Enter / Tab to pick, Esc to close) ----

    const formulaWords = () => {
        try {
            return JSON.parse(document.querySelector('[data-formula-words]')?.textContent || '[]');
        } catch (error) {
            return [];
        }
    };

    // The word being typed just before the cursor, e.g. "gro" in "basic + gro".
    const wordAtCursor = (input) => {
        const before = input.value.slice(0, input.selectionStart ?? input.value.length);
        const match = before.match(/[a-z_][a-z0-9_]*$/i);
        return match ? { text: match[0], start: before.length - match[0].length } : null;
    };

    const closeSuggestions = (input) => {
        input?.parentElement?.querySelector('[data-formula-suggest]')?.remove();
    };

    const pickSuggestion = (input, word) => {
        const typed = wordAtCursor(input);
        const caret = input.selectionStart ?? input.value.length;
        const start = typed ? typed.start : caret;
        input.value = input.value.slice(0, start) + word + input.value.slice(caret);
        const position = start + word.length;
        input.setSelectionRange(position, position);
        closeSuggestions(input);
        input.focus();
        input.dispatchEvent(new Event('input', { bubbles: true }));
    };

    const showSuggestions = (input) => {
        closeSuggestions(input);
        const typed = wordAtCursor(input);
        if (!typed) {
            return;
        }
        const needle = typed.text.toLowerCase();
        const words = formulaWords();
        // Words starting with what was typed first, then words containing it.
        const matches = words.filter((item) => item.word.toLowerCase().startsWith(needle))
            .concat(words.filter((item) => !item.word.toLowerCase().startsWith(needle) && item.word.toLowerCase().includes(needle)))
            .filter((item) => item.word.toLowerCase() !== needle)
            .slice(0, 8);
        if (!matches.length) {
            return;
        }
        const list = document.createElement('div');
        list.className = 'formula-suggest list-group shadow';
        list.setAttribute('data-formula-suggest', '');
        list.setAttribute('role', 'listbox');
        matches.forEach((item, index) => {
            const option = document.createElement('button');
            option.type = 'button';
            option.className = `list-group-item list-group-item-action py-1${index === 0 ? ' active' : ''}`;
            option.setAttribute('role', 'option');
            option.dataset.word = item.word;
            option.innerHTML = `<code>${escapeHtml(item.word)}</code>${item.text ? ` <span class="small text-muted">${escapeHtml(item.text)}</span>` : ''}`;
            // mousedown: pick before the box loses focus and closes the list.
            option.addEventListener('mousedown', (event) => {
                event.preventDefault();
                pickSuggestion(input, item.word);
            });
            list.appendChild(option);
        });
        input.parentElement.classList.add('position-relative');
        input.insertAdjacentElement('afterend', list);
    };

    const moveSuggestion = (input, step) => {
        const options = Array.from(input.parentElement.querySelectorAll('[data-formula-suggest] [data-word]'));
        if (!options.length) {
            return false;
        }
        const current = options.findIndex((option) => option.classList.contains('active'));
        const next = (current + step + options.length) % options.length;
        options.forEach((option, index) => option.classList.toggle('active', index === next));
        options[next].scrollIntoView({ block: 'nearest' });
        return true;
    };

    // ---- Settings → Font: the preview shows the picked font and size before saving ----
    const fontFiles = {
        public_sans: 'Public+Sans:wght@400;600', inter: 'Inter:wght@400;600', roboto: 'Roboto:wght@400;500',
        open_sans: 'Open+Sans:wght@400;600', noto_sans: 'Noto+Sans:wght@400;600&family=Noto+Sans+Devanagari:wght@400;600',
        poppins: 'Poppins:wght@400;600', lato: 'Lato:wght@400;700',
    };
    const previewFont = () => {
        const preview = document.querySelector('[data-font-preview]');
        const font = document.querySelector('[data-font-preview-select]');
        const size = document.querySelector('[data-font-size-select]');
        if (!preview || !font) {
            return;
        }
        const family = fontFiles[font.value];
        if (family && !document.querySelector(`link[data-font-file="${font.value}"]`)) {
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = `https://fonts.googleapis.com/css2?family=${family}&display=swap`;
            link.dataset.fontFile = font.value;
            document.head.appendChild(link);
        }
        preview.style.fontFamily = font.selectedOptions[0]?.dataset.stack || '';
        preview.style.fontSize = size?.selectedOptions[0]?.dataset.size || '';

        // Text colour: a preset, or the picked custom colour (muted text a little lighter).
        const colorSelect = document.querySelector('[data-font-color-select]');
        const custom = document.querySelector('[data-font-color-custom]');
        const option = colorSelect?.selectedOptions[0];
        const isCustom = colorSelect?.value === 'custom';
        custom?.closest('[data-font-color-custom-box]')?.classList.toggle('d-none', !isCustom);
        const tones = isCustom
            ? { body: custom.value, heading: custom.value, muted: `color-mix(in srgb, ${custom.value} 72%, #ffffff)` }
            : { body: option?.dataset.body || '', heading: option?.dataset.heading || '', muted: option?.dataset.muted || '' };
        // Hover colours.
        [['[data-preview-table-hover]', '[data-hover-table]'], ['[data-preview-other-hover]', '[data-hover-other]']].forEach(([sample, input]) => {
            const node = preview.querySelector(sample);
            const value = document.querySelector(input)?.value;
            if (node && value) {
                node.style.background = value;
            }
        });
        [['[data-preview-heading]', tones.heading], ['[data-preview-body]', tones.body], ['[data-preview-muted]', tones.muted]].forEach(([selector, value]) => {
            const node = preview.querySelector(selector);
            if (node) {
                node.style.setProperty('color', value || '', value ? 'important' : '');
            }
        });
    };

    // ---- start-up and events ----

    window.initEmployeeSheet = () => {
        initSelects(document, null);
        previewFont();
        $('.js-common-datatable').each(initDataTable);
        document.querySelectorAll('[data-common-modal-form] select[data-depends-on]').forEach((select) => {
            syncDependentSelects(select.form, select.getAttribute('data-depends-on'));
        });
        window.initAttendanceSheet();
        initSalaryMaster();
    };

    $(document).on('input change', '[data-common-modal-form] [name="pf_member_id"]', (event) => syncPfMemberCode(event.currentTarget.form));
    $(document).on('change', '[data-common-modal-form] select, [data-common-modal-form] input[type="checkbox"]', (event) => {
        const field = event.target;
        if (field.name && field.form?.querySelector(`select[data-depends-on="${field.name}"]`)) {
            syncDependentSelects(field.form, field.name);
        }
        syncShowIf(event.currentTarget.form);
    });
    $(document).on('change.select2', '#holidayModal [name="type"]', () => syncHolidayWeeklyOffForm(document.getElementById('holidayModal')));
    document.addEventListener('input', (event) => {
        if (event.target.matches('#payrollComponentModal [name="formula"]')) {
            showFormulaPreview(event.target);
        }
        if (event.target.matches('[data-autocomplete="formula"]') && event.isTrusted) {
            showSuggestions(event.target);
        }
    });
    document.addEventListener('keydown', (event) => {
        const input = event.target;
        if (!input.matches?.('[data-autocomplete="formula"]') || !input.parentElement.querySelector('[data-formula-suggest]')) {
            return;
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            moveSuggestion(input, event.key === 'ArrowDown' ? 1 : -1);
        } else if (event.key === 'Enter' || event.key === 'Tab') {
            const active = input.parentElement.querySelector('[data-formula-suggest] .active');
            if (active) {
                event.preventDefault(); // Enter must not submit the form while choosing
                pickSuggestion(input, active.dataset.word);
            }
        } else if (event.key === 'Escape') {
            event.stopPropagation(); // close the list, not the form
            closeSuggestions(input);
        }
    });
    document.addEventListener('focusout', (event) => {
        if (event.target.matches?.('[data-autocomplete="formula"]')) {
            closeSuggestions(event.target);
        }
    });
    // Editing a rule: explain the formula already in the box.
    document.addEventListener('shown.bs.modal', (event) => {
        if (event.target.id === 'payrollComponentModal') {
            showFormulaPreview(event.target.querySelector('[name="formula"]'));
        }
    });
    $(document).on('change', '#holidayModal [name="weekday"]', () => syncHolidayWeeklyOffForm(document.getElementById('holidayModal')));
    $(document).on('change', '[data-salary-employee-select]', (event) => prefillSalary(event.currentTarget));
    $(document).on('change input', '[data-font-preview-select], [data-font-size-select], [data-font-color-select], [data-font-color-custom], [data-hover-table], [data-hover-other]', previewFont);
    // Filters (select2 multi-selects fire jQuery's change).
    $(document).on('change', '[data-salary-filters] select', () => loadSalaryTable(true));

    document.addEventListener('click', (event) => {
        const { target } = event;

        // "Add" buttons outside a server-side list open their empty form.
        const createButton = target.closest('[data-open-create]');
        if (createButton) {
            window.openCreateModal(createButton.getAttribute('data-open-create'), createButton.getAttribute('data-title'));
            return;
        }

        const editButton = target.closest('.js-sheet-edit');
        if (editButton) {
            fillForm(editButton);
            return;
        }

        // Transferred salary: work out paid vs. correct first, then open the correction form filled with the difference.
        const correctionButton = target.closest('.js-salary-correction');
        if (correctionButton) {
            openCorrection(correctionButton);
            return;
        }

        const loginButton = target.closest('.js-employee-login');
        if (loginButton) {
            const modal = document.getElementById('employeeLoginModal');
            const form = document.getElementById('employeeLoginForm');
            if (modal && form) {
                form.reset();
                form.action = loginButton.getAttribute('data-action');
                document.getElementById('employeeLoginName').value = loginButton.getAttribute('data-name') || '';
                document.getElementById('employeeLoginEmail').value = loginButton.getAttribute('data-email') || '';
                // Only the roles of the employee's own category (Internal when they have none).
                const role = document.getElementById('employeeLoginRole');
                if (role) {
                    if (!role.allOptions) {
                        role.allOptions = Array.from(role.options).map((option) => option.cloneNode(true));
                    }
                    const group = loginButton.getAttribute('data-group') || 'internal';
                    const fits = role.allOptions.filter((option) => option.value !== '' && option.getAttribute('data-parent') === group);
                    role.replaceChildren(...role.allOptions.filter((option) => option.value === '').map((option) => option.cloneNode(true)),
                        ...fits.map((option) => option.cloneNode(true)));
                    const preset = fits.length === 1 ? fits[0] : fits.find((option) => option.hasAttribute('data-default'));
                    role.value = preset ? preset.value : '';
                    const help = document.getElementById('employeeLoginRoleHelp');
                    const groupName = loginButton.getAttribute('data-group-name') || 'Internal';
                    help.textContent = fits.length
                        ? `Roles of ${groupName}: this employee's login sees only ${group === 'internal' ? 'what the role allows' : groupName + ' employees'}.`
                        : `There is no active role for ${groupName} yet. Make one in Roles & Permissions first.`;
                    help.classList.toggle('text-danger', !fits.length);
                }
                bootstrap.Modal.getOrCreateInstance(modal).show();
            }
            return;
        }

        if (target.closest('.js-salary-master-add')) {
            prepareSalaryModal();
            return;
        }

        const sortButton = target.closest('[data-salary-sort]');
        if (sortButton) {
            const form = salaryFilters();
            const key = sortButton.getAttribute('data-salary-sort');
            form.elements.dir.value = form.elements.sort.value === key && form.elements.dir.value === 'asc' ? 'desc' : 'asc';
            form.elements.sort.value = key;
            loadSalaryTable(true);
            return;
        }

        const pageButton = target.closest('[data-salary-page]');
        if (pageButton) {
            if (!pageButton.disabled) {
                salaryFilters().elements.page.value = pageButton.getAttribute('data-salary-page');
                loadSalaryTable(false);
            }
            return;
        }

        if (target.closest('[data-salary-reset]')) {
            const form = salaryFilters();
            const { elements } = form;
            elements.search.value = '';
            // Multi-select filters: nothing picked, except Employees back to the usual "Working".
            form.querySelectorAll('select[multiple]').forEach((select) => {
                Array.from(select.options).forEach((option) => {
                    option.selected = select.id === 'salaryEmployeeStatus' && option.value === 'working';
                });
                $(select).trigger('change.select2');
            });
            elements.sort.value = 'serial';
            elements.dir.value = 'asc';
            loadSalaryTable(true);
            return;
        }

        const row = target.closest('[data-salary-row]');
        if (row && !target.closest('a, button')) {
            toggleSalaryRow(row);
        }
    });

    document.addEventListener('input', (event) => {
        const { target } = event;
        const salaryForm = target.closest('[data-salary-master-form]');
        if (salaryForm) {
            updateSalaryIndicator(salaryForm);
        }
        if (target.matches('[data-salary-filters] [name="search"]')) {
            window.clearTimeout(salarySearchTimer);
            salarySearchTimer = window.setTimeout(() => loadSalaryTable(true), SALARY_SEARCH_DELAY);
        }
    });

    document.addEventListener('change', (event) => {
        const { target } = event;
        const salaryForm = target.closest('[data-salary-master-form]');
        if (salaryForm) {
            updateSalaryIndicator(salaryForm);
        }
        if (target.matches('#holidayModal [name="type"]')) {
            syncHolidayWeeklyOffForm(document.getElementById('holidayModal'));
        }
    });

    document.addEventListener('keydown', (event) => {
        const { target } = event;
        // Enter in the search box searches right away instead of waiting.
        if (event.key === 'Enter' && target.matches?.('[data-salary-filters] [name="search"]')) {
            event.preventDefault();
            window.clearTimeout(salarySearchTimer);
            loadSalaryTable(true);
            return;
        }
        const row = target.closest?.('[data-salary-row]');
        if (row && target === row && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            toggleSalaryRow(row);
        }
    });

    document.addEventListener('submit', (event) => {
        if (event.target.closest('#holidayModal [data-common-modal-form]')) {
            syncHolidayWeeklyOffForm(document.getElementById('holidayModal'));
        }
    }, true);

    // Saving a salary reloads only the table, keeping search, filters and page.
    document.addEventListener('payroll:refresh', (event) => {
        if (event.detail === 'salary-master') {
            salaryPageCache.clear(); // saved data makes every remembered page outdated
            loadSalaryTable(false, true);
        }
    });

    document.addEventListener('DOMContentLoaded', () => window.initEmployeeSheet());
})();

/* Employees: tick rows (kept while paging, searching, filtering) → Delete ticked; or tick every employee the search / filters find. */
(() => {
    'use strict';

    let ticked = new Set();
    // "All that match": the list's state (search / filters) when it was chosen; null = only the ticked rows.
    let allState = null;
    let shownFor = null;

    const panel = () => document.querySelector('[data-employee-bulk]');
    const tableRoot = () => document.querySelector('[data-server-table="employees"]');
    const total = () => Number(tableRoot()?.querySelector('[data-st-foot]')?.dataset.total || 0);
    // The search / filters part of the list's state (not its page, size or sort).
    const filterKey = (state) => {
        const params = new URLSearchParams(state || '');
        ['page', 'per_page', 'sort', 'dir'].forEach((name) => params.delete(name));
        return params.toString();
    };
    const plural = (count) => `${count} employee${count === 1 ? '' : 's'}`;

    const refresh = () => {
        const box = panel();
        const root = tableRoot();
        if (!box || !root) {
            return;
        }
        // A new page (e.g. after deleting): start with nothing ticked.
        if (shownFor !== box) {
            shownFor = box;
            ticked = new Set();
            allState = null;
        }
        // The search / filters changed: "all that match" no longer means the same rows.
        if (allState !== null && filterKey(allState) !== filterKey(root.getAttribute('data-state'))) {
            allState = null;
            ticked = new Set();
        }
        const boxes = Array.from(root.querySelectorAll('[data-st-row-select]'));
        boxes.forEach((input) => {
            input.checked = allState !== null || ticked.has(input.value);
            input.closest('tr')?.classList.toggle('table-active', input.checked);
        });
        const all = root.querySelector('[data-st-select-all]');
        const on = boxes.filter((input) => input.checked).length;
        if (all) {
            all.checked = boxes.length > 0 && on === boxes.length;
            all.indeterminate = on > 0 && on < boxes.length;
        }
        const count = allState !== null ? total() : ticked.size;
        box.querySelector('[data-employee-bulk-count]').textContent = count
            ? (allState !== null ? `All ${plural(count)} that match are ticked` : `${plural(count)} ticked`)
            : 'Tick employees in the list to delete them together';
        // The whole page is ticked and more match: offer all of them.
        const offer = box.querySelector('[data-employee-bulk-all]');
        const more = allState === null && boxes.length > 0 && on === boxes.length && total() > ticked.size;
        offer.classList.toggle('d-none', !more);
        offer.textContent = more ? `Tick all ${total()} that match` : '';
        box.querySelector('[data-employee-bulk-clear]').classList.toggle('d-none', count === 0);
        box.querySelector('[data-employee-bulk-submit]').disabled = count === 0;
    };

    document.addEventListener('change', (event) => {
        const { target } = event;
        if (target.matches('[data-server-table="employees"] [data-st-row-select]')) {
            if (allState !== null) {
                // Leaving "all that match": keep this page's rows ticked, but this one.
                allState = null;
                tableRoot().querySelectorAll('[data-st-row-select]').forEach((input) => ticked.add(input.value));
            }
            target.checked ? ticked.add(target.value) : ticked.delete(target.value);
            refresh();
        } else if (target.matches('[data-server-table="employees"] [data-st-select-all]')) {
            if (!target.checked) {
                allState = null;
            }
            tableRoot().querySelectorAll('[data-st-row-select]').forEach((input) => {
                target.checked ? ticked.add(input.value) : ticked.delete(input.value);
            });
            refresh();
        }
    });

    document.addEventListener('server-table:shown', (event) => {
        if (event.target.matches?.('[data-server-table="employees"]')) {
            refresh();
        }
    });

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-employee-bulk-clear]')) {
            ticked.clear();
            allState = null;
            refresh();
        }
        if (event.target.closest('[data-employee-bulk-all]')) {
            allState = tableRoot()?.getAttribute('data-state') || '';
            refresh();
        }
    });

    // The ticked ids (or the list's search / filters for "all that match") go with the form,
    // before its confirm and AJAX submit.
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-employee-bulk]');
        if (!form) {
            return;
        }
        const holder = form.querySelector('[data-employee-bulk-ids]');
        holder.innerHTML = '';
        form.querySelector('[data-employee-bulk-table]').value = allState !== null ? allState : '';
        form.querySelector('[data-employee-bulk-all-matching]').value = allState !== null ? '1' : '';
        if (allState === null) {
            ticked.forEach((id) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = id;
                holder.appendChild(input);
            });
        }
    }, true);

    const init = () => refresh();
    window.initEmployeeBulk = init;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
