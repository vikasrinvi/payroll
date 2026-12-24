/*
 * Payroll report builder: one form for every report type.
 * Builds the filters/columns for the chosen dataset, runs the preview on the
 * server (debounced, cancellable, cached for a minute), exports Excel/CSV/PDF, prints and
 * saves reports for later.
 */
(() => {
    'use strict';

    const RUN_DELAY = 500;
    const CACHE_TTL = 60 * 1000;
    const NUMERIC_TYPES = ['money', 'number', 'days', 'percent'];

    // All wording comes from resources/lang/en/js.php (see window.payrollText in the layout).
    const t = (key, replace) => window.payrollText(key, replace);
    const toast = (message, type = 'success') => window.showPayrollToast?.(message, type);
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const jsonHeaders = () => ({ 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' });

    // Fixed employee columns: each cell marked data-sticky-col="n" sits right after columns 0..n-1.
    const stickColumns = (box) => {
        const table = box?.querySelector('[data-report-sticky-table]');
        if (!table) {
            return;
        }
        const offsets = [];
        const unstuck = new Set();
        // On a phone the fixed columns may use about half of the visible width; the rest scroll with the data.
        const limit = window.innerWidth < 768 ? (table.parentElement?.clientWidth || window.innerWidth) * 0.5 : Infinity;
        table.querySelectorAll('[data-sticky-col].is-unstuck').forEach((cell) => cell.classList.remove('is-unstuck'));
        const headers = [...table.querySelectorAll('thead th[data-sticky-col]')];
        const widthOf = (th) => th.getBoundingClientRect().width;
        // Which columns stay fixed: all on a computer; on a phone the serial no. and the
        // employee name first, then the others in order while they fit.
        const kept = new Set();
        let used = 0;
        const preferred = [
            headers.find((th) => th.classList.contains('report-sl')),
            headers.find((th) => th.querySelector('[data-report-sort="employee_name"]')),
            ...headers,
        ].filter(Boolean);
        preferred.forEach((th) => {
            if (kept.has(th) || (kept.size > 0 && used + widthOf(th) > limit)) {
                return;
            }
            kept.add(th);
            used += widthOf(th);
        });
        let left = 0;
        headers.forEach((th) => {
            const column = Number(th.getAttribute('data-sticky-col'));
            if (!kept.has(th)) {
                unstuck.add(column);
                return;
            }
            offsets[column] = left;
            left += widthOf(th);
        });
        table.querySelectorAll('[data-sticky-col]').forEach((cell) => {
            const column = Number(cell.getAttribute('data-sticky-col'));
            cell.classList.toggle('is-unstuck', unstuck.has(column));
            cell.style.left = unstuck.has(column) ? '' : `${offsets[column] || 0}px`;
        });
    };

    window.addEventListener('resize', () => stickColumns(document.getElementById('reportResult') || document));

    // Link could not be copied by itself: show it so it can be copied by hand.
    const showLink = (link) => {
        if (!window.Swal) {
            window.prompt(t('report_copy_prompt'), link);
            return;
        }
        window.Swal.fire({
            title: t('report_copy_title'),
            input: 'text',
            inputValue: link,
            inputAttributes: { readonly: 'readonly' },
            confirmButtonText: t('close'),
            allowOutsideClick: false,
            allowEscapeKey: false,
            buttonsStyling: false,
            customClass: { popup: 'payroll-confirm', confirmButton: 'btn btn-primary' },
            didOpen: () => window.Swal.getInput()?.select(),
        });
    };

    // A JSON response, or an Error carrying the server's message.
    const jsonOrThrow = async (response, fallback) => {
        const json = await response.json();
        if (!response.ok) {
            const errors = json.errors || {};
            throw new Error(Object.values(errors)[0]?.[0] || json.message || fallback);
        }
        return json;
    };

    window.initReportBuilder = () => {
        const root = document.querySelector('[data-report-builder-v2]');
        if (!root || root.dataset.ready === 'yes') {
            return;
        }
        root.dataset.ready = 'yes';

        const datasets = JSON.parse(root.querySelector('#reportDatasets').textContent);
        const initial = JSON.parse(root.querySelector('#reportParams').textContent);
        const defaults = JSON.parse(root.querySelector('#reportDefaults').textContent);
        const form = root.querySelector('#reportForm');
        const resultBox = root.querySelector('#reportResult');
        const columnsBox = root.querySelector('[data-report-columns]');
        const conditionsBox = root.querySelector('[data-report-conditions]');
        const conditionTemplate = root.querySelector('#reportConditionTemplate');
        const formulasBox = root.querySelector('[data-report-formulas]');
        const formulaTemplate = root.querySelector('#reportFormulaTemplate');
        const orderBox = root.querySelector('[data-report-order]');
        const orderFlag = root.querySelector('[data-column-order-flag]');
        const quickScroll = root.querySelector('[data-quick-scroll]');
        const quickFilter = root.querySelector('[data-quick-filter]');
        const datasetSelect = form.elements.dataset;
        const cache = new Map();
        let hasRun = !!resultBox.querySelector('[data-report-loaded]');
        let timer = null;
        let controller = null;
        let shownKey = null;

        // However the result gets on the page (first load, run, cache), pin its employee columns.
        if (resultBox && window.MutationObserver) {
            new MutationObserver(() => stickColumns(resultBox)).observe(resultBox, { childList: true });
            stickColumns(resultBox);
        }

        const dataset = () => datasets[datasetSelect.value] || datasets[Object.keys(datasets)[0]];

        // Multi-select filter as chips; re-run to pick up a changed placeholder.
        const initReportSelect = (select) => {
            if (!$.fn.select2) {
                return;
            }
            const $select = $(select);
            if ($select.data('select2')) {
                $select.select2('destroy');
            }
            $select.select2({ width: '100%', placeholder: select.getAttribute('data-placeholder'), allowClear: true, closeOnSelect: false });
        };

        // ---------- dataset-dependent parts of the form ----------

        const renderColumns = (selected) => {
            const ds = dataset();
            const useDefaults = !selected?.length;
            const sections = {};
            Object.entries(ds.columns).forEach(([key, column]) => {
                (sections[column.section] = sections[column.section] || []).push(key);
            });

            columnsBox.innerHTML = '';
            Object.entries(sections).forEach(([section, keys]) => {
                const group = document.createElement('div');
                group.className = 'report-column-section';
                const title = document.createElement('div');
                title.className = 'report-column-section-title';
                title.textContent = section || 'Other';
                group.appendChild(title);

                keys.forEach((key) => {
                    const column = ds.columns[key];
                    const label = document.createElement('label');
                    label.className = 'report-column-chip';
                    const input = document.createElement('input');
                    input.type = 'checkbox';
                    // Sent from the order list below (columns[] in the arranged order), not from here.
                    input.value = key;
                    input.checked = useDefaults ? !!column.default : selected.includes(key);
                    const text = document.createElement('span');
                    text.textContent = column.label;
                    label.append(input, text);
                    group.appendChild(label);
                });
                columnsBox.appendChild(group);
            });
        };

        // ---------- formula columns ----------

        const formulaRows = () => Array.from(formulasBox.querySelectorAll('.report-formula-row'));

        const renumberFormulas = () => {
            formulaRows().forEach((row, index) => {
                ['key', 'label', 'expr', 'type'].forEach((field) => {
                    row.querySelector(`[data-formula-${field}]`).name = `formulas[${index}][${field}]`;
                });
            });
        };

        // "Insert column": the report's number columns, then the formula columns above this one.
        const fillFormulaInsert = () => {
            const ds = dataset();
            formulaRows().forEach((row, index) => {
                const select = row.querySelector('[data-formula-insert]');
                select.innerHTML = '';
                select.appendChild(new Option(t('report_formula_insert'), ''));
                Object.values(ds.columns)
                    .filter((column) => NUMERIC_TYPES.includes(column.type))
                    .forEach((column) => select.appendChild(new Option(column.label, column.label)));
                formulaRows().slice(0, index).forEach((earlier) => {
                    const label = earlier.querySelector('[data-formula-label]').value.trim();
                    if (label) {
                        select.appendChild(new Option(`ƒ ${label}`, label));
                    }
                });
            });
        };

        const nextFormulaKey = () => {
            const used = formulaRows().map((row) => Number(row.querySelector('[data-formula-key]').value.slice(1)) || 0);
            return `f${Math.max(0, ...used) + 1}`;
        };

        const addFormula = (formula) => {
            const row = formulaTemplate.content.firstElementChild.cloneNode(true);
            row.querySelector('[data-formula-key]').value = formula?.key || nextFormulaKey();
            row.querySelector('[data-formula-label]').value = formula?.label || '';
            row.querySelector('[data-formula-expr]').value = formula?.expr || '';
            row.querySelector('[data-formula-type]').value = formula?.type || 'money';
            formulasBox.appendChild(row);
            renumberFormulas();
            fillFormulaInsert();
            return row;
        };

        // Puts "[Column]" where the cursor is in the formula.
        const insertColumn = (select) => {
            const row = select.closest('.report-formula-row');
            const input = row.querySelector('[data-formula-expr]');
            const text = `[${select.value}]`;
            const start = input.selectionStart ?? input.value.length;
            const end = input.selectionEnd ?? input.value.length;
            input.value = input.value.slice(0, start) + text + input.value.slice(end);
            select.value = '';
            input.focus();
            input.setSelectionRange(start + text.length, start + text.length);
        };

        // ---------- order of the columns ----------

        // Keys in the order they are shown; columns[] is sent from here.
        let order = [];
        let dragged = null;

        const pickedKeys = () => [
            ...Array.from(columnsBox.querySelectorAll('input[type="checkbox"]:checked')).map((input) => input.value),
            ...formulaRows().map((row) => row.querySelector('[data-formula-key]').value),
        ];

        const columnLabel = (key) => {
            const column = dataset().columns[key];
            if (column) {
                return column.label;
            }
            const row = formulaRows().find((formula) => formula.querySelector('[data-formula-key]').value === key);
            return row ? (row.querySelector('[data-formula-label]').value.trim() || t('report_formula_unnamed')) : key;
        };

        const renderOrder = () => {
            orderBox.innerHTML = '';
            order.forEach((key, index) => {
                const pill = document.createElement('span');
                pill.className = 'report-order-pill';
                pill.draggable = true;
                pill.setAttribute('data-order-key', key);
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'columns[]';
                hidden.value = key;
                const left = document.createElement('button');
                left.type = 'button';
                left.className = 'report-order-move';
                left.setAttribute('data-order-move', '-1');
                left.setAttribute('aria-label', t('report_move_left'));
                left.textContent = '‹';
                left.disabled = index === 0;
                const text = document.createElement('span');
                text.textContent = `${index + 1}. ${dataset().columns[key] ? '' : 'ƒ '}${columnLabel(key)}`;
                const right = left.cloneNode(true);
                right.setAttribute('data-order-move', '1');
                right.setAttribute('aria-label', t('report_move_right'));
                right.textContent = '›';
                right.disabled = index === order.length - 1;
                pill.append(hidden, left, text, right);
                orderBox.appendChild(pill);
            });
            orderBox.closest('.report-order-box').classList.toggle('d-none', order.length < 2);
        };

        // Follows the ticked columns: usual order, or (once arranged) new ones at the end.
        const syncOrder = () => {
            const picked = pickedKeys();
            order = orderFlag.value === '1'
                ? [...order.filter((key) => picked.includes(key)), ...picked.filter((key) => !order.includes(key))]
                : picked;
            renderOrder();
        };

        const arranged = (keys) => {
            order = keys;
            orderFlag.value = '1';
            renderOrder();
            markModified();
            scheduleRun();
        };

        const moveColumn = (key, step) => {
            const from = order.indexOf(key);
            const to = from + step;
            if (from < 0 || to < 0 || to >= order.length) {
                return;
            }
            const keys = [...order];
            keys.splice(to, 0, keys.splice(from, 1)[0]);
            arranged(keys);
            orderBox.querySelector(`[data-order-key="${key}"] [data-order-move="${step}"]`)?.focus();
        };

        const renderGroupOptions = (value) => {
            const select = form.elements.group_by;
            const ds = dataset();
            select.innerHTML = '';
            select.appendChild(new Option(t('report_no_grouping'), ''));
            Object.entries(ds.columns)
                .filter(([, column]) => !NUMERIC_TYPES.includes(column.type))
                .forEach(([key, column]) => select.appendChild(new Option(column.label, key)));
            select.value = value && ds.columns[value] ? value : '';
        };

        const fillConditionColumns = (select) => {
            const ds = dataset();
            const current = select.value;
            select.innerHTML = '';
            Object.entries(ds.columns).forEach(([key, column]) => select.appendChild(new Option(column.label, key)));
            if (current && ds.columns[current]) {
                select.value = current;
            }
        };

        const renumberConditions = () => {
            conditionsBox.querySelectorAll('.report-condition-row').forEach((row, index) => {
                row.querySelector('[data-condition-column]').name = `conditions[${index}][column]`;
                row.querySelector('[data-condition-op]').name = `conditions[${index}][op]`;
                row.querySelector('[data-condition-value]').name = `conditions[${index}][value]`;
            });
        };

        const syncConditionValue = (row) => {
            const op = row.querySelector('[data-condition-op]').value;
            const column = dataset().columns[row.querySelector('[data-condition-column]').value] || {};
            const value = row.querySelector('[data-condition-value]');
            value.classList.toggle('invisible', op === 'empty' || op === 'not_empty');
            value.type = ['date', 'month'].includes(column.type) ? column.type : 'text';
            if (column.type === 'yesno') {
                value.placeholder = t('report_value_yes_no');
            } else {
                value.placeholder = t(NUMERIC_TYPES.includes(column.type) ? 'report_value_number' : 'report_value_text');
            }
        };

        const addCondition = (condition) => {
            const row = conditionTemplate.content.firstElementChild.cloneNode(true);
            const column = row.querySelector('[data-condition-column]');
            fillConditionColumns(column);
            if (condition) {
                column.value = condition.column;
                row.querySelector('[data-condition-op]').value = condition.op;
                row.querySelector('[data-condition-value]').value = condition.value || '';
            }
            conditionsBox.appendChild(row);
            renumberConditions();
            syncConditionValue(row);
            return row;
        };

        // Salary Register only: Show as Table or Paysheet (the Paysheet's layout, its own columns and files).
        const syncLayout = () => {
            const ds = dataset();
            root.querySelectorAll('[data-only-dataset]').forEach((el) => {
                const show = el.getAttribute('data-only-dataset') === ds.key;
                el.classList.toggle('d-none', !show);
                el.querySelectorAll('input').forEach((input) => {
                    input.disabled = !show;
                });
            });
            const picked = form.querySelector('[data-report-layout]:checked');
            const paysheet = !!picked && !picked.disabled && picked.value === 'paysheet';
            root.querySelectorAll('[data-paysheet-only]').forEach((el) => {
                el.classList.toggle('d-none', !paysheet);
                el.querySelectorAll('input').forEach((input) => {
                    input.disabled = !paysheet;
                });
            });
            root.querySelectorAll('[data-paysheet-only-note]').forEach((el) => el.classList.toggle('d-none', !paysheet));
        };

        const applyDataset = (selectedColumns, keepConditions) => {
            const ds = dataset();
            root.querySelector('[data-dataset-description]').textContent = ds.description;
            syncLayout();

            root.querySelectorAll('[data-period]').forEach((el) => {
                const show = el.getAttribute('data-period') === ds.period;
                el.classList.toggle('d-none', !show);
                el.querySelectorAll('input').forEach((input) => {
                    input.disabled = !show;
                });
            });
            root.querySelectorAll('[data-period-label]').forEach((el) => {
                el.textContent = ds.period_label;
            });

            root.querySelectorAll('[data-filter]').forEach((el) => {
                const show = ds.filters.includes(el.getAttribute('data-filter'));
                el.classList.toggle('d-none', !show);
                el.querySelectorAll('select, input').forEach((input) => {
                    // A category user's Employee Category stays locked (employee-picker.js).
                    input.disabled = !show || input.hasAttribute('data-category-locked');
                });
            });
            // Nothing picked = this report's usual employees (shown as the placeholder).
            const statusSelect = form.querySelector('[name="employee_status[]"]');
            statusSelect.setAttribute('data-placeholder', t('report_status_default', { status: ds.default_employee_status }));
            initReportSelect(statusSelect);

            renderColumns(selectedColumns);
            renderGroupOptions(initial.dataset === ds.key ? initial.group_by : '');
            if (!keepConditions) {
                conditionsBox.innerHTML = '';
                // Formulas name this report's columns; another report starts without them.
                formulasBox.innerHTML = '';
                orderFlag.value = '0';
            }
            fillFormulaInsert();
            syncOrder();
            conditionsBox.querySelectorAll('[data-condition-column]').forEach(fillConditionColumns);
        };

        // ---------- running the report ----------

        const query = (extra = {}) => {
            const params = new URLSearchParams(new FormData(form));
            Object.entries(extra).forEach(([key, value]) => params.set(key, value));
            return params;
        };

        // Page size for Print, PDF and Excel (remembered in this browser; not part of the report itself).
        const PAGE_STORE = 'payroll-report-page';
        const paperSelect = root.querySelector('[data-report-paper]');
        const orientationSelect = root.querySelector('[data-report-orientation]');
        const pageChoice = () => ({ paper: paperSelect.value, orientation: orientationSelect.value });
        const showPageChoice = () => {
            root.querySelector('[data-report-page-label]').textContent = `${paperSelect.selectedOptions[0].text.split(' (')[0]} · ${orientationSelect.selectedOptions[0].text}`;
        };
        try {
            const saved = JSON.parse(localStorage.getItem(PAGE_STORE) || 'null');
            if (saved && Array.from(paperSelect.options).some((option) => option.value === saved.paper)) {
                paperSelect.value = saved.paper;
            }
            if (saved && Array.from(orientationSelect.options).some((option) => option.value === saved.orientation)) {
                orientationSelect.value = saved.orientation;
            }
        } catch (error) {
            // Storage blocked or unreadable: A4 · Auto.
        }
        showPageChoice();

        const show = (key, html) => {
            const firstTime = !hasRun;
            resultBox.innerHTML = html;
            stickColumns(resultBox);
            // Paysheet layout: its Columns / page choices remembered in this browser, as on the Paysheet page.
            window.applyColumnPrefs?.(resultBox);
            shownKey = key;
            hasRun = true;
            window.history.replaceState(window.history.state, '', `${root.getAttribute('data-page-url')}?run=1&${key}`);
            if (firstTime) {
                resultBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        };

        const run = (force = false) => {
            window.clearTimeout(timer);
            const key = query().toString();
            if (!force && key === shownKey) {
                return;
            }

            const hit = cache.get(key);
            if (!force && hit && Date.now() - hit.at < CACHE_TTL) {
                show(key, hit.html);
                return;
            }

            controller?.abort();
            controller = window.AbortController ? new AbortController() : null;
            const mine = controller;
            resultBox.classList.add('is-loading');

            fetch(`${root.getAttribute('data-preview-url')}?${key}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                signal: mine?.signal,
            })
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(t('report_failed'));
                    }
                    return response.json();
                })
                .then((json) => {
                    cache.set(key, { html: json.html, at: Date.now() });
                    show(key, json.html);
                })
                .catch((error) => {
                    if (error.name !== 'AbortError') {
                        toast(error.message, 'danger');
                    }
                })
                .finally(() => {
                    if (mine === controller) {
                        resultBox.classList.remove('is-loading');
                    }
                });
        };

        const scheduleRun = () => {
            if (!hasRun) {
                return; // wait for the first "Show report"
            }
            form.elements.page.value = 1;
            window.clearTimeout(timer);
            timer = window.setTimeout(() => run(), RUN_DELAY);
        };

        const download = async (format) => {
            const FORMAT = format.toUpperCase();
            const params = query({ format, ...pageChoice() });
            params.delete('page');
            const button = root.querySelector('[data-report-download]');
            const original = button.innerHTML;
            button.disabled = true;
            button.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> ${t('report_preparing', { format: FORMAT })}`;

            try {
                const response = await fetch(`${root.getAttribute('data-export-url')}?${params}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                // Made in the background: followed and downloaded by itself when it is ready (public/js/tasks.js).
                if ((response.headers.get('Content-Type') || '').includes('application/json')) {
                    const json = await response.json();
                    if (!response.ok || !json.task) {
                        throw new Error(json.message || t('report_export_failed', { format: FORMAT }));
                    }
                    toast(json.message, 'info');
                    window.trackTask?.(json.task, { download: true });
                    return;
                }
                if (!response.ok) {
                    throw new Error(t('report_export_failed', { format: FORMAT }));
                }
                const match = (response.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)"?/i);
                const name = match ? match[1] : `payroll-report.${format}`;
                const link = document.createElement('a');
                link.href = URL.createObjectURL(await response.blob());
                link.download = name;
                document.body.appendChild(link);
                link.click();
                window.setTimeout(() => {
                    URL.revokeObjectURL(link.href);
                    link.remove();
                }, 1000);
                toast(t('report_downloaded', { format: FORMAT, file: name }));
            } catch (error) {
                toast(error.message, 'danger');
            } finally {
                button.disabled = false;
                button.innerHTML = original;
            }
        };

        const refreshTemplates = (html) => {
            const box = root.querySelector('[data-report-templates]');
            if (box && html) {
                box.innerHTML = html;
            }
        };

        const deleteTemplate = async (deleteButton) => {
            try {
                const response = await fetch(deleteButton.getAttribute('data-report-template-delete'), {
                    method: 'DELETE',
                    headers: jsonHeaders(),
                });
                const json = await jsonOrThrow(response, t('report_delete_failed'));
                refreshTemplates(json.templates);
                toast(json.message);
            } catch (error) {
                toast(error.message, 'danger');
            }
        };

        // ---------- ready-report cards, reset, filter count ----------

        // Exactly two rows of cards are visible (whatever the screen width); the rest scrolls.
        // The selected card is scrolled into view.
        const fitQuickCards = () => {
            if (!quickScroll || !document.body.contains(quickScroll)) {
                return;
            }
            const cards = Array.from(root.querySelectorAll('[data-quick-card]')).filter((card) => !card.classList.contains('d-none'));
            if (!cards.length) {
                return;
            }
            const tops = [...new Set(cards.map((card) => card.offsetTop))].sort((a, b) => a - b);
            const rowGap = tops.length > 1 ? tops[1] - tops[0] : cards[0].offsetHeight;
            quickScroll.style.maxHeight = `${rowGap + cards[0].offsetHeight + 8}px`;

            const active = root.querySelector('.quick-report-card.is-active');
            if (active) {
                const top = active.getBoundingClientRect().top - quickScroll.getBoundingClientRect().top + quickScroll.scrollTop;
                quickScroll.scrollTo({ top: Math.max(0, top - 4), behavior: 'auto' });
            }
        };

        const markModified = () => root.querySelector('[data-report-modified]')?.classList.remove('d-none');

        const activeFilterCount = () => {
            const picked = Array.from(form.querySelectorAll('select.js-report-select'))
                .filter((select) => !select.disabled && select.selectedOptions.length).length;
            return picked
                + conditionsBox.querySelectorAll('.report-condition-row').length
                + (form.elements.group_by.value ? 1 : 0)
                + (form.elements.search.value.trim() ? 1 : 0);
        };

        const updateFilterCount = () => {
            const badge = root.querySelector('[data-filter-count]');
            const count = activeFilterCount();
            badge.textContent = count;
            badge.classList.toggle('d-none', count === 0);
        };

        const resetFilters = () => {
            ['month_from', 'month_to', 'year', 'date_from', 'date_to', 'as_on'].forEach((name) => {
                form.elements[name].value = defaults[name];
            });
            ['group_by', 'search', 'title', 'sort_by'].forEach((name) => {
                form.elements[name].value = '';
            });
            form.elements.sort_dir.value = 'asc';
            form.elements.mode.value = 'detail';
            form.elements.match.value = 'all';
            $(form).find('.js-report-select').val(null).trigger('change.select2');
            conditionsBox.innerHTML = '';
            formulasBox.innerHTML = '';
            orderFlag.value = '0';
            renderColumns(null);
            syncOrder();
            form.elements.page.value = 1;
            markModified();
            updateFilterCount();
            if (hasRun) {
                run(true);
            }
            toast(t('report_filters_reset'));
        };

        const copyLink = () => {
            // The link opens this exact report as a PDF in the browser (not the report builder).
            const pdf = new URL(root.getAttribute('data-export-url'), window.location.href);
            const link = `${pdf.origin}${pdf.pathname}?format=pdf&view=1&${query(pageChoice())}`;
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(link).then(() => toast(t('report_link_copied')), () => showLink(link));
            } else {
                showLink(link);
            }
        };

        // ---------- events ----------

        datasetSelect.addEventListener('change', () => {
            // A different report: start clean (title/sort/grouping belonged to the previous one).
            form.elements.sort_by.value = '';
            form.elements.sort_dir.value = 'asc';
            form.elements.title.value = '';
            form.elements.mode.value = 'detail';
            applyDataset(null, false);
            scheduleRun();
        });

        // Rows per page beside the report's pages: same as the builder's "Rows per page on screen".
        resultBox.addEventListener('change', (event) => {
            const perPage = event.target.closest('[data-report-per-page]');
            if (!perPage) {
                return;
            }
            form.elements.per_page.value = perPage.value;
            form.elements.page.value = 1;
            markModified();
            run(false);
        });

        form.addEventListener('change', (event) => {
            if (event.target.closest('[data-report-page-box]')) {
                showPageChoice();
                try {
                    localStorage.setItem(PAGE_STORE, JSON.stringify(pageChoice()));
                } catch (error) {
                    // Storage blocked: kept until the page closes.
                }
                return;
            }
            markModified();
            updateFilterCount();
            if (event.target === datasetSelect) {
                return;
            }
            if (event.target.matches('[data-report-layout]')) {
                syncLayout();
            }
            if (event.target.matches('[data-formula-insert]')) {
                if (event.target.value) {
                    insertColumn(event.target);
                    scheduleRun();
                }
                return;
            }
            if (columnsBox.contains(event.target)) {
                syncOrder();
            }
            const row = event.target.closest('.report-condition-row');
            if (row) {
                syncConditionValue(row);
            }
            scheduleRun();
        });

        form.addEventListener('input', (event) => {
            updateFilterCount();
            if (event.target.matches('[data-formula-label]')) {
                renderOrder();
                fillFormulaInsert();
            }
            if (event.target.matches('[name="search"], [data-condition-value], [name="title"], [data-formula-label], [data-formula-expr]')) {
                scheduleRun();
            }
        });

        $(form).find('.js-report-select').each((index, select) => initReportSelect(select)).on('change', () => {
            markModified();
            updateFilterCount();
            scheduleRun();
        });

        quickFilter.addEventListener('input', () => {
            const needle = quickFilter.value.trim().toLowerCase();
            let shown = 0;
            root.querySelectorAll('[data-quick-card]').forEach((card) => {
                const match = !needle || card.getAttribute('data-search').includes(needle);
                card.classList.toggle('d-none', !match);
                shown += match ? 1 : 0;
            });
            root.querySelector('[data-quick-empty]').classList.toggle('d-none', shown > 0);
            fitQuickCards();
        });

        root.addEventListener('click', (event) => {
            const { target } = event;

            if (target.closest('[data-report-run]')) {
                form.elements.page.value = 1;
                run(true);
                return;
            }
            if (target.closest('[data-report-reset]')) {
                resetFilters();
                return;
            }
            if (target.closest('[data-report-copy-link]')) {
                copyLink();
                return;
            }
            // Print: every line as a PDF in a new tab (it waits there until the PDF is ready).
            if (target.closest('[data-report-print]')) {
                const params = query({ format: 'pdf', view: 1, ...pageChoice() });
                params.delete('page');
                window.open(`${root.getAttribute('data-export-url')}?${params}`, '_blank', 'noopener');
                return;
            }
            const exportButton = target.closest('[data-report-export]');
            if (exportButton) {
                download(exportButton.getAttribute('data-report-export'));
                return;
            }
            if (target.closest('[data-add-condition]')) {
                addCondition(null).querySelector('[data-condition-value]').focus();
                updateFilterCount();
                return;
            }
            if (target.closest('[data-add-formula]')) {
                addFormula(null).querySelector('[data-formula-label]').focus();
                syncOrder();
                return;
            }
            const removeFormula = target.closest('[data-remove-formula]');
            if (removeFormula) {
                removeFormula.closest('.report-formula-row').remove();
                renumberFormulas();
                fillFormulaInsert();
                syncOrder();
                markModified();
                scheduleRun();
                return;
            }
            const move = target.closest('[data-order-move]');
            if (move) {
                moveColumn(move.closest('[data-order-key]').getAttribute('data-order-key'), Number(move.getAttribute('data-order-move')));
                return;
            }
            if (target.closest('[data-column-order-reset]')) {
                orderFlag.value = '0';
                syncOrder();
                markModified();
                scheduleRun();
                return;
            }
            const remove = target.closest('[data-remove-condition]');
            if (remove) {
                remove.closest('.report-condition-row').remove();
                renumberConditions();
                updateFilterCount();
                scheduleRun();
                return;
            }
            const preset = target.closest('[data-columns-preset]');
            if (preset) {
                const mode = preset.getAttribute('data-columns-preset');
                const ds = dataset();
                columnsBox.querySelectorAll('input[type="checkbox"]').forEach((input) => {
                    input.checked = mode === 'all' || (mode !== 'none' && !!ds.columns[input.value].default);
                });
                syncOrder();
                scheduleRun();
                return;
            }
            const sort = target.closest('[data-report-sort]');
            if (sort) {
                const key = sort.getAttribute('data-report-sort');
                const { elements } = form;
                elements.sort_dir.value = elements.sort_by.value === key && elements.sort_dir.value === 'asc' ? 'desc' : 'asc';
                elements.sort_by.value = key;
                elements.page.value = 1;
                run(false);
                return;
            }
            const page = target.closest('[data-report-page]');
            if (page && !page.disabled) {
                form.elements.page.value = page.getAttribute('data-report-page');
                run(false);
                resultBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
                return;
            }
            if (target.closest('[data-report-save]')) {
                const modal = document.getElementById('reportSaveModal');
                modal.querySelector('[name="template_name"]').value = form.elements.title.value || '';
                bootstrap.Modal.getOrCreateInstance(modal).show();
                return;
            }
            const deleteButton = target.closest('[data-report-template-delete]');
            if (deleteButton) {
                window.payrollConfirm({
                    title: t('report_delete_title'),
                    text: t('report_delete_confirm', { name: deleteButton.getAttribute('data-name') }),
                    irreversible: true,
                }).then((yes) => {
                    if (yes) {
                        deleteTemplate(deleteButton);
                    }
                });
            }
        });

        const saveForm = document.querySelector('[data-report-save-form]');
        if (saveForm && saveForm.dataset.ready !== 'yes') {
            saveForm.dataset.ready = 'yes';
            saveForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                const body = query();
                body.set('template_name', saveForm.elements.template_name.value);
                body.set('shared', saveForm.elements.shared.checked ? '1' : '0');
                try {
                    const response = await fetch(root.getAttribute('data-template-url'), { method: 'POST', body, headers: jsonHeaders() });
                    const json = await jsonOrThrow(response, t('report_save_failed'));
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('reportSaveModal')).hide();
                    refreshTemplates(json.templates);
                    toast(json.message);
                    // The saved name is the report's title from now on: on screen and in every download.
                    form.elements.title.value = saveForm.elements.template_name.value.trim();
                    if (hasRun) {
                        run(true);
                    }
                } catch (error) {
                    toast(error.message, 'danger');
                }
            });
        }

        // Drag a column in the order list to its new place.
        orderBox.addEventListener('dragstart', (event) => {
            const pill = event.target.closest('[data-order-key]');
            dragged = pill ? pill.getAttribute('data-order-key') : null;
            pill?.classList.add('is-dragging');
            event.dataTransfer?.setData('text/plain', dragged || '');
        });
        orderBox.addEventListener('dragover', (event) => {
            if (dragged) {
                event.preventDefault();
            }
        });
        orderBox.addEventListener('drop', (event) => {
            event.preventDefault();
            const pill = event.target.closest('[data-order-key]');
            const key = pill?.getAttribute('data-order-key');
            if (!dragged || !key || key === dragged) {
                return;
            }
            const box = pill.getBoundingClientRect();
            const after = event.clientX > box.left + box.width / 2;
            const keys = order.filter((item) => item !== dragged);
            keys.splice(keys.indexOf(key) + (after ? 1 : 0), 0, dragged);
            arranged(keys);
        });
        orderBox.addEventListener('dragend', () => {
            dragged = null;
            orderBox.querySelectorAll('.is-dragging').forEach((pill) => pill.classList.remove('is-dragging'));
        });

        // ---------- first paint ----------
        (initial.formulas || []).forEach((formula) => addFormula(formula));
        order = initial.column_order ? [...(initial.columns || [])] : [];
        applyDataset(initial.columns, true);
        (initial.conditions || []).forEach((condition) => addCondition(condition));
        updateFilterCount();
        fitQuickCards();
        window.addEventListener('resize', fitQuickCards);
        if (hasRun) {
            shownKey = query().toString();
            cache.set(shownKey, { html: resultBox.innerHTML, at: Date.now() });
        }
    };

    document.addEventListener('DOMContentLoaded', window.initReportBuilder);
})();
