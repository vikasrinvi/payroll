/*
 * Live form checks for every form in the app, from one place.
 *
 * - required, email, number (min / max), length (minlength / maxlength) and dates come
 *   from the field's normal HTML attributes;
 * - data-rule="person_name|title|code|pan|ifsc|…" uses the same rule as the server
 *   (config/field_rules.php, sent to the page as window.PayrollFieldRules);
 * - "to" dates must not be before "from" dates, and confirmations must match.
 *
 * A wrong value shows its message under the field while typing; saving a form with
 * mistakes is stopped and the first wrong field is focused. Errors sent back by the
 * server are shown under their fields too (window.payrollFieldErrors).
 * A form can opt out with data-no-validate.
 */
(() => {
    'use strict';

    const RULES = window.PayrollFieldRules || {};
    // "to" field => "from" field it must not be before; confirmation => field it must equal.
    const AFTER = { end_date: 'start_date', effective_to: 'effective_from' };
    const SAME = { password_confirmation: 'password' };
    const NOT_FIELDS = ['hidden', 'submit', 'button', 'reset', 'file', 'image'];
    const REQUIRED = 'input[required], select[required], textarea[required]';
    const compiled = {};

    const t = (key, replace) => (window.payrollText ? window.payrollText(key, replace) : key);

    const regexFor = (name) => {
        if (!compiled[name] && RULES[name]) {
            compiled[name] = {
                pattern: new RegExp(RULES[name].pattern),
                strip: RULES[name].strip ? new RegExp(RULES[name].strip, 'g') : null,
            };
        }
        return compiled[name];
    };

    const isField = (el) => !!el?.matches?.('input, select, textarea') && !NOT_FIELDS.includes(el.type);
    const isSelect2 = (input) => input.tagName === 'SELECT' && input.classList.contains('select2-hidden-accessible');
    const select2Of = (input) => (input.nextElementSibling?.classList.contains('select2') ? input.nextElementSibling : null);
    const validating = (form) => !!form && !form.hasAttribute('data-no-validate');

    const labelOf = (input) => {
        let text = '';
        if (input.id) {
            text = document.querySelector(`label[for="${input.id}"]`)?.textContent || '';
        }
        if (!text) {
            const wrap = input.closest('.col-12, [class*="col-"], .mb-3, .form-group');
            text = wrap?.querySelector('label.form-label, label')?.textContent || '';
        }
        if (!text) {
            text = (input.getAttribute('aria-label') || input.name || '').replace(/[_[\]]+/g, ' ');
        }
        text = text.replace(/\*/g, '').replace(/\((optional|leave blank)\)/ig, '').replace(/\s+/g, ' ').trim();
        return text || 'This field';
    };

    const fieldValue = (form, name) => form?.querySelector(`[name="${name}"]`)?.value || '';

    const shouldSkip = (input) => {
        if (input.disabled || input.readOnly || input.closest('[data-no-validate]')) {
            return true;
        }
        // Hidden on screen (collapsed section, d-none) — except selects turned into select2.
        return !isSelect2(input) && input.offsetParent === null && input.type !== 'radio';
    };

    /** The message for this field, or '' when it is fine. */
    const check = (input) => {
        if (!isField(input) || shouldSkip(input)) {
            return '';
        }
        const field = labelOf(input);
        const { form, validity } = input;

        if (input.type === 'checkbox' || input.type === 'radio') {
            if (!input.required) {
                return '';
            }
            const group = form ? Array.from(form.querySelectorAll(`[name="${input.name}"]`)) : [input];
            return group.some((item) => item.checked) ? '' : t('v_required', { field });
        }

        const value = (input.value || '').trim();
        if (!value) {
            if (validity?.badInput) {
                return t(input.type === 'number' ? 'v_number' : 'v_date', { field });
            }
            return input.required ? t('v_required', { field }) : '';
        }

        if (input.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value)) {
            return t('v_email');
        }

        if (input.type === 'number') {
            const number = Number(value);
            if (Number.isNaN(number)) {
                return t('v_number', { field });
            }
            if (input.min !== '' && number < Number(input.min)) {
                return t('v_min', { field, min: input.min });
            }
            if (input.max !== '' && number > Number(input.max)) {
                // A page can say why the limit is what it is (data-max-message, ":max" is the limit).
                return input.dataset.maxMessage ? input.dataset.maxMessage.split(':max').join(input.max) : t('v_max', { field, max: input.max });
            }
        }

        if (['date', 'month'].includes(input.type) && validity && !validity.valid) {
            if (validity.rangeUnderflow) {
                return t('v_min', { field, min: input.min });
            }
            if (validity.rangeOverflow) {
                return t('v_max', { field, max: input.max });
            }
            if (validity.badInput) {
                return t('v_date', { field });
            }
        }

        const maxLength = Number(input.getAttribute('maxlength') || 0);
        if (maxLength && value.length > maxLength) {
            return t('v_maxlength', { field, max: maxLength });
        }
        const minLength = Number(input.getAttribute('minlength') || 0);
        if (minLength && value.length < minLength) {
            return t('v_minlength', { field, min: minLength });
        }

        const ruleName = input.getAttribute('data-rule');
        const rule = ruleName && regexFor(ruleName);
        if (rule) {
            const cleaned = rule.strip ? value.replace(rule.strip, '') : value;
            if (!rule.pattern.test(cleaned)) {
                return (RULES[ruleName].message || '').split(':attribute').join(field);
            }
        }

        const after = AFTER[input.name];
        if (after) {
            const from = fieldValue(form, after);
            if (from && value < from) {
                return t('v_after', { field, other: labelOf(form.querySelector(`[name="${after}"]`)) });
            }
        }
        const same = SAME[input.name];
        if (same && value !== fieldValue(form, same)) {
            return t('v_same', { field, other: labelOf(form.querySelector(`[name="${same}"]`)) });
        }

        return '';
    };

    /** Where the message goes: after select2, after an input group or a button group, or after the field. */
    const feedbackFor = (input) => {
        const wrap = input.closest('[class*="col-"], .mb-3, .form-group') || input.parentNode;
        const named = wrap?.querySelector(`[data-error-for="${input.name}"]`);
        if (named) {
            return named;
        }
        let anchor = input;
        if (isSelect2(input) && select2Of(input)) {
            anchor = select2Of(input);
        } else if (input.parentNode?.classList.contains('input-group')) {
            anchor = input.parentNode;
        } else if (input.classList.contains('btn-check') && input.closest('.btn-group')) {
            // Button-style radios / checkboxes: after the whole group. A box between the input and its
            // button would break "input:checked + button", and the chosen button would lose its colour.
            anchor = input.closest('.btn-group');
        }
        const next = anchor.nextElementSibling;
        if (next?.hasAttribute('data-live-error')) {
            return next;
        }
        const box = document.createElement('div');
        box.className = 'invalid-feedback';
        box.setAttribute('data-live-error', '');
        anchor.after(box);
        return box;
    };

    const show = (input, message) => {
        const box = feedbackFor(input);
        input.classList.toggle('is-invalid', !!message);
        select2Of(input)?.classList.toggle('is-invalid', !!message);
        box.textContent = message || '';
        box.style.display = message ? 'block' : '';
        input.setAttribute('aria-invalid', message ? 'true' : 'false');
    };

    const validate = (input) => {
        const message = check(input);
        show(input, message);
        return !message;
    };

    const clear = (scope = document) => {
        scope.querySelectorAll('.is-invalid').forEach((el) => {
            el.classList.remove('is-invalid');
            el.removeAttribute('aria-invalid');
        });
        scope.querySelectorAll('[data-live-error], [data-error-for]').forEach((box) => {
            box.textContent = '';
            box.style.display = '';
        });
        scope.querySelectorAll('[data-touched]').forEach((el) => el.removeAttribute('data-touched'));
    };

    const validateForm = (form) => {
        let first = null;
        let count = 0;
        for (const input of form.elements) {
            if (!isField(input)) {
                continue;
            }
            input.setAttribute('data-touched', '1');
            if (!validate(input)) {
                count += 1;
                first = first || input;
            }
        }
        return { ok: count === 0, count, first };
    };

    // Our checks replace the browser's own bubbles, so the form's submit event always runs.
    const takeOver = (event) => {
        const form = event.target?.form || event.target?.closest?.('form');
        if (validating(form)) {
            form.noValidate = true;
        }
    };
    ['focusin', 'mousedown', 'touchstart'].forEach((type) => document.addEventListener(type, takeOver, true));

    // While typing: rule / number / length mistakes show at once; "required" waits until the field was left.
    document.addEventListener('input', (event) => {
        const input = event.target;
        if (!isField(input) || !validating(input.form)) {
            return;
        }
        const message = check(input);
        const isEmpty = !(input.value || '').trim();
        show(input, message && isEmpty && !input.hasAttribute('data-touched') ? '' : message);
    });

    document.addEventListener('focusout', (event) => {
        const input = event.target;
        if (isField(input) && validating(input.form) && input.type !== 'radio') {
            input.setAttribute('data-touched', '1');
            validate(input);
        }
    });

    // select2 and date pickers fire jQuery "change" events.
    window.jQuery?.(document).on('change', 'select, input[type="date"], input[type="month"], input[type="radio"], input[type="checkbox"]', (event) => {
        const input = event.currentTarget;
        const worthChecking = input.hasAttribute('data-touched') || input.classList.contains('is-invalid') || (input.value || '') !== '';
        if (!validating(input.form) || !worthChecking) {
            return;
        }
        validate(input);
        // A "from" date change can fix or break its "to" date.
        Object.entries(AFTER)
            .filter(([, from]) => from === input.name)
            .map(([to]) => input.form.querySelector(`[name="${to}"]`))
            .filter((other) => other?.value)
            .forEach(validate);
    });

    // Saving: stop a form with mistakes before anything else (confirm popups, AJAX) runs.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!validating(form)) {
            return;
        }
        const { ok, count, first } = validateForm(form);
        if (ok) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        if (first && isSelect2(first) && window.jQuery) {
            window.jQuery(first).select2('open');
        } else {
            first?.focus();
        }
        window.showPayrollToast?.(t('v_fix_fields', { count }), 'danger');
    }, true);

    // A form opened again starts clean.
    document.addEventListener('reset', (event) => clear(event.target), true);
    document.addEventListener('show.bs.modal', (event) => clear(event.target));

    /** Errors from the server (422) shown under their fields; returns how many were placed. */
    window.payrollFieldErrors = (form, errors = {}) => {
        if (!form) {
            return 0;
        }
        let placed = 0;
        Object.entries(errors).forEach(([key, messages]) => {
            // "heads.5" -> "heads[5]", "rows.3.days" -> "rows[3][days]"
            const [head, ...rest] = key.split('.');
            const name = rest.length ? head + rest.map((part) => `[${part}]`).join('') : key;
            const input = form.querySelector(`[name="${name}"]`) || form.querySelector(`[name="${key}"]`);
            if (isField(input)) {
                input.setAttribute('data-touched', '1');
                show(input, messages[0]);
                placed += 1;
            }
        });
        return placed;
    };

    window.payrollValidateForm = validateForm;

    /*
     * Every required field gets a red * on its label, in every form (also forms that
     * arrive later by AJAX). Labels that already show one are left alone.
     */
    const labelElementOf = (input) => {
        if (input.id) {
            const forLabel = document.querySelector(`label[for="${input.id}"]`);
            if (forLabel && !forLabel.classList.contains('btn')) {
                return forLabel;
            }
        }
        const before = input.previousElementSibling;
        if (before?.tagName === 'LABEL' && !before.classList.contains('btn')) {
            return before;
        }
        const wrap = input.closest('[class*="col-"], [class*="mb-"], .form-group');
        if (!wrap || wrap.matches('form') || wrap.querySelectorAll(REQUIRED).length > 1) {
            return null;
        }
        // The first label of the field's box (radio/check labels are the options, not the title).
        return Array.from(wrap.querySelectorAll('label')).find((label) => !label.classList.contains('btn')
            && !label.classList.contains('form-check-label')
            && !label.closest('.form-check')) || null;
    };

    const markRequired = (scope = document) => {
        scope.querySelectorAll(REQUIRED).forEach((input) => {
            if (input.type === 'hidden' || input.closest('[data-no-validate]')) {
                return;
            }
            const star = document.createElement('span');
            star.className = 'text-danger required-star';
            star.setAttribute('aria-hidden', 'true');
            star.textContent = ' *';

            const label = labelElementOf(input);
            if (label) {
                if (!label.querySelector('.required-star') && !/\*\s*$/.test(label.textContent.trim())) {
                    label.appendChild(star);
                }
                return;
            }
            // No label (e.g. the "I want to apply leave for …" sentence): the star follows the field,
            // once (an error message may sit between them). Tables that show their own star opt out.
            if (input.closest('[data-no-required-star]')) {
                return;
            }
            const anchor = select2Of(input) || input;
            if (!anchor.parentElement?.querySelector(':scope > .required-star-inline')) {
                star.classList.add('required-star-inline');
                anchor.after(star);
            }
        });
    };

    window.payrollMarkRequired = markRequired;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => markRequired());
    } else {
        markRequired();
    }
    // Pages and tables loaded by AJAX.
    if (window.MutationObserver) {
        let pending = null;
        new MutationObserver(() => {
            clearTimeout(pending);
            pending = setTimeout(() => markRequired(), 50);
        }).observe(document.body, { childList: true, subtree: true });
    }
})();
