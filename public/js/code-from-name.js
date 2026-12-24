/*
 * Master forms (Department, Designation, Leave type, Formula rule, Salary treatment, Wage basis):
 * the Code is filled from the Name while typing a NEW record, in the style its rule asks for
 * ("Advance Recovery" -> advance_recovery / ADVANCE_RECOVERY / AR). Typing in Code yourself keeps
 * your code. A code already used shows an error at once. Editing a saved record never changes its code.
 */
(() => {
    'use strict';

    const NAME = 'input[name="name"], input[name="title"]';
    const CODE = 'input[name="code"][data-unique-table]';
    const CHECK_URL = document.querySelector('meta[name="code-check-url"]')?.content;

    const words = (text) => text.normalize('NFKD').replace(/[^A-Za-z0-9]+/g, ' ').trim().split(' ').filter(Boolean);

    /** Code in the style of the field's rule. */
    const makeCode = (name, rule) => {
        const parts = words(name);
        if (!parts.length) {
            return '';
        }
        if (rule === 'leave_code') {
            // Letters only, at most 10: initials ("Earned Leave" -> EL), or the start of one word.
            const letters = parts.map((part) => part.replace(/[^A-Za-z]/g, '')).filter(Boolean);
            const code = letters.length > 1 ? letters.map((part) => part[0]).join('') : (letters[0] || '').slice(0, 4);
            return code.toUpperCase().slice(0, 10);
        }
        if (rule === 'slug_code') {
            // lower_case, starting with a letter.
            return parts.join('_').toLowerCase().replace(/^[^a-z]+/, '').slice(0, 40);
        }
        return parts.join('_').toUpperCase().slice(0, 40);
    };

    const isEdit = (form) => form.querySelector('[data-method-field], [name="_method"]')?.value === 'PUT';

    let timer = null;
    const checkTaken = (input) => {
        clearTimeout(timer);
        const code = input.value.trim();
        // Editing: the record's own code is not a clash.
        if (!CHECK_URL || code === '' || (isEdit(input.form) && code === input.dataset.originalCode)) {
            return;
        }
        timer = setTimeout(async () => {
            try {
                const query = new URLSearchParams({ table: input.dataset.uniqueTable, code });
                const response = await fetch(`${CHECK_URL}?${query}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const json = await response.json();
                if (input.value.trim() === code && json.taken) {
                    window.payrollFieldErrors?.(input.form, { code: [json.message] });
                }
            } catch (error) {
                // The save itself still checks for duplicates.
            }
        }, 300);
    };

    document.addEventListener('input', (event) => {
        const input = event.target;
        const form = input.form;
        if (!form) {
            return;
        }

        if (input.matches(NAME)) {
            const code = form.querySelector(CODE);
            if (!code || isEdit(form) || code.dataset.codeManual === '1') {
                return;
            }
            code.value = makeCode(input.value, code.dataset.rule);
            code.dispatchEvent(new Event('input', { bubbles: true })); // live rules + duplicate check
            return;
        }

        if (input.matches(CODE)) {
            // Typed by hand: from now on the name no longer changes it (cleared code = automatic again).
            if (event.isTrusted) {
                input.dataset.codeManual = input.value.trim() ? '1' : '';
            }
            checkTaken(input);
        }
    });

    // Each time a form opens: automatic again, and remember the saved code when editing.
    document.addEventListener('shown.bs.modal', (event) => {
        event.target.querySelectorAll(CODE).forEach((code) => {
            code.dataset.codeManual = '';
            code.dataset.originalCode = code.value.trim();
        });
    });
})();
