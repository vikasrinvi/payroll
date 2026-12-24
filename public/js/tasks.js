/*
 * Long work running in the background (salary runs, PDFs…): a small box at the bottom right shows it
 * with its progress; when it is done a message says so, the page it changed is loaded again, and a
 * file is downloaded / opened. Work is followed across pages and reloads (it is asked for again).
 */
(() => {
    'use strict';

    const POLL_MS = 2000;
    const STORE = 'payroll-tasks';
    const tasks = new Map(); // id => { task, download }
    let timer = null;

    const remembered = () => {
        try {
            return JSON.parse(localStorage.getItem(STORE) || '{}');
        } catch (error) {
            return {};
        }
    };
    const remember = () => {
        try {
            const data = {};
            tasks.forEach((entry, id) => {
                data[id] = { download: !!entry.download };
            });
            localStorage.setItem(STORE, JSON.stringify(data));
        } catch (error) {
            // Storage blocked: followed until the page closes.
        }
    };

    const tray = () => {
        let box = document.getElementById('taskTray');
        if (!box) {
            box = document.createElement('div');
            box.id = 'taskTray';
            box.className = 'task-tray';
            box.setAttribute('aria-live', 'polite');
            document.body.appendChild(box);
        }
        return box;
    };
    const escape = (text) => String(text || '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
    const draw = () => {
        const box = tray();
        const running = Array.from(tasks.values()).map((entry) => entry.task);
        box.classList.toggle('d-none', running.length === 0);
        box.innerHTML = running.map((task) => `<div class="task-tray-item">
            <div class="d-flex justify-content-between gap-2"><strong class="small">${escape(task.label)}</strong><span class="small text-muted">${escape(task.status_label)}</span></div>
            <div class="progress mt-1" style="height:6px"><div class="progress-bar" style="width:${Math.max(3, task.progress)}%"></div></div>
        </div>`).join('');
    };

    const finished = (entry) => {
        const { task } = entry;
        tasks.delete(String(task.id));
        remember();
        draw();
        window.showPayrollToast?.(task.message || task.label, task.failed ? 'danger' : 'success');
        if (task.failed) {
            return;
        }
        if (task.file_url && entry.download) {
            window.location.href = `${task.file_url}${task.file_url.includes('?') ? '&' : '?'}download=1`;
        }
        // The page this work changed (e.g. the Salary Register of that month) is loaded again if it is open.
        if (task.refresh) {
            const target = new URL(task.refresh, window.location.href);
            // Not over something being typed (a row being fixed): that stays until it is saved.
            if (target.pathname === window.location.pathname && !document.querySelector('form[data-keep-edits="1"]')) {
                window.loadPayrollPage?.(target.pathname + target.search);
            }
        }
    };

    const poll = () => {
        timer = null;
        if (!tasks.size) {
            return;
        }
        Promise.all(Array.from(tasks.values()).map((entry) => fetch(entry.task.status_url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        })
            .then((response) => (response.ok ? response.json() : null))
            .then((json) => {
                if (!json) {
                    tasks.delete(String(entry.task.id));
                    return;
                }
                entry.task = json.task;
                if (json.task.finished) {
                    finished(entry);
                }
            })
            .catch(() => { /* try again on the next round */ })))
            .finally(() => {
                remember();
                draw();
                if (tasks.size && !timer) {
                    timer = window.setTimeout(poll, POLL_MS);
                }
            });
    };

    window.trackTask = (task, options = {}) => {
        if (!task || task.finished) {
            return;
        }
        tasks.set(String(task.id), { task, download: !!options.download });
        remember();
        draw();
        if (!timer) {
            timer = window.setTimeout(poll, POLL_MS);
        }
    };

    // A page opened (or reloaded) while work is still running: follow it again.
    const resume = () => {
        const wanted = remembered();
        fetch(document.querySelector('meta[name="tasks-url"]')?.content || '/tasks', {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        })
            .then((response) => (response.ok ? response.json() : { tasks: [] }))
            .then((json) => {
                (json.tasks || []).forEach((task) => {
                    const entry = wanted[task.id];
                    if (!entry) {
                        return;
                    }
                    if (task.finished) {
                        finished({ task, download: entry.download });
                    } else {
                        window.trackTask(task, entry);
                    }
                });
                // Anything remembered that is gone: forget it.
                const known = new Set((json.tasks || []).map((task) => String(task.id)));
                Object.keys(wanted).forEach((id) => {
                    if (!known.has(id)) {
                        tasks.delete(id);
                    }
                });
                remember();
            })
            .catch(() => { /* not signed in or offline: nothing to follow */ });
    };

    // Work a page started by itself (e.g. the Salary Register recalculating an outdated month): followed too.
    const follow = (root) => {
        root.querySelectorAll?.('[data-track-task]').forEach((el) => {
            try {
                window.trackTask(JSON.parse(el.getAttribute('data-track-task')));
            } catch (error) {
                // Not readable: nothing to follow.
            }
            el.removeAttribute('data-track-task');
        });
    };
    const start = () => {
        resume();
        follow(document);
        new MutationObserver((changes) => changes.forEach((change) => change.addedNodes.forEach((node) => {
            if (node.nodeType === 1) {
                follow(node.parentNode || node);
            }
        }))).observe(document.body, { childList: true, subtree: true });
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
