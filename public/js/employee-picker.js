/*
 * Employee drop-downs (select[data-employee-select], App\Support\EmployeePicker): an Employee Category
 * drop-down comes before the list. It opens on the default category (Office Staff) and the list shows only
 * that category's employees; "All categories" shows everybody.
 * The other employees stay in the <select> (an edit form can still put any employee in it, and then the
 * category follows that employee); select2 only leaves them out of the list it opens.
 * Reports pass data-category-source: the list follows the page's own Employee Category filter; so does
 * Reports To in the employee form (it follows the employee's own Category).
 */
(function () {
    const categoryMap = (select) => {
        if (!select._epMap) {
            try {
                select._epMap = JSON.parse(select.getAttribute('data-employee-categories') || '{}');
            } catch (error) {
                select._epMap = {};
            }
        }

        return select._epMap;
    };

    const categoryOf = (select, employeeId) => categoryMap(select)[employeeId] ?? 'none';

    // Categories the list is narrowed to; empty = everybody.
    const pickedCategories = (select) => {
        const source = select.getAttribute('data-category-source');
        if (source) {
            const control = document.querySelector(source);

            return control ? [].concat(window.jQuery ? $(control).val() || [] : control.value).map(String).filter((value) => value !== '') : [];
        }
        const own = select._epCategory;

        return own && own.value !== '' ? [own.value] : [];
    };

    const allowed = (select, employeeId) => {
        if (employeeId === '' || employeeId === undefined || employeeId === null) {
            return true;
        }
        const picked = pickedCategories(select);

        return !picked.length || picked.includes(categoryOf(select, String(employeeId)));
    };

    // Plain (non-select2) lists hide the other employees themselves.
    const refresh = (select) => {
        Array.from(select.options).forEach((option) => {
            option.hidden = option.value !== '' && !option.selected && !allowed(select, option.value);
        });
    };

    // select2 asks this for every option it would show: other categories are left out.
    const installMatcher = () => {
        if (!window.jQuery?.fn.select2 || window.__employeePickerMatcher) {
            return;
        }
        const base = $.fn.select2.defaults.defaults.matcher;
        $.fn.select2.defaults.set('matcher', (params, data) => {
            const option = data.element;
            const select = option && option.closest ? option.closest('select') : null;
            if (select && select.hasAttribute('data-employee-select') && option.value !== '' && !option.selected && !allowed(select, option.value)) {
                return null;
            }

            return base(params, data);
        });
        window.__employeePickerMatcher = true;
    };
    installMatcher();

    // An employee put in the list (edit form, page opened on one): the category shows theirs.
    const followValue = (select) => {
        const category = select._epCategory;
        if (!category) {
            return;
        }
        const values = [].concat(window.jQuery ? $(select).val() || [] : select.value).map(String).filter((value) => value !== '');
        if (values.length && values.some((value) => !allowed(select, value))) {
            const own = [...new Set(values.map((value) => categoryOf(select, value)))];
            category.value = own.length === 1 ? own[0] : '';
        }
        refresh(select);
    };

    const build = (select) => {
        if (select._epReady) {
            return;
        }
        select._epReady = true;

        const source = select.getAttribute('data-category-source');
        if (source) {
            // The source is looked up each time: a form's category field can be swapped (category lock).
            // Only the list narrows: someone already picked stays (an edit form keeps the saved Reports To).
            const changed = () => refresh(select);
            if (window.jQuery) {
                $(document).on('change', source, changed);
            } else {
                document.addEventListener('change', (event) => event.target.matches(source) && changed());
            }
            refresh(select);

            return;
        }

        let options = [];
        try {
            options = JSON.parse(select.getAttribute('data-category-options') || '[]');
        } catch (error) {
            options = [];
        }
        const preset = select.getAttribute('data-category-default') || '';
        const inline = select.classList.contains('leave-inline-control');

        const category = document.createElement('select');
        category.className = 'form-select employee-picker-category'
            + (select.classList.contains('form-select-sm') ? ' form-select-sm' : '')
            + (inline ? ' leave-inline-control' : ' mb-2');
        category.setAttribute('data-employee-category', '');
        category.setAttribute('aria-label', 'Employee Category');
        category.title = 'Employee Category: the list shows only these employees';
        // No name: it only narrows the list, it is never sent.
        [{ id: '', name: 'All categories' }].concat(options).forEach((item) => {
            const option = new Option(item.name, item.id, item.id === preset, item.id === preset);
            category.add(option);
        });
        select.before(category);
        select._epCategory = category;

        const changed = () => {
            // The picked employee is not in the chosen category: the list starts empty again.
            if (!select.multiple && select.value !== '' && !allowed(select, select.value)) {
                $(select).val('').trigger('change');
            }
            refresh(select);
        };
        if (window.jQuery) {
            $(category).on('change', changed);
            $(select).on('change', () => followValue(select));
        } else {
            category.addEventListener('change', changed);
            select.addEventListener('change', () => followValue(select));
        }
        // A form reset puts the category back to the default as well.
        select.form?.addEventListener('reset', () => setTimeout(() => refresh(select)));
        followValue(select);
    };

    // A category role's user (<body data-category-lock="id">): every Employee Category control shows their
    // category and cannot be changed. A named control still sends it (a hidden input takes its name).
    const CATEGORY_CONTROLS = 'select[name="cat[]"], select[name="categories[]"], select[name="category"], select[name="category[]"],'
        + ' select[name="f_category[]"], select[name="employee_category_id"], select[data-employee-category]';
    window.initCategoryLock = (scope = document) => {
        const lock = document.body.getAttribute('data-category-lock');
        if (!lock) {
            return;
        }
        scope.querySelectorAll(CATEGORY_CONTROLS).forEach((select) => {
            if (select.hasAttribute('data-category-locked') || !Array.from(select.options).some((option) => option.value === lock)) {
                return;
            }
            select.setAttribute('data-category-locked', '');
            Array.from(select.options).forEach((option) => {
                option.selected = option.value === lock;
                option.defaultSelected = option.value === lock; // a form reset keeps it
            });
            const name = select.getAttribute('name');
            if (name) {
                const keep = document.createElement('input');
                keep.type = 'hidden';
                keep.name = name;
                keep.value = lock;
                select.after(keep);
                select.removeAttribute('name');
            }
            select.disabled = true;
            select.title = 'Your role covers only this Employee Category';
            // Only the shown value is refreshed: the list already opened on this category (server side).
            if (window.jQuery) {
                $(select).trigger('change.select2');
            }
        });
    };

    window.initEmployeePickers = (scope = document) => {
        installMatcher();
        scope.querySelectorAll('select[data-employee-select]').forEach(build);
        // The whole page: popups (forms) can sit outside the region just loaded.
        window.initCategoryLock(document);
    };
    document.addEventListener('show.bs.modal', (event) => window.initCategoryLock(event.target));

    document.addEventListener('DOMContentLoaded', () => window.initEmployeePickers());
})();
