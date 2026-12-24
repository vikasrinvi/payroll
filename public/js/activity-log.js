/* Activity log: tabs, filters, search and pages reload only the table (always the latest entries). */
(() => {
    'use strict';

    const SEARCH_DELAY = window.PAYROLL_SEARCH_DELAY || 450;
    let searchTimer = null;
    let controller = null;

    const card = () => document.querySelector('[data-activity-log]');

    const params = (root, page) => {
        const form = root.querySelector('[data-log-filters]');
        const query = new URLSearchParams(new FormData(form));
        query.set('page', page || 1);
        for (const key of Array.from(query.keys())) {
            if (query.get(key) === '' && key !== 'module') {
                query.delete(key);
            }
        }
        if (!query.get('module')) {
            query.delete('module');
        }
        return query;
    };

    const setActiveTab = (root, isActive) => {
        root.querySelectorAll('[data-log-tab]').forEach((tab) => {
            const active = isActive(tab);
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
    };

    const load = (root, page) => {
        const body = root.querySelector('[data-log-body]');
        const query = params(root, page);
        controller?.abort();
        controller = window.AbortController ? new AbortController() : null;
        body.classList.add('is-loading');

        window.history.replaceState(window.history.state, '', `${root.dataset.url}?${query}`);
        query.set('partial', '1');

        fetch(`${root.dataset.url}?${query}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            signal: controller?.signal,
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(window.payrollText('something_wrong'));
                }
                return response.json();
            })
            .then((json) => {
                body.innerHTML = json.html;
                root.querySelectorAll('[data-log-count]').forEach((badge) => {
                    const key = badge.getAttribute('data-log-count');
                    const total = key === '' ? json.all : (json.counts[key] || 0);
                    badge.textContent = Number(total).toLocaleString('en-IN');
                });
                const clear = root.querySelector('[data-log-clear]');
                if (clear) {
                    clear.disabled = !json.has_filters;
                }
            })
            .catch((error) => {
                if (error.name !== 'AbortError') {
                    window.showPayrollToast?.(error.message, 'danger');
                }
            })
            .finally(() => body.classList.remove('is-loading'));
    };

    document.addEventListener('click', (event) => {
        const root = card();
        if (!root || !root.contains(event.target)) {
            return;
        }

        const tab = event.target.closest('[data-log-tab]');
        if (tab) {
            setActiveTab(root, (other) => other === tab);
            root.querySelector('[data-log-filters] [name="module"]').value = tab.getAttribute('data-log-tab');
            load(root, 1);
            return;
        }

        if (event.target.closest('[data-log-refresh]')) {
            load(root, 1);
            return;
        }

        if (event.target.closest('[data-log-clear]')) {
            const form = root.querySelector('[data-log-filters]');
            ['search', 'from', 'to', 'module'].forEach((name) => {
                form.elements[name].value = '';
            });
            form.querySelectorAll('select[multiple]').forEach((select) => {
                Array.from(select.options).forEach((option) => {
                    option.selected = false;
                });
                $(select).trigger('change.select2');
            });
            // Back to the "All" tab.
            setActiveTab(root, (other) => other.getAttribute('data-log-tab') === '');
            clearTimeout(searchTimer);
            load(root, 1);
            return;
        }

        // Page links inside the table.
        const pageLink = event.target.closest('[data-log-pages] a[href]');
        if (pageLink) {
            event.preventDefault();
            const page = new URL(pageLink.href, window.location.href).searchParams.get('page') || 1;
            load(root, page);
            root.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });

    // jQuery also hears select2's change (Done by / What can have several picks).
    $(document).on('change', '[data-log-filters] select, [data-log-filters] input[type="date"], [data-log-per-page]', () => {
        const root = card();
        if (root) {
            load(root, 1);
        }
    });

    document.addEventListener('input', (event) => {
        const root = card();
        if (root && event.target.matches('[data-log-filters] [name="search"]')) {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => load(root, 1), SEARCH_DELAY);
        }
    });
})();
