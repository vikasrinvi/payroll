/*
 * Server-side lists (shared/server-table.blade.php): search, filters, sorting and
 * paging are done by the database; the browser only swaps the table body.
 * - Search waits until typing stops; older requests are cancelled.
 * - Pages seen in the last minute are reused; the next page is prefetched.
 * - Each table's state lives in the page URL (?<key>=...), so refresh, and the
 *   page re-render after Save/Delete, come back to the same search and page.
 */
(() => {
    'use strict';

    const SEARCH_DELAY = window.PAYROLL_SEARCH_DELAY || 450;
    const CACHE_TTL = 60 * 1000;
    let tables = {};

    const toast = (message, type = 'danger') => window.showPayrollToast?.(message, type);

    const bodyHtml = (root) => {
        const body = root.querySelector('[data-st-body]');
        const foot = root.querySelector('[data-st-foot]');
        return (body ? body.outerHTML : '') + (foot ? foot.outerHTML : '');
    };

    const syncSortHeaders = (state) => {
        const sort = state.form.elements.sort.value;
        const asc = state.form.elements.dir.value === 'asc';
        state.root.querySelectorAll('[data-st-sort]').forEach((button) => {
            const active = button.getAttribute('data-st-sort') === sort;
            const direction = asc ? 'ascending' : 'descending';
            const icon = asc ? 'ti-arrow-up' : 'ti-arrow-down';
            button.classList.toggle('is-active', active);
            button.closest('th').setAttribute('aria-sort', active ? direction : 'none');
            button.querySelector('.ti').className = `ti ${active ? icon : 'ti-arrows-sort'}`;
        });
    };

    const applyQuery = (state, search) => {
        const params = new URLSearchParams(search);
        for (const field of state.form.elements) {
            if (!field.name) {
                continue;
            }
            if (field.multiple) {
                // f_status[]=1&f_status[]=2 -> both options picked
                const picked = params.getAll(field.name);
                Array.from(field.options).forEach((option) => {
                    option.selected = picked.includes(option.value);
                });
                window.jQuery?.(field).trigger('change.select2');
            } else if (params.has(field.name)) {
                field.value = params.get(field.name);
            }
        }
        syncSortHeaders(state);
    };

    const query = (state, overrides = {}) => {
        const params = new URLSearchParams(new FormData(state.form));
        params.set('search', (params.get('search') || '').trim());
        Object.entries(overrides).forEach(([name, value]) => params.set(name, value));
        return params.toString();
    };

    const cached = (state, key) => {
        const hit = state.cache.get(key);
        if (hit && Date.now() - hit.at < CACHE_TTL) {
            return hit.html;
        }
        state.cache.delete(key);
        return null;
    };

    const fetchRows = (state, key, signal) => fetch(`${state.root.getAttribute('data-url')}?${key}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        signal,
    })
        .then((response) => {
            if (!response.ok) {
                throw new Error(window.payrollText ? window.payrollText('table_load_failed') : 'Could not load the list.');
            }
            return response.json();
        })
        .then((json) => {
            state.cache.set(key, { html: json.html, at: Date.now() });
            return json.html;
        });

    const prefetchNext = (state) => {
        const next = state.root.querySelector('[data-st-next]:not([disabled])');
        if (!next) {
            return;
        }
        const key = query(state, { page: next.getAttribute('data-st-page') });
        if (cached(state, key)) {
            return;
        }
        const idle = window.requestIdleCallback || ((callback) => window.setTimeout(callback, 250));
        idle(() => fetchRows(state, key).catch(() => { /* best effort */ }));
    };

    const show = (state, key, html) => {
        const table = state.root.querySelector('table');
        const template = document.createElement('template');
        template.innerHTML = html;
        // Rows go into the table; the count and pages go below it (outside the sideways scroll).
        table.querySelectorAll('[data-st-body]').forEach((node) => node.remove());
        const body = template.content.querySelector('[data-st-body]');
        if (body) {
            table.appendChild(body);
        }
        const slot = state.root.querySelector('[data-st-foot-slot]');
        const foot = template.content.querySelector('[data-st-foot]');
        if (slot) {
            slot.replaceChildren(...(foot ? [foot] : []));
        }
        state.shown = key;
        state.root.setAttribute('data-state', key);
        syncSortHeaders(state);

        // Pages that act on the rows (e.g. ticked rows) hear when new rows are shown.
        state.root.dispatchEvent(new CustomEvent('server-table:shown', { bubbles: true }));

        const params = new URLSearchParams(window.location.search);
        params.set(state.key, key);
        window.history.replaceState(window.history.state, '', `${window.location.pathname}?${params}`);
        prefetchNext(state);
    };

    const load = (state, force = false) => {
        window.clearTimeout(state.timer);
        const key = query(state);
        if (!force && key === state.shown) {
            return;
        }
        const hit = force ? null : cached(state, key);
        state.controller?.abort();
        if (hit) {
            show(state, key, hit);
            return;
        }

        state.controller = window.AbortController ? new AbortController() : null;
        const mine = state.controller;
        const wrap = state.root.querySelector('.server-table-wrap');
        wrap.classList.add('is-loading');

        fetchRows(state, key, mine?.signal)
            .then((html) => show(state, key, html))
            .catch((error) => {
                if (error.name !== 'AbortError') {
                    toast(error.message);
                }
            })
            .finally(() => {
                if (mine === state.controller) {
                    wrap.classList.remove('is-loading');
                }
            });
    };

    const setup = (root) => {
        const key = root.getAttribute('data-server-table');
        const state = {
            key,
            root,
            form: root.querySelector('[data-st-form]'),
            controller: null,
            timer: null,
            shown: root.getAttribute('data-state'),
            cache: new Map(),
        };
        tables[key] = state;
        state.cache.set(state.shown, { html: bodyHtml(root), at: Date.now() });

        // Page re-rendered with defaults (e.g. after a save) but the URL remembers another view.
        const wanted = new URLSearchParams(window.location.search).get(key);
        if (wanted && wanted !== state.shown) {
            applyQuery(state, wanted);
            load(state, true);
        } else {
            prefetchNext(state);
        }
    };

    const stateFor = (element) => {
        const root = element.closest('[data-server-table]');
        return root ? tables[root.getAttribute('data-server-table')] : null;
    };

    const firstPage = (state) => {
        state.form.elements.page.value = 1;
        load(state);
    };

    document.addEventListener('input', (event) => {
        if (!event.target.matches('[data-st-form] [name="search"]')) {
            return;
        }
        const state = stateFor(event.target);
        window.clearTimeout(state.timer);
        state.timer = window.setTimeout(() => firstPage(state), SEARCH_DELAY);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target.matches?.('[data-st-form] [name="search"]')) {
            event.preventDefault();
            firstPage(stateFor(event.target));
        }
    });

    // Free inputs (a range, a month): reload when the value is set.
    document.addEventListener('change', (event) => {
        if (event.target.matches('[data-st-form] [data-st-extra]')) {
            firstPage(stateFor(event.target));
        }
    });

    // jQuery also hears select2's change (multi-select filters), not only the browser's.
    $(document).on('change', '[data-st-form] select', (event) => firstPage(stateFor(event.currentTarget)));

    // Download CSV: made in the background and downloaded when ready (public/js/tasks.js);
    // a small one that is ready at once comes straight back as the file.
    const exportCsv = async (url, button) => {
        button.disabled = true;
        try {
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json, text/csv' } });
            if ((response.headers.get('Content-Type') || '').includes('application/json')) {
                const json = await response.json();
                if (!response.ok || !json.task) {
                    throw new Error(json.message || (window.payrollText ? window.payrollText('something_wrong') : 'Could not download.'));
                }
                window.showPayrollToast?.(json.message, 'info');
                window.trackTask?.(json.task, { download: true });
                return;
            }
            if (!response.ok) {
                throw new Error(window.payrollText ? window.payrollText('something_wrong') : 'Could not download.');
            }
            const name = (response.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)"?/)?.[1] || 'export.csv';
            const link = document.createElement('a');
            link.href = URL.createObjectURL(await response.blob());
            link.download = name;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(link.href), 10000);
        } catch (error) {
            toast(error.message);
        } finally {
            button.disabled = false;
        }
    };

    document.addEventListener('click', (event) => {
        const { target } = event;
        const state = target.closest('[data-server-table]') ? stateFor(target) : null;
        if (!state) {
            return;
        }

        const sort = target.closest('[data-st-sort]');
        if (sort) {
            const key = sort.getAttribute('data-st-sort');
            const { elements } = state.form;
            elements.dir.value = elements.sort.value === key && elements.dir.value === 'asc' ? 'desc' : 'asc';
            elements.sort.value = key;
            firstPage(state);
            return;
        }

        const page = target.closest('[data-st-page]');
        if (page) {
            if (!page.disabled) {
                state.form.elements.page.value = page.getAttribute('data-st-page');
                load(state);
            }
            return;
        }

        if (target.closest('[data-st-reset]')) {
            state.form.querySelectorAll('select[name^="f_"]').forEach((select) => {
                Array.from(select.options).forEach((option) => {
                    option.selected = false;
                });
                window.jQuery?.(select).trigger('change.select2');
            });
            state.form.elements.search.value = '';
            state.form.querySelectorAll('[data-st-extra]').forEach((input) => {
                input.value = '';
            });
            firstPage(state);
            return;
        }

        if (target.closest('[data-st-export]')) {
            const exportQuery = new URLSearchParams(query(state));
            exportQuery.delete('page');
            exportCsv(`${state.root.getAttribute('data-export-url')}?${exportQuery}`, target.closest('[data-st-export]'));
            return;
        }

        const add = target.closest('[data-st-add]');
        if (add && window.openCreateModal) {
            window.openCreateModal(add.getAttribute('data-modal-id'), add.getAttribute('data-title'));
        }
    });

    window.initServerTables = () => {
        tables = {};
        document.querySelectorAll('[data-server-table]').forEach(setup);
    };

    document.addEventListener('DOMContentLoaded', window.initServerTables);
})();
