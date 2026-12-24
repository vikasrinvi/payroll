/*
 * Reports → SQL Query: runs the typed read-only query on the server and shows its rows, 1,000 at a time
 * (Load next adds the next 1,000 until all are shown). Download all streams every row as CSV.
 * Ctrl + Enter runs it; examples and table / column names are put in the box with a click.
 */
(() => {
    'use strict';

    const token = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
    // The query shown and how many of its rows are on screen.
    let current = { sql: '', shown: 0, ms: 0 };

    const rowsHtml = (result) => result.rows.map((row, index) => `<tr><td class="text-muted">${result.from + index}</td>${row.map((value) => (value === null
        ? '<td class="text-muted fst-italic">NULL</td>'
        : `<td>${escapeHtml(value)}</td>`)).join('')}</tr>`).join('');

    const show = (root, result, append) => {
        const body = root.querySelector('[data-sql-body]');
        if (!append) {
            root.querySelector('[data-sql-head]').innerHTML = `<tr><th class="text-muted">#</th>${result.columns.map((name) => `<th>${escapeHtml(name)}</th>`).join('')}</tr>`;
            body.innerHTML = result.rows.length ? '' : `<tr><td colspan="${result.columns.length + 1}" class="text-center text-muted py-4">No rows.</td></tr>`;
            current.ms = 0;
        }
        body.insertAdjacentHTML('beforeend', rowsHtml(result));
        current.shown += result.count;
        current.ms += result.ms;
        root.querySelector('[data-sql-result]').classList.remove('d-none');
        root.querySelector('[data-sql-more]').classList.toggle('d-none', !result.more);
        root.querySelector('[data-sql-info]').textContent = `${current.shown.toLocaleString()} row(s) shown${result.more ? ', more to load' : ' (all)'} · ${current.ms} ms`;
        root.querySelector('[data-sql-csv]').classList.toggle('d-none', !result.columns.length);
    };

    const request = (root, sql, skip) => fetch(root.getAttribute('data-run-url'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token() },
        body: JSON.stringify({ sql, skip }),
    }).then((response) => response.json().catch(() => ({})).then((body) => ({ ok: response.ok, status: response.status, body })));

    const run = (root, next) => {
        const text = root.querySelector('[data-sql-text]');
        const error = root.querySelector('[data-sql-error]');
        const buttons = root.querySelectorAll('[data-sql-run], [data-sql-next]');
        const sql = next ? current.sql : text.value;
        if (!next) {
            current = { sql, shown: 0, ms: 0 };
        }
        error.textContent = '';
        text.classList.remove('is-invalid');
        buttons.forEach((button) => { button.disabled = true; });
        request(root, sql, next ? current.shown : 0)
            .then(({ ok, status, body }) => {
                if (ok) {
                    show(root, body, next);
                    return;
                }
                text.classList.add('is-invalid');
                error.textContent = body.errors?.sql?.[0] || body.message || (status === 429 ? 'Too many queries; wait a minute.' : 'The query did not run.');
            })
            .catch(() => {
                error.textContent = 'The query did not run.';
            })
            .finally(() => {
                buttons.forEach((button) => { button.disabled = false; });
            });
    };

    // Every row, streamed by the server straight into the downloaded file (not built in the browser).
    const downloadCsv = (root) => {
        const form = root.parentElement.querySelector('[data-sql-csv-form]') || document.querySelector('[data-sql-csv-form]');
        if (!form || !current.sql) {
            return;
        }
        form.elements.sql.value = current.sql;
        form.submit();
    };

    const insert = (root, value) => {
        const text = root.querySelector('[data-sql-text]');
        const start = text.selectionStart ?? text.value.length;
        const end = text.selectionEnd ?? text.value.length;
        text.value = text.value.slice(0, start) + value + text.value.slice(end);
        text.focus();
        text.selectionStart = text.selectionEnd = start + value.length;
    };

    document.addEventListener('click', (event) => {
        const root = event.target.closest('[data-sql-query]');
        if (!root) {
            return;
        }
        if (event.target.closest('[data-sql-run]')) {
            run(root, false);
        } else if (event.target.closest('[data-sql-next]')) {
            run(root, true);
        } else if (event.target.closest('[data-sql-csv]')) {
            downloadCsv(root);
        } else if (event.target.closest('[data-sql-example]')) {
            root.querySelector('[data-sql-text]').value = event.target.closest('[data-sql-example]').getAttribute('data-sql-example');
        } else if (event.target.closest('[data-sql-insert]')) {
            event.preventDefault();
            insert(root, event.target.closest('[data-sql-insert]').getAttribute('data-sql-insert'));
        }
    });

    document.addEventListener('keydown', (event) => {
        const root = event.target.closest?.('[data-sql-query]');
        if (root && event.target.matches('[data-sql-text]') && event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            run(root, false);
        }
    });

    document.addEventListener('input', (event) => {
        if (!event.target.matches('[data-sql-schema-search]')) {
            return;
        }
        const term = event.target.value.trim().toLowerCase();
        event.target.closest('.card').querySelectorAll('[data-sql-table]').forEach((table) => {
            const match = !term || table.dataset.sqlTable.includes(term) || table.dataset.sqlColumns.toLowerCase().includes(term);
            table.classList.toggle('d-none', !match);
        });
    });
})();
