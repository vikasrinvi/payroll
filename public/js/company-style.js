/*
 * Settings → company name: a style for each word (bold / italic / underline and its case), with a live
 * preview. Saved as JSON in the hidden field (App\Support\CompanyName); empty = the usual look.
 */
(() => {
    'use strict';

    // The usual look of the name on payslips: capitals, bold.
    const DEFAULT_STYLE = { bold: true, italic: false, underline: false, case: 'upper' };

    const words = (name) => (name || '').trim().split(/\s+/).filter(Boolean);
    const cased = (text, mode) => {
        if (mode === 'upper') {
            return text.toUpperCase();
        }
        if (mode === 'lower') {
            return text.toLowerCase();
        }
        if (mode === 'title') {
            return text.toLowerCase().replace(/(^|[\s\-(./])(\S)/g, (match, before, letter) => before + letter.toUpperCase());
        }
        return text;
    };
    const escape = (text) => text.replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
    const styleCss = (style) => `font-weight:${style.bold ? 800 : 400};font-style:${style.italic ? 'italic' : 'normal'};`
        + `text-decoration:${style.underline ? 'underline' : 'none'}`;

    const parts = (box) => ({
        name: box.closest('form').querySelector('[data-company-name]'),
        value: box.querySelector('[data-company-style-value]'),
        list: box.querySelector('[data-company-style-words]'),
        preview: box.querySelector('[data-company-style-preview]'),
    });

    const saved = (box) => {
        try {
            const styles = JSON.parse(parts(box).value.value || '[]');
            return Array.isArray(styles) ? styles : [];
        } catch (error) {
            return [];
        }
    };

    // The styles shown: saved ones, the usual look for words without one.
    const current = (box) => {
        const styles = saved(box);
        return words(parts(box).name?.value).map((word, index) => ({ ...DEFAULT_STYLE, ...(styles[index] || {}) }));
    };

    const preview = (box, styles) => {
        const list = words(parts(box).name?.value);
        parts(box).preview.innerHTML = list.length
            ? list.map((word, index) => `<span style="${styleCss(styles[index])}">${escape(cased(word, styles[index].case))}</span>`).join(' ')
            : '<span class="text-muted">Type the company name above.</span>';
    };

    const render = (box) => {
        const { name, list } = parts(box);
        const options = JSON.parse(box.dataset.caseOptions || '{}');
        const styles = current(box);
        list.innerHTML = words(name?.value).map((word, index) => {
            const style = styles[index];
            const toggle = (key, label, title) => `<button type="button" class="btn btn-xs btn-sm ${style[key] ? 'btn-primary' : 'btn-label-secondary'} company-style-toggle"
                data-word="${index}" data-style-toggle="${key}" aria-pressed="${style[key]}" title="${title}">${label}</button>`;
            const select = Object.entries(options).map(([value, label]) => `<option value="${value}" ${style.case === value ? 'selected' : ''}>${escape(label)}</option>`).join('');
            return `<div class="company-style-word">
                <div class="company-style-word-text" style="${styleCss(style)}">${escape(cased(word, style.case))}</div>
                <div class="d-flex gap-1 align-items-center">
                    ${toggle('bold', '<b>B</b>', 'Bold')}${toggle('italic', '<i>I</i>', 'Italic')}${toggle('underline', '<u>U</u>', 'Underline')}
                    <select class="form-select form-select-sm" data-word="${index}" data-style-case aria-label="Case of ${escape(word)}">${select}</select>
                </div>
            </div>`;
        }).join('');
        preview(box, styles);
    };

    const store = (box, styles) => {
        parts(box).value.value = JSON.stringify(styles);
        render(box);
    };

    document.addEventListener('click', (event) => {
        const box = event.target.closest('[data-company-style]');
        if (!box) {
            return;
        }
        const toggle = event.target.closest('[data-style-toggle]');
        if (toggle) {
            const styles = current(box);
            const style = styles[Number(toggle.dataset.word)];
            style[toggle.dataset.styleToggle] = !style[toggle.dataset.styleToggle];
            store(box, styles);
            return;
        }
        if (event.target.closest('[data-company-style-clear]')) {
            parts(box).value.value = '';
            render(box);
        }
    });

    document.addEventListener('change', (event) => {
        const select = event.target.closest('[data-company-style] [data-style-case]');
        if (select) {
            const box = select.closest('[data-company-style]');
            const styles = current(box);
            styles[Number(select.dataset.word)].case = select.value;
            store(box, styles);
        }
    });

    // The words follow the name as it is typed; styles stay with the word in the same place.
    document.addEventListener('input', (event) => {
        if (!event.target.matches('[data-company-name]')) {
            return;
        }
        const box = event.target.closest('form').querySelector('[data-company-style]');
        if (box) {
            render(box);
        }
    });

    window.initCompanyStyle = () => document.querySelectorAll('[data-company-style]').forEach(render);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.initCompanyStyle);
    } else {
        window.initCompanyStyle();
    }
})();
