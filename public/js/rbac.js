/* Roles & Permissions: add / edit role modal, select-all, user role modal. */
(() => {
    'use strict';

    const slugify = (value) => String(value || '')
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '');

    const permissionBoxes = (form) => Array.from(form.querySelectorAll('[name="permissions[]"]'));
    const showModal = (id) => bootstrap.Modal.getOrCreateInstance(document.getElementById(id)).show();

    // Only the permissions the signed-in user may give for the chosen group are listed (Super Admin: all);
    // a module with none of them is left out. Ticks the role has beyond those are kept when saved (server).
    const applyGroup = (form) => {
        const group = form.querySelector('[name="group"]');
        if (!group) {
            return;
        }
        const kind = group.value === 'internal' ? 'internal' : 'category';
        const grantable = JSON.parse(group.getAttribute(`data-grantable-${kind}`) || '[]').map(String);
        permissionBoxes(form).forEach((checkbox) => {
            const listed = grantable.includes(checkbox.value);
            checkbox.disabled = !listed;
            checkbox.closest('.role-permission-check')?.classList.toggle('d-none', !listed);
        });
        form.querySelectorAll('.role-permission-tr').forEach((row) => {
            row.querySelectorAll('td').forEach((cell) => {
                const none = cell.querySelector('.role-permission-none');
                if (none) {
                    none.classList.toggle('d-none', !!cell.querySelector('.role-permission-check:not(.d-none)'));
                }
            });
            row.classList.toggle('d-none', !row.querySelector('.role-permission-check:not(.d-none)'));
        });
    };

    const setSelectAllState = (form) => {
        const selectAll = document.getElementById('roleSelectAll');
        if (!selectAll || !form) {
            return;
        }
        const permissions = permissionBoxes(form).filter((checkbox) => !checkbox.disabled);
        const checked = permissions.filter((checkbox) => checkbox.checked).length;
        selectAll.checked = permissions.length > 0 && checked === permissions.length;
        selectAll.indeterminate = checked > 0 && checked < permissions.length;
    };

    const resetRoleForm = (groupKey) => {
        const form = document.getElementById('roleForm');
        if (!form) {
            return;
        }
        form.reset();
        form.action = form.getAttribute('data-store-action');
        form.querySelector('[data-role-method]').value = 'POST';
        form.querySelector('[data-role-code-field]').value = '';
        document.getElementById('roleModalTitle').textContent = 'Add New Role';
        permissionBoxes(form).forEach((checkbox) => {
            checkbox.checked = false;
        });
        const group = form.querySelector('[name="group"]');
        if (group) {
            group.disabled = false;
            if (groupKey) {
                group.value = groupKey;
            }
        }
        applyGroup(form);
        setSelectAllState(form);
    };

    document.addEventListener('click', (event) => {
        const addButton = event.target.closest('#addRoleBtn, .js-add-role');
        if (addButton) {
            resetRoleForm(addButton.getAttribute('data-group'));
            showModal('roleModal');
            return;
        }

        const roleButton = event.target.closest('.role-edit-btn');
        if (roleButton) {
            const form = document.getElementById('roleForm');
            const permissions = JSON.parse(roleButton.getAttribute('data-permissions') || '[]').map(String);

            form.action = roleButton.getAttribute('data-action');
            form.querySelector('[data-role-method]').value = 'PUT';
            form.querySelector('[data-role-code-field]').value = roleButton.getAttribute('data-code');
            form.querySelector('[name="name"]').value = roleButton.getAttribute('data-name');
            form.querySelector('[name="status"]').value = roleButton.getAttribute('data-status');
            document.getElementById('roleModalTitle').textContent = roleButton.getAttribute('data-title');

            permissionBoxes(form).forEach((checkbox) => {
                checkbox.checked = permissions.includes(checkbox.value);
            });
            const group = form.querySelector('[name="group"]');
            if (group) {
                const roleGroup = roleButton.getAttribute('data-group');
                // A group the user cannot pick (e.g. a removed category) stays as it is: not sent.
                const known = Array.from(group.options).some((option) => option.value === roleGroup);
                group.value = known ? roleGroup : group.value;
                group.disabled = !known;
            }
            applyGroup(form);
            setSelectAllState(form);
            showModal('roleModal');
            return;
        }

        const userButton = event.target.closest('.user-role-edit-btn');
        const userForm = document.getElementById('userRoleForm');
        if (userButton && userForm) {
            userForm.action = userButton.getAttribute('data-action');
            userForm.querySelector('[name="role_id"]').value = userButton.getAttribute('data-role-id') || '';
            document.getElementById('userRoleModalTitle').textContent = `Edit Role - ${userButton.getAttribute('data-user-name')}`;
            showModal('userRoleModal');
        }
    });

    document.addEventListener('change', (event) => {
        const selectAll = event.target.closest('#roleSelectAll');
        const form = document.getElementById('roleForm');

        if (selectAll && form) {
            permissionBoxes(form).filter((checkbox) => !checkbox.disabled).forEach((checkbox) => {
                checkbox.checked = selectAll.checked;
            });
            setSelectAllState(form);
            return;
        }
        if (event.target.matches('#roleForm [name="group"]')) {
            applyGroup(form);
            setSelectAllState(form);
            return;
        }
        if (event.target.matches('[name="permissions[]"]')) {
            setSelectAllState(form);
        }
    });

    document.addEventListener('submit', (event) => {
        const form = event.target.closest('#roleForm');
        if (form && form.querySelector('[data-role-method]').value === 'POST') {
            form.querySelector('[data-role-code-field]').value = slugify(form.querySelector('[name="name"]').value);
        }
    });
})();
