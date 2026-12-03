(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const app = window.EduSync;

        const wrapper = document.getElementById('grades-page');
        const filterForm = document.getElementById('grades-form');
        const tbody = document.getElementById('grades-table-body');
        const pagination = document.getElementById('grades-pagination');
        const addForm = document.getElementById('add-grade-form');
        const messageBox = document.getElementById('grades-message');

        if (!app || !wrapper || !filterForm || !tbody || !pagination ||
            !addForm || !messageBox) return;

        const mode = app.getMode();

        const pollingMode = mode === 'polling';

        if (mode === 'reload') {
            document.getElementById('refresh-data')
                .addEventListener('click', () => location.reload());

            return;
        }

        let controller = null;
        let busy = false;
        let leaving = false;
        let poller = null;
        let operation = 0;

        const queryKeys = [
            'search', 'major_id', 'class_id',
            'subject_id', 'sort', 'order', 'page_size'
        ];

        let snapshot = readQuery(
            Number(wrapper.dataset.page) || 1
        );

        function readQuery(page = 1) {
            const formData = new FormData(filterForm);
            const query = {};

            queryKeys.forEach(key => {
                query[key] = String(formData.get(key) ?? '').trim();
            });

            query.page = page;

            return query;
        }

        function applyQuery(query) {
            queryKeys.forEach(key => {
                const field = filterForm.elements.namedItem(key);

                if (field && field.value !== String(query[key] ?? '')) {
                    field.value = query[key] ?? '';
                }
            });
        }

        function showMessage(message, success) {
            messageBox.textContent = message;
            messageBox.className = success
                ? 'alert alert-success'
                : 'alert alert-danger';
        }

        function cancelRequest() {
            if (controller) {
                controller.abort();
                controller = null;
            }
        }

        function makeElement(tag, text = '', className = '') {
            const element = document.createElement(tag);
            element.textContent = text;
            element.className = className;

            return element;
        }

        function addHidden(form, name, value) {
            const input = document.createElement('input');

            input.type = 'hidden';
            input.name = name;
            input.value = value;

            form.appendChild(input);
        }

        // Build grade table safely.
        function renderRows(grades, preserveEdits = false) {
            const drafts = new Map();
            let focusedKey = null;

            function rowKey(form) {
                return JSON.stringify([
                    form.elements.student_id.value,
                    form.elements.subject_id.value
                ]);
            }

            if (preserveEdits) {
                tbody.querySelectorAll('.grade-row-form').forEach(form => {
                    const score = form.elements.score;
                    const key = rowKey(form);

                    if (score.value !== score.defaultValue) {
                        drafts.set(key, score.value);
                    }
                    if (document.activeElement === score) {
                        focusedKey = key;
                    }
                });
            }

            const nextBody = document.createElement('tbody');
            let focusTarget = null;

            if (grades.length === 0) {
                const row = nextBody.insertRow();
                const cell = row.insertCell();

                cell.colSpan = 8;
                cell.className = 'text-center text-muted py-4';
                cell.textContent = 'No grades found.';
                tbody.replaceChildren(...nextBody.children);

                return;
            }

            grades.forEach(grade => {
                const row = nextBody.insertRow();

                const values = [
                    grade.student_id,
                    grade.full_name,
                    grade.major_code,
                    grade.class_code,
                    grade.subject_name,
                    Number(grade.score).toFixed(2)
                ];

                values.forEach(value => {
                    row.insertCell().textContent = value;
                });

                const status = makeElement(
                    'span',
                    grade.status,
                    grade.status === 'Passed'
                        ? 'badge badge-passed'
                        : 'badge badge-failed'
                );

                row.insertCell().appendChild(status);

                const actions = row.insertCell();

                const form = document.createElement('form');

                form.className =
                    'grade-row-form d-flex gap-2 align-items-center';

                form.method = 'POST';
                form.setAttribute('action', addForm.getAttribute('action'));

                addHidden(form, 'action', 'update');
                addHidden(form, 'student_id', grade.student_id);
                addHidden(form, 'subject_id', grade.subject_id);

                addHidden(
                    form,
                    'csrf_token',
                    addForm.elements.csrf_token.value
                );

                const score = document.createElement('input');

                score.type = 'number';
                score.name = 'score';
                score.min = '0';
                score.max = '10';
                score.step = '0.01';
                score.required = true;
                score.defaultValue = Number(grade.score).toFixed(2);
                score.value = score.defaultValue;

                const key = rowKey(form);
                if (drafts.has(key)) {
                    score.value = drafts.get(key);
                }
                if (key === focusedKey) {
                    focusTarget = score;
                }
                score.className = 'form-control form-control-sm';
                score.style.width = '85px';

                const update = makeElement(
                    'button',
                    'Update',
                    'btn btn-primary btn-sm'
                );

                update.type = 'submit';

                const remove = makeElement(
                    'button',
                    'Delete',
                    'btn btn-outline-danger btn-sm'
                );

                remove.type = 'submit';
                remove.formNoValidate = true;

                const deleteUrl = new URL(
                    form.getAttribute('action'), window.location.href
                );

                deleteUrl.pathname = deleteUrl.pathname.replace(
                    /save\.php$/,
                    'delete.php'
                );

                remove.formAction = deleteUrl.toString();

                remove.addEventListener('click', event => {
                    if (!confirm('Delete this grade?')) {
                        event.preventDefault();
                    }
                });

                form.append(score, update, remove);
                actions.appendChild(form);
            });

            tbody.replaceChildren(...nextBody.children);
            if (focusTarget) focusTarget.focus({ preventScroll: true });
        }

        // Render page information and navigation.
        function renderPagination(info) {
            pagination.replaceChildren();

            const label = makeElement(
                'span',
                `Page ${info.page} of ${Math.max(1, info.total_pages)}`,
                'text-muted'
            );

            const group = makeElement('div', '', 'btn-group');

            function pageButton(text, page, disabled) {
                const button = makeElement(
                    'button',
                    text,
                    'btn btn-outline-primary btn-sm'
                );

                button.type = 'button';
                button.dataset.page = page;
                button.disabled = disabled;

                return button;
            }

            group.append(
                pageButton(
                    'Previous',
                    info.page - 1,
                    info.page <= 1
                ),
                pageButton(
                    'Next',
                    info.page + 1,
                    info.page >= info.total_pages
                )
            );

            pagination.append(label, group);

            document.getElementById('total-records')
                .textContent = info.total_items;
        }

        // Refresh catalog options when data version changes.
        async function loadCatalogs(signal) {
            const types = ['majors', 'classes', 'subjects'];

            const results = await Promise.all(
                types.map(type =>
                    app.api(`/api/${type}.php`, { signal })
                )
            );

            return {
                majors: results[0].data,
                classes: results[1].data,
                subjects: results[2].data
            };
        }

        function renderOptions(select, items, idKey, nameKey, first, value) {
            select.replaceChildren();

            select.appendChild(new Option(first, ''));

            items.forEach(item => {
                select.appendChild(
                    new Option(item[nameKey], item[idKey])
                );
            });

            select.value = value ?? '';

            if (select.selectedIndex < 0) {
                select.value = '';
            }
        }

        function renderCatalogs(catalogs, query) {
            const selectedSubject = addForm.elements.subject_id.value;

            renderOptions(
                filterForm.elements.major_id,
                catalogs.majors,
                'major_id',
                'major_name',
                'All Majors',
                query.major_id
            );

            renderOptions(
                filterForm.elements.class_id,
                catalogs.classes,
                'class_id',
                'class_code',
                'All Classes',
                query.class_id
            );

            renderOptions(
                filterForm.elements.subject_id,
                catalogs.subjects,
                'subject_id',
                'subject_name',
                'All Subjects',
                query.subject_id
            );

            renderOptions(
                addForm.elements.subject_id,
                catalogs.subjects,
                'subject_id',
                'subject_name',
                'Select subject',
                selectedSubject
            );
        }

        // Fetch a new snapshot without reloading the document.
        async function refreshGrades(query, pollSignal = null) {
            if (leaving || pollSignal?.aborted) return false;
            cancelRequest();

            const request = new AbortController();
            controller = request;
            const abortRead = () => request.abort();

            if (pollSignal) {
                pollSignal.addEventListener('abort', abortRead, { once: true });
            } else {
                app.setConnectionStatus('Updating', 'waiting');
            }

            try {
                const nextQuery = { ...query };

                let result = await app.api(
                    '/api/grades.php?' + new URLSearchParams(nextQuery),
                    { signal: request.signal }
                );

                let catalogs = null;

                if (result.version !== wrapper.dataset.version) {
                    catalogs = await loadCatalogs(request.signal);

                    const mapping = {
                        major_id: catalogs.majors,
                        class_id: catalogs.classes,
                        subject_id: catalogs.subjects
                    };

                    let filterChanged = false;

                    Object.entries(mapping).forEach(([key, items]) => {
                        if (
                            nextQuery[key] &&
                            !items.some(item =>
                                String(item[key]) === String(nextQuery[key])
                            )
                        ) {
                            nextQuery[key] = '';
                            filterChanged = true;
                        }
                    });

                    if (filterChanged) {
                        nextQuery.page = 1;

                        result = await app.api(
                            '/api/grades.php?' +
                            new URLSearchParams(nextQuery),
                            { signal: request.signal }
                        );
                    }
                }

                if (controller !== request || leaving || request.signal.aborted) {
                    return false;
                }

                if (catalogs) {
                    renderCatalogs(catalogs, nextQuery);
                }

                renderRows(result.data, Boolean(pollSignal));
                renderPagination(result.pagination);

                wrapper.dataset.version = result.version;
                wrapper.dataset.page = result.pagination.page;

                snapshot = {
                    ...nextQuery,
                    page: result.pagination.page
                };

                applyQuery(snapshot);
                app.syncQuery(snapshot);
                if (!pollSignal) app.setConnectionStatus('Idle', 'idle');

                return true;

            } catch (error) {
                // A failed poll refresh must be retried, not marked successful.
                if (pollSignal) throw error;
                if (error.status === 401) leaving = true;

                if (
                    error.name !== 'AbortError' &&
                    controller === request &&
                    !leaving
                ) {
                    applyQuery(snapshot);
                    app.syncQuery(snapshot);
                    showMessage(error.message, false);
                    app.setConnectionStatus('Error', 'error');
                }

                return false;

            } finally {
                if (pollSignal) {
                    pollSignal.removeEventListener('abort', abortRead);
                }
                if (controller === request) {
                    controller = null;
                }
            }
        }

        function resumePolling() {
            if (poller && !busy && !leaving) poller.start();
        }

        // Stop polling and invalidate older user operations.
        function cancelPendingSearch() {
            operation++;
            liveSearch.cancel();
            if (poller) poller.stop();
            cancelRequest();
        }

        async function userRefresh(query) {
            cancelPendingSearch();
            const token = operation;

            try {
                await refreshGrades(query);
            } finally {
                if (token === operation) resumePolling();
            }
        }

        // Live search with a 300 ms debounce.
        const liveSearch = app.debounce(() => {
            userRefresh(readQuery(1));
        }, 300);

        document.getElementById('grades-search')
            .addEventListener('input', () => {
                if (busy || leaving) return;

                cancelPendingSearch();
                liveSearch();
            });

        filterForm.addEventListener('submit', event => {
            event.preventDefault();

            if (busy || leaving) return;

            userRefresh(readQuery(1));
        });

        filterForm.addEventListener('change', event => {
            if (
                event.target.tagName !== 'SELECT' ||
                busy || leaving
            ) return;

            userRefresh(readQuery(1));
        });

        document.getElementById('grades-reset')
            .addEventListener('click', event => {
                event.preventDefault();

                if (busy || leaving) return;

                cancelPendingSearch();

                const defaults = {
                    search: '',
                    major_id: '',
                    class_id: '',
                    subject_id: '',
                    sort: 'student_id',
                    order: 'asc',
                    page_size: '20',
                    page: 1
                };

                applyQuery(defaults);
                userRefresh(defaults);
            });

        pagination.addEventListener('click', event => {
            const button = event.target.closest('a, button');

            if (!button) return;

            event.preventDefault();

            if (busy || leaving || button.disabled) return;

            const page = Number(
                button.dataset.page ||
                new URL(button.href, location.href)
                    .searchParams.get('page')
            );

            if (!Number.isInteger(page) || page < 1) return;

            userRefresh({ ...snapshot, page });
        });

        document.getElementById('refresh-data')
            .addEventListener('click', () => {
                if (busy || leaving) return;

                userRefresh(readQuery(Number(wrapper.dataset.page) || 1));
            });

        function setBusy(value) {
            busy = value;

            document.querySelectorAll(
                '#grades-form input, #grades-form select, ' +
                '#grades-form button, #add-grade-form input, ' +
                '#add-grade-form select, #add-grade-form button, ' +
                '.grade-row-form input, .grade-row-form button'
            ).forEach(element => {
                element.disabled = value;
            });
        }

        // Handle Create, Update and Delete using AJAX POST.
        document.addEventListener('submit', event => {
            const form = event.target;

            if (
                form !== addForm &&
                !form.classList.contains('grade-row-form')
            ) return;

            event.preventDefault();

            if (busy || leaving) return;

            cancelPendingSearch();

            const data = new FormData(form);

            const action = event.submitter?.hasAttribute('formaction')
                ? 'delete'
                : data.get('action');

            const body = {
                action: action,
                student_id: String(data.get('student_id') ?? '').trim(),
                subject_id: Number(data.get('subject_id'))
            };

            if (action !== 'delete') {
                body.score = Number(data.get('score'));
            }

            const query = { ...snapshot };

            applyQuery(query);
            setBusy(true);

            async function mutate() {
                try {
                    const result = await app.api('/api/grades.php', {
                        method: 'POST',
                        body: body
                    });

                    if (action === 'create') {
                        addForm.reset();
                    }

                    if (leaving) return;

                    const refreshed = await refreshGrades(query);

                    showMessage(
                        refreshed
                            ? result.message
                            : result.message + '. Please refresh the list.',
                        refreshed
                    );

                } catch (error) {
                    if (error.status === 401) leaving = true;
                    if (!leaving) {
                        showMessage(error.message, false);
                        app.setConnectionStatus('Error', 'error');
                    }
                } finally {
                    setBusy(false);
                    resumePolling();
                }
            }

            app.trackMutation(mutate());
        });

        // Cancel unfinished reads when switching mode.
        app.registerBeforeModeSwitch(() => {
            leaving = true;
            cancelPendingSearch();
        });

        window.addEventListener('pagehide', () => {
            leaving = true;
            cancelPendingSearch();
        });

        window.addEventListener('pageshow', event => {
            if (event.persisted) {
                leaving = false;
                resumePolling();
            }
        });

        // Start only in Long Polling mode, using the SSR snapshot version.
        if (pollingMode) {
            if (typeof app.createPoller !== 'function') {
                showMessage('Long Polling script is not available.', false);
                app.setConnectionStatus('Connection stopped', 'error');
                return;
            }

            poller = app.createPoller({
                getVersion: () => wrapper.dataset.version,
                refresh: async signal => {
                    const updated = await refreshGrades(snapshot, signal);
                    if (!updated && !signal.aborted) {
                        throw new Error('Unable to refresh grade data.');
                    }
                },
                onStatus: app.setConnectionStatus
            });

            resumePolling();
        }
    });
})();
