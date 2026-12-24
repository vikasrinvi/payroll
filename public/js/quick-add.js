/*
 * "+" next to a list (e.g. Department in the employee form) opens a small form on top.
 * Saving adds the new entry to that list and selects it; the form behind stays open
 * with everything already typed in it.
 */
(() => {
    'use strict';

    let target = null; // { select: <select>, modal: <div.modal> } waiting for the new entry

    const errorsBox = (form) => form.querySelector('[data-quick-errors]');

    const clearErrors = (form) => {
        form.querySelectorAll('.is-invalid').forEach((input) => input.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error-for]').forEach((box) => {
            box.textContent = '';
        });
        errorsBox(form).classList.add('d-none');
        errorsBox(form).textContent = '';
    };

    const showErrors = (form, errors, fallback) => {
        let first = fallback;
        const fields = Object.keys(errors || {});
        for (const field of fields) {
            const message = errors[field][0];
            first = first || message;
            form.querySelector(`[name="${field}"]`)?.classList.add('is-invalid');
            const box = form.querySelector(`[data-error-for="${field}"]`);
            if (box) {
                box.textContent = message;
            }
        }
        if (!fields.length && first) {
            errorsBox(form).textContent = first;
            errorsBox(form).classList.remove('d-none');
        }
    };

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-quick-add]');
        if (!button) {
            return;
        }
        const modal = document.querySelector(`[data-quick-add-modal="${button.getAttribute('data-quick-add')}"]`);
        if (!modal) {
            return;
        }
        const scope = button.closest('form') || document;
        target = {
            select: scope.querySelector(`[name="${button.getAttribute('data-quick-target')}"]`),
            modal: button.closest('.modal'),
        };

        const form = modal.querySelector('[data-quick-add-form]');
        form.reset();
        clearErrors(form);
        bootstrap.Modal.getOrCreateInstance(modal, { backdrop: 'static', keyboard: false }).show();
    });

    // Stack the small form (and its dark backdrop) above the form behind it.
    document.addEventListener('shown.bs.modal', (event) => {
        if (!event.target.matches('[data-quick-add-modal]')) {
            return;
        }
        const backdrops = document.querySelectorAll('.modal-backdrop');
        if (backdrops.length > 1) {
            backdrops[backdrops.length - 1].classList.add('quick-add-backdrop');
        }
        event.target.querySelector('input:not([type="hidden"])')?.focus();
    });

    // Closing the small form must not unlock the page while the form behind is still open.
    document.addEventListener('hidden.bs.modal', (event) => {
        if (!event.target.matches('[data-quick-add-modal]')) {
            return;
        }
        if (document.querySelector('.modal.show')) {
            document.body.classList.add('modal-open');
            document.body.style.overflow = 'hidden';
        }
        target?.select?.closest('.modal')?.focus();
    });

    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-quick-add-form]');
        if (!form) {
            return;
        }
        event.preventDefault();
        clearErrors(form);

        const modal = form.closest('.modal');
        const save = form.querySelector('[data-quick-save]');
        const body = new FormData(form);
        body.append('quick', '1');
        save.disabled = true;

        fetch(form.action, {
            method: 'POST',
            body,
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        })
            .then((response) => response.json()
                .catch(() => ({}))
                .then((json) => ({ ok: response.ok, status: response.status, json })))
            .then((result) => {
                if (result.status === 422) {
                    showErrors(form, result.json.errors, result.json.message);
                    return;
                }
                if (!result.ok || !result.json.option) {
                    showErrors(form, null, window.payrollText(result.status === 403 ? 'no_permission' : 'something_wrong'));
                    return;
                }

                const { option } = result.json;
                if (target?.select) {
                    const $select = $(target.select);
                    const exists = Array.from(target.select.options).some((item) => item.value === String(option.value));
                    if (!exists) {
                        $select.append(new Option(option.text, option.value, false, false));
                    }
                    $select.val(String(option.value)).trigger('change');
                }
                bootstrap.Modal.getOrCreateInstance(modal).hide();
                window.showPayrollToast?.(result.json.message, 'success');
            })
            .catch(() => showErrors(form, null, window.payrollText('something_wrong')))
            .finally(() => {
                save.disabled = false;
            });
    });
})();
