/*
 * The (i) of a form (resources/views/shared/form-info.blade.php) sits beside the heading of its card or
 * modal, like the (i) next to a page title, instead of on a line of its own. Pages and modals loaded
 * later are handled too.
 */
(function () {
    'use strict';

    const HEADINGS = 'h1, h2, h3, h4, h5, h6, .card-title';

    function attach(info) {
        if (info.dataset.formInfoPlaced) {
            return;
        }
        info.dataset.formInfoPlaced = '1';
        const box = info.closest('.modal-content, .card');
        const heading = box && Array.from(box.querySelectorAll(HEADINGS)).find(function (candidate) {
            return !candidate.closest('.form-info, template, [data-print-only]') && candidate.offsetParent !== null;
        });
        if (!heading) {
            // A card without a heading: beside the page title, unless that already has its own (i).
            const title = !info.closest('.modal') && document.querySelector('.content-wrapper h4, .container-xxl h4');
            if (title && !title.querySelector('.page-help-button')) {
                info.classList.add('form-info-inline');
                info.classList.remove('mb-3', 'px-4', 'pt-3');
                title.appendChild(info);
            }
            return;
        }
        info.classList.add('form-info-inline');
        info.classList.remove('mb-3', 'px-4', 'pt-3');
        if (heading.closest('.modal')) {
            // Modal titles are rewritten by scripts (Add / Edit): keep the (i) next to the title, not in it.
            heading.classList.add('d-inline-block', 'align-middle');
            heading.insertAdjacentElement('afterend', info);
        } else {
            heading.appendChild(info);
        }
    }

    function scan(root) {
        (root.querySelectorAll ? root : document).querySelectorAll('.form-info:not([data-form-info-placed])').forEach(attach);
    }

    document.addEventListener('DOMContentLoaded', function () {
        scan(document);
        new MutationObserver(function (changes) {
            changes.forEach(function (change) {
                change.addedNodes.forEach(function (node) {
                    if (node.nodeType === 1) {
                        if (node.matches('.form-info')) {
                            attach(node);
                        }
                        scan(node);
                    }
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    });
    // A modal's heading is only visible once it opens.
    document.addEventListener('shown.bs.modal', function (event) {
        event.target.querySelectorAll('.form-info[data-form-info-placed]:not(.form-info-inline)').forEach(function (info) {
            delete info.dataset.formInfoPlaced;
        });
        scan(event.target);
    });
})();
