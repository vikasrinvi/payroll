/*
 * Quick Holiday Calendar (resources/views/attendance/partials/quick-holiday-calendar.blade.php):
 * a year of small months; click dates to add them as holidays, name each, save them together.
 * Dates that already are a holiday for these employees (everyone's, or the chosen category's) can't be picked.
 */
(() => {
    const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    const DAYS = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
    const TYPES = { public: 'Public', company: 'Company', restricted: 'Restricted' };

    const state = { year: null, data: null, picked: new Map(), loading: null };

    const escapeHtml = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const pad = (n) => String(n).padStart(2, '0');
    const key = (y, m, d) => `${y}-${pad(m + 1)}-${pad(d)}`;
    const label = (dateKey) => {
        const [y, m, d] = dateKey.split('-').map(Number);
        const date = new Date(y, m - 1, d);
        return `${pad(d)} ${MONTHS[m - 1].slice(0, 3)} ${y}, ${date.toLocaleDateString('en-IN', { weekday: 'short' })}`;
    };

    const form = () => document.querySelector('[data-quick-holiday]');
    // The chosen "Holiday For": category ids ([] = all categories). A category user's select is locked on their category.
    const forValue = (root) => {
        const select = root.querySelector('[data-quick-holiday-for]');
        return select ? Array.from(select.selectedOptions).map((option) => String(option.value)).filter(Boolean) : [];
    };

    const load = async (root, year) => {
        state.year = year;
        root.querySelector('[data-quick-holiday-year-label]').textContent = year;
        root.querySelector('[data-quick-holiday-months]').innerHTML = '<div class="text-muted small p-3">Loading…</div>';
        const url = new URL(root.dataset.calendarUrl, window.location.origin);
        url.searchParams.set('year', year);
        const request = fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then((r) => {
            if (!r.ok) {
                throw new Error('Could not load the holidays.');
            }
            return r.json();
        });
        state.loading = request;
        try {
            const data = await request;
            if (state.loading !== request) {
                return;
            }
            state.data = data;
            renderMonths(root);
        } catch (error) {
            root.querySelector('[data-quick-holiday-months]').innerHTML = `<div class="text-danger small p-3">${escapeHtml(error.message)}</div>`;
        }
    };

    // Holidays on a date: the ones that already cover the chosen employees, and other categories' ones.
    // Two holidays on a date double up when either is for everyone or they share a category.
    const holidaysOn = (dateKey, forIds) => {
        const all = (state.data?.holidays || []).filter((h) => h.date === dateKey);
        const covering = all.filter((h) => {
            const theirs = (h.categories || []).map(String);
            return !theirs.length || !forIds.length || theirs.some((id) => forIds.includes(id));
        });
        return { covering, others: all.filter((h) => !covering.includes(h)) };
    };

    const renderMonths = (root) => {
        const box = root.querySelector('[data-quick-holiday-months]');
        if (!state.data) {
            return;
        }
        const forIds = forValue(root);
        const offs = (state.data.weekly_off || []).map(Number);
        const today = new Date();
        const todayKey = key(today.getFullYear(), today.getMonth(), today.getDate());
        let html = '';
        for (let m = 0; m < 12; m++) {
            const first = new Date(state.year, m, 1);
            const days = new Date(state.year, m + 1, 0).getDate();
            const lead = (first.getDay() + 6) % 7; // Monday first
            html += `<div class="quick-holiday-month"><div class="quick-holiday-month-name">${MONTHS[m]}</div><div class="quick-holiday-grid">`;
            html += DAYS.map((d) => `<span class="quick-holiday-dow">${d}</span>`).join('');
            html += '<span></span>'.repeat(lead);
            for (let d = 1; d <= days; d++) {
                const dateKey = key(state.year, m, d);
                const weekday = new Date(state.year, m, d).getDay();
                const { covering, others } = holidaysOn(dateKey, forIds);
                const classes = ['quick-holiday-day'];
                let title = label(dateKey);
                let disabled = false;
                if (covering.length) {
                    classes.push('is-holiday');
                    title += ' · ' + covering.map((h) => `${h.name} (${h.for})`).join(', ');
                    disabled = true;
                } else if (state.picked.has(dateKey)) {
                    classes.push('is-selected');
                    title += ' · ' + (state.picked.get(dateKey).name || 'New holiday');
                } else if (others.length) {
                    classes.push('is-other');
                    title += ' · ' + others.map((h) => `${h.name} (${h.for})`).join(', ');
                }
                if (offs.includes(weekday)) {
                    classes.push('is-off');
                }
                if (dateKey === todayKey) {
                    classes.push('is-today');
                }
                html += `<button type="button" class="${classes.join(' ')}" data-quick-holiday-date="${dateKey}" title="${escapeHtml(title)}" ${disabled ? 'disabled' : ''}>${d}</button>`;
            }
            html += '</div></div>';
        }
        box.innerHTML = html;
    };

    const renderRows = (root) => {
        const rows = root.querySelector('[data-quick-holiday-rows]');
        const dates = [...state.picked.keys()].sort();
        rows.innerHTML = dates.map((dateKey, index) => {
            const row = state.picked.get(dateKey);
            const options = Object.entries(TYPES).map(([value, text]) => `<option value="${value}" ${row.type === value ? 'selected' : ''}>${text}</option>`).join('');
            return `<div class="quick-holiday-row" data-quick-holiday-row="${dateKey}">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-medium">${escapeHtml(label(dateKey))}</span>
                    <button type="button" class="btn btn-sm btn-icon btn-text-danger" data-quick-holiday-remove="${dateKey}" title="Remove" aria-label="Remove ${escapeHtml(label(dateKey))}"><i class="ti ti-x"></i></button>
                </div>
                <input type="hidden" name="holidays[${index}][date]" value="${dateKey}">
                <div class="d-flex gap-2">
                    <input type="text" name="holidays[${index}][name]" class="form-control form-control-sm" placeholder="Holiday name" maxlength="160" required value="${escapeHtml(row.name)}" data-quick-holiday-name="${dateKey}" aria-label="Holiday name for ${escapeHtml(label(dateKey))}">
                    <select name="holidays[${index}][type]" class="form-select form-select-sm quick-holiday-type" data-quick-holiday-type="${dateKey}" aria-label="Holiday type">${options}</select>
                </div>
            </div>`;
        }).join('');
        root.querySelector('[data-quick-holiday-empty]').classList.toggle('d-none', dates.length > 0);
        root.querySelector('[data-quick-holiday-count]').textContent = dates.length;
        root.querySelector('[data-quick-holiday-save]').disabled = dates.length === 0;
    };

    const toggleDate = (root, dateKey) => {
        if (state.picked.has(dateKey)) {
            state.picked.delete(dateKey);
        } else {
            state.picked.set(dateKey, { name: '', type: 'public' });
        }
        renderMonths(root);
        renderRows(root);
        if (state.picked.has(dateKey)) {
            root.querySelector(`[data-quick-holiday-name="${dateKey}"]`)?.focus();
        }
    };

    // A date picked earlier that is now a holiday of the chosen "For" (For changed) is dropped.
    const dropCovered = (root) => {
        const forIds = forValue(root);
        [...state.picked.keys()].forEach((dateKey) => {
            if (holidaysOn(dateKey, forIds).covering.length) {
                state.picked.delete(dateKey);
            }
        });
    };

    document.addEventListener('show.bs.modal', (event) => {
        const root = event.target.querySelector?.('[data-quick-holiday]');
        if (!root) {
            return;
        }
        state.picked.clear();
        renderRows(root);
        load(root, state.year || Number(root.dataset.year) || new Date().getFullYear());
    });

    document.addEventListener('click', (event) => {
        const root = form();
        if (!root || !root.contains(event.target)) {
            return;
        }
        const day = event.target.closest('[data-quick-holiday-date]');
        if (day && !day.disabled) {
            toggleDate(root, day.dataset.quickHolidayDate);
            return;
        }
        const remove = event.target.closest('[data-quick-holiday-remove]');
        if (remove) {
            toggleDate(root, remove.dataset.quickHolidayRemove);
            return;
        }
        const year = event.target.closest('[data-quick-holiday-year]');
        if (year) {
            load(root, state.year + Number(year.dataset.quickHolidayYear));
            return;
        }
        if (event.target.closest('[data-quick-holiday-clear]')) {
            state.picked.clear();
            renderMonths(root);
            renderRows(root);
        }
    });

    // Names and types typed in the list are kept while the list is drawn again.
    document.addEventListener('input', (event) => {
        const name = event.target.closest?.('[data-quick-holiday-name]');
        if (name && state.picked.has(name.dataset.quickHolidayName)) {
            state.picked.get(name.dataset.quickHolidayName).name = name.value;
        }
    });
    document.addEventListener('change', (event) => {
        const type = event.target.closest?.('[data-quick-holiday-type]');
        if (type && state.picked.has(type.dataset.quickHolidayType)) {
            state.picked.get(type.dataset.quickHolidayType).type = type.value;
        }
    });

    // "Holiday For" changed (Select2 sends jQuery change events only).
    const forChanged = () => {
        const root = form();
        if (root && state.data) {
            dropCovered(root);
            renderMonths(root);
            renderRows(root);
        }
    };
    if (window.jQuery) {
        window.jQuery(document).on('change change.select2', '[data-quick-holiday-for]', forChanged);
    } else {
        document.addEventListener('change', (event) => {
            if (event.target.matches?.('[data-quick-holiday-for]')) {
                forChanged();
            }
        });
    }
})();
