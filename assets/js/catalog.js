(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const page = document.getElementById('catalog-page');
        if (!page) return;

        const app = window.EduSync;
        const type = page.dataset.type;
        const label = page.dataset.label;
        const prefix = { majors: 'major', classes: 'class', subjects: 'subject' }[type];
        const endpoint = `/api/${type}.php`;
        const idKey = prefix + '_id';
        const codeKey = prefix + '_code';
        const nameKey = prefix + '_name';
        const isClass = type === 'classes';

        const form = document.getElementById('catalog-form');
        const fields = document.getElementById('catalog-fields');
        const code = document.getElementById('catalog-code');
        const name = document.getElementById('catalog-name');
        const major = document.getElementById('catalog-major');
        const title = document.getElementById('catalog-form-title');
        const save = document.getElementById('catalog-save');
        const cancel = document.getElementById('catalog-cancel');
        const refresh = document.getElementById('catalog-refresh');
        const tbody = document.getElementById('catalog-table-body');
        const total = document.getElementById('catalog-total');
        const message = document.getElementById('catalog-message');

        let rows = [];
        let editId = null;
        let busy = false;
        let loaded = false;

        function showMessage(text, success) {
            message.textContent = text;
            message.className = success ? 'alert alert-success' : 'alert alert-danger';
        }

        function clearMessage() {
            message.textContent = '';
            message.className = 'alert d-none';
        }

        function setBusy(value) {
            busy = value;
            fields.disabled = value || !loaded;
            refresh.disabled = value;
            tbody.querySelectorAll('button').forEach(button => {
                button.disabled = value;
            });
        }

        function resetForm() {
            editId = null;
            form.reset();
            code.readOnly = false;
            title.textContent = `Add ${label}`;
            save.textContent = `Add ${label}`;
            cancel.classList.add('d-none');
        }

        function edit(item) {
            editId = item[idKey];
            code.value = item[codeKey];
            code.readOnly = true;
            name.value = item[nameKey];
            if (isClass) major.value = String(item.major_id);
            title.textContent = `Edit ${label}`;
            save.textContent = 'Save Changes';
            cancel.classList.remove('d-none');
            name.focus();
        }

        function makeButton(text, className, action, id) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = text;
            button.className = className;
            button.dataset.action = action;
            button.dataset.id = String(id);
            button.disabled = busy;
            return button;
        }

        function renderRows(items) {
            const fragment = document.createDocumentFragment();

            if (items.length === 0) {
                const row = document.createElement('tr');
                const cell = row.insertCell();
                cell.colSpan = isClass ? 4 : 3;
                cell.className = 'text-center text-muted py-4';
                cell.textContent = 'No records found.';
                fragment.appendChild(row);
            }

            items.forEach(item => {
                const row = document.createElement('tr');
                row.insertCell().textContent = item[codeKey];
                row.insertCell().textContent = item[nameKey];
                if (isClass) {
                    row.insertCell().textContent = `${item.major_code} - ${item.major_name}`;
                }

                const actions = row.insertCell();
                const group = document.createElement('div');
                group.className = 'd-flex flex-wrap gap-2';
                group.append(
                    makeButton('Edit', 'btn btn-outline-primary btn-sm', 'edit', item[idKey]),
                    makeButton('Delete', 'btn btn-outline-danger btn-sm', 'delete', item[idKey])
                );
                actions.appendChild(group);
                fragment.appendChild(row);
            });

            tbody.replaceChildren(fragment);
            total.textContent = String(items.length);
        }

        function renderMajors(items) {
            const selected = major.value;
            major.replaceChildren(new Option('Select major', ''));
            items.forEach(item => {
                major.appendChild(new Option(
                    `${item.major_code} - ${item.major_name}`,
                    String(item.major_id)
                ));
            });
            major.value = selected;
            if (major.selectedIndex < 0) major.value = '';
        }

        async function load() {
            const requests = [app.api(endpoint)];
            if (isClass) requests.push(app.api('/api/majors.php'));
            const results = await Promise.all(requests);

            if (isClass) renderMajors(results[1].data);
            rows = results[0].data;
            renderRows(rows);
            loaded = true;

            if (editId !== null && !rows.some(item => String(item[idKey]) === String(editId))) {
                resetForm();
            }
        }

        async function refreshList() {
            if (busy) return;
            clearMessage();
            setBusy(true);
            try {
                await load();
            } catch (error) {
                showMessage(error.message, false);
                if (!loaded) {
                    tbody.replaceChildren();
                    const cell = tbody.insertRow().insertCell();
                    cell.colSpan = isClass ? 4 : 3;
                    cell.className = 'text-center text-muted py-4';
                    cell.textContent = 'Unable to load records. Please refresh.';
                }
            } finally {
                setBusy(false);
            }
        }

        async function mutate(body) {
            if (busy) return;
            clearMessage();
            setBusy(true);
            try {
                const result = await app.api(endpoint, { method: 'POST', body });
                if (body.action !== 'delete' || String(body[idKey]) === String(editId)) {
                    resetForm();
                }

                try {
                    await load();
                    showMessage(result.message, true);
                } catch (error) {
                    showMessage(result.message + '. List refresh failed: ' + error.message, false);
                }
            } catch (error) {
                showMessage(error.message, false);
            } finally {
                setBusy(false);
            }
        }

        form.addEventListener('submit', event => {
            event.preventDefault();
            if (busy || !loaded) return;

            const body = {
                action: editId === null ? 'create' : 'update',
                [codeKey]: code.value.trim().toUpperCase(),
                [nameKey]: name.value.trim()
            };
            if (editId !== null) body[idKey] = Number(editId);
            if (isClass) body.major_id = Number(major.value);
            mutate(body);
        });

        tbody.addEventListener('click', event => {
            const button = event.target.closest('button[data-action]');
            if (!button || busy) return;
            const item = rows.find(row => String(row[idKey]) === button.dataset.id);
            if (!item) return;

            if (button.dataset.action === 'edit') {
                clearMessage();
                edit(item);
            } else if (button.dataset.action === 'delete') {
                if (!confirm(`Delete ${item[codeKey]}?`)) return;
                mutate({ action: 'delete', [idKey]: Number(item[idKey]) });
            }
        });

        cancel.addEventListener('click', () => {
            resetForm();
            clearMessage();
        });
        refresh.addEventListener('click', refreshList);
        refreshList();
    });
})();
