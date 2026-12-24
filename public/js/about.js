/* Admin → About Software (resources/views/about/index.blade.php): pick a module, find one, jump to what it needs. */
(function () {
    'use strict';

    function page() {
        return document.querySelector('.about-page');
    }

    function showModule(key) {
        var root = page();
        var pane = root && root.querySelector('#about-' + CSS.escape(key));
        if (!pane) {
            return;
        }
        root.querySelectorAll('[data-about-module]').forEach(function (item) {
            item.classList.toggle('active', item.getAttribute('data-about-module') === key);
        });
        pane.parentElement.querySelectorAll(':scope > .tab-pane').forEach(function (other) {
            other.classList.toggle('active', other === pane);
            other.classList.toggle('show', other === pane);
        });
        var card = pane.closest('.col-lg-8');
        if (card && card.getBoundingClientRect().top < 0) {
            card.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function showTab(name) {
        var button = page() && page().querySelector('[data-about-tab-name="' + name + '"]');
        if (button && window.bootstrap) {
            bootstrap.Tab.getOrCreateInstance(button).show();
        }
    }

    document.addEventListener('click', function (event) {
        var item = event.target.closest('.about-page [data-about-module]');
        var go = event.target.closest('.about-page [data-about-go]');
        var tab = event.target.closest('.about-page [data-about-tab]');
        if (item || go) {
            event.preventDefault();
            showModule((item || go).getAttribute(item ? 'data-about-module' : 'data-about-go'));
        } else if (tab) {
            event.preventDefault();
            showTab(tab.getAttribute('data-about-tab'));
        }
    });

    document.addEventListener('input', function (event) {
        if (!event.target.matches('.about-page [data-about-search]')) {
            return;
        }
        var root = page();
        var words = event.target.value.toLowerCase().trim();
        var any = false;
        root.querySelectorAll('[data-about-group]').forEach(function (group) {
            var shown = 0;
            group.querySelectorAll('[data-about-module]').forEach(function (item) {
                var match = !words || item.getAttribute('data-about-search-text').indexOf(words) !== -1;
                item.classList.toggle('d-none', !match);
                shown += match ? 1 : 0;
            });
            group.classList.toggle('d-none', shown === 0);
            any = any || shown > 0;
        });
        root.querySelector('[data-about-search-empty]').classList.toggle('d-none', any);
    });
})();
