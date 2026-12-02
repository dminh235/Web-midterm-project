(function () {
    'use strict';

    const config = window.STUDENTS_PAGE_CONFIG || null;
    if (!config) {
        return;
    }

    const state = {
        method: config.method || 'reload',
        studentsApiUrl: config.studentsApiUrl || '/EduSync-AJAX/api/students.php',
        pollApiUrl: config.pollApiUrl || '/EduSync-AJAX/api/poll.php',
        pageUrl: config.pageUrl || '/EduSync-AJAX/students/index.php',
        csrfToken: config.csrfToken || '',
        version: String(config.initialVersion ?? '0'),
        filters: Object.assign(
            {
                search: '',
                major_id: '',
                class_id: '',
                sort: 'student_id',
                order: 'asc',
                page: 1,
                page_size: 10
            },
            config.filters || {}
        ),
        isLoading: false,
        pollAbortController: null,
        pollTimerId: null,
        isUnloading: false
    };

    const dom = {
        alertBox: document.getElementById('students-alert'),
        versionBadge: document.getElementById('data-version-badge'),
        pollingBadge: document.getElementById('polling-status-badge'),
        btnRefresh: document.getElementById('btn-refresh-students'),
        filterForm: document.getElementById('student-filter-form'),
        filterSearch: document.getElementById('filter-search'),
        filterMajor: document.getElementById('filter-major'),
        filterClass: document.getElementById('filter-class'),
        filterSort: document.getElementById('filter-sort'),
        filterOrder: document.getElementById('filter-order'),
        filterPageSize: document.getElementById('filter-page-size'),
        btnResetFilters: document.getElementById('btn-reset-filters'),
        tbody: document.getElementById('students-tbody'),
        summary: document.getElementById('students-summary'),
        pagination: document.getElementById('students-pagination'),
        createModalEl: document.getElementById('createStudentModal'),
        createForm: document.getElementById('create-student-form'),
        editModalEl: document.getElementById('editStudentModal'),
        editForm: document.getElementById('edit-student-form'),
        deleteModalEl: document.getElementById('deleteStudentModal'),
        deleteForm: document.getElementById('delete-student-form')
    };

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function showAlert(type, message) {
        if (!dom.alertBox) {
            return;
        }
        const safeType = ['success', 'danger', 'warning', 'info'].includes(type) ? type : 'info';
        dom.alertBox.innerHTML =
            '<div class="alert alert-' + safeType + ' alert-dismissible fade show" role="alert">' +
                escapeHtml(message) +
                '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
            '</div>';
    }

    function hideBootstrapModal(modalEl) {
        if (!modalEl) {
            return;
        }
        if (window.bootstrap && window.bootstrap.Modal) {
            const instance = window.bootstrap.Modal.getOrCreateInstance(modalEl);
            instance.hide();
        }
    }

    function updateVersionBadge(newVersion) {
        if (newVersion === undefined || newVersion === null || newVersion === '') {
            return;
        }
        state.version = String(newVersion);
        if (dom.versionBadge) {
            dom.versionBadge.textContent = 'v' + state.version;
        }
    }

    function setPollingStatus(text, variant) {
        if (!dom.pollingBadge) {
            return;
        }
        dom.pollingBadge.className = 'badge rounded-pill ' + variant;
        dom.pollingBadge.textContent = text;
    }

    function buildQueryParams(filtersObj, includeMethod) {
        const params = new URLSearchParams();
        if (includeMethod) {
            params.set('method', state.method);
        }
        if (filtersObj.search) {
            params.set('search', String(filtersObj.search));
        }
        if (filtersObj.major_id) {
            params.set('major_id', String(filtersObj.major_id));
        }
        if (filtersObj.class_id) {
            params.set('class_id', String(filtersObj.class_id));
        }
        if (filtersObj.sort && filtersObj.sort !== 'student_id') {
            params.set('sort', String(filtersObj.sort));
        }
        if (filtersObj.order && filtersObj.order !== 'asc') {
            params.set('order', String(filtersObj.order));
        }
        if (Number(filtersObj.page) > 1) {
            params.set('page', String(filtersObj.page));
        }
        if (Number(filtersObj.page_size) && Number(filtersObj.page_size) !== 10) {
            params.set('page_size', String(filtersObj.page_size));
        }
        return params;
    }

    function syncBrowserUrl() {
        if (!window.history || !window.history.replaceState) {
            return;
        }
        const params = buildQueryParams(state.filters, true);
        const qs = params.toString();
        const nextUrl = state.pageUrl + (qs ? '?' + qs : '');
        window.history.replaceState(null, '', nextUrl);
    }

    function syncClassOptionsWithMajor() {
        if (!dom.filterMajor || !dom.filterClass) {
            return;
        }
        const selectedMajor = dom.filterMajor.value;
        const options = dom.filterClass.querySelectorAll('option[data-major-id]');
        let currentOptionVisible = true;

        options.forEach(function (opt) {
            const optMajor = opt.getAttribute('data-major-id') || '';
            const visible = !selectedMajor || optMajor === selectedMajor;
            opt.hidden = !visible;
            opt.disabled = !visible;
            if (opt.selected && !visible) {
                currentOptionVisible = false;
            }
        });

        if (!currentOptionVisible) {
            dom.filterClass.value = '';
        }
    }

    function readFiltersFromForm() {
        state.filters.search = dom.filterSearch ? dom.filterSearch.value.trim() : '';
        state.filters.major_id = dom.filterMajor ? dom.filterMajor.value : '';
        state.filters.class_id = dom.filterClass ? dom.filterClass.value : '';
        state.filters.sort = dom.filterSort ? dom.filterSort.value : 'student_id';
        state.filters.order = dom.filterOrder ? dom.filterOrder.value : 'asc';
        state.filters.page_size = dom.filterPageSize ? Number(dom.filterPageSize.value) || 10 : 10;
    }

    function writeFiltersToForm() {
        if (dom.filterSearch) dom.filterSearch.value = state.filters.search || '';
        if (dom.filterMajor) dom.filterMajor.value = state.filters.major_id ? String(state.filters.major_id) : '';
        syncClassOptionsWithMajor();
        if (dom.filterClass) dom.filterClass.value = state.filters.class_id ? String(state.filters.class_id) : '';
        if (dom.filterSort) dom.filterSort.value = state.filters.sort || 'student_id';
        if (dom.filterOrder) dom.filterOrder.value = state.filters.order || 'asc';
        if (dom.filterPageSize) dom.filterPageSize.value = String(state.filters.page_size || 10);
    }

    function renderStudentsRows(items) {
        if (!dom.tbody) {
            return;
        }
        if (!Array.isArray(items) || items.length === 0) {
            dom.tbody.innerHTML =
                '<tr>' +
                    '<td colspan="7" class="text-center text-muted py-4">' +
                        'No students matched the current search and filter criteria.' +
                    '</td>' +
                '</tr>';
            return;
        }

        const html = items.map(function (student) {
            const hasGpa = student.gpa !== null && student.gpa !== undefined;
            const gpaNum = hasGpa ? Number(student.gpa) : null;
            const badgeClass = gpaNum >= 5.0 ? 'badge-passed' : 'badge-failed';
            const gpaHtml = hasGpa
                ? '<span class="badge rounded-pill ' + badgeClass + '">' + escapeHtml(gpaNum.toFixed(2)) + '</span>'
                : '<span class="badge rounded-pill bg-light text-muted border">N/A</span>';

            return (
                '<tr data-student-id="' + escapeHtml(student.student_id) + '">' +
                    '<td class="fw-semibold text-nowrap">' + escapeHtml(student.student_id) + '</td>' +
                    '<td>' + escapeHtml(student.full_name) + '</td>' +
                    '<td class="text-muted small">' + escapeHtml(student.email) + '</td>' +
                    '<td class="text-nowrap"><span class="badge bg-light text-dark border">' + escapeHtml(student.class_code) + '</span></td>' +
                    '<td class="small">' + escapeHtml(student.major_code + ' - ' + student.major_name) + '</td>' +
                    '<td class="text-end text-nowrap">' + gpaHtml + '</td>' +
                    '<td class="text-end text-nowrap">' +
                        '<button type="button" ' +
                            'class="btn btn-outline-primary btn-sm btn-edit-student me-1" ' +
                            'data-bs-toggle="modal" ' +
                            'data-bs-target="#editStudentModal" ' +
                            'data-student-id="' + escapeHtml(student.student_id) + '" ' +
                            'data-full-name="' + escapeHtml(student.full_name) + '" ' +
                            'data-email="' + escapeHtml(student.email) + '" ' +
                            'data-class-id="' + escapeHtml(student.class_id) + '">' +
                            'Edit' +
                        '</button>' +
                        '<button type="button" ' +
                            'class="btn btn-outline-danger btn-sm btn-delete-student" ' +
                            'data-bs-toggle="modal" ' +
                            'data-bs-target="#deleteStudentModal" ' +
                            'data-student-id="' + escapeHtml(student.student_id) + '" ' +
                            'data-full-name="' + escapeHtml(student.full_name) + '">' +
                            'Delete' +
                        '</button>' +
                    '</td>' +
                '</tr>'
            );
        }).join('');

        dom.tbody.innerHTML = html;
    }

    function renderPagination(pagination) {
        if (!pagination) {
            return;
        }
        const totalItems = Number(pagination.total_items) || 0;
        const currentPage = Number(pagination.page) || 1;
        const pageSize = Number(pagination.page_size) || 10;
        const totalPages = Number(pagination.total_pages) || 1;

        state.filters.page = currentPage;
        state.filters.page_size = pageSize;

        if (dom.summary) {
            const fromItem = totalItems === 0 ? 0 : (currentPage - 1) * pageSize + 1;
            const toItem = Math.min(totalItems, currentPage * pageSize);
            dom.summary.innerHTML =
                'Showing <strong>' + fromItem + '</strong>–<strong>' + toItem + '</strong> of <strong>' + totalItems + '</strong> students';
        }

        if (!dom.pagination) {
            return;
        }

        if (totalPages <= 1) {
            dom.pagination.innerHTML = '';
            return;
        }

        const startPage = Math.max(1, currentPage - 2);
        const endPage = Math.min(totalPages, currentPage + 2);
        let itemsHtml = '';

        const prevDisabled = currentPage <= 1 ? ' disabled' : '';
        itemsHtml +=
            '<li class="page-item' + prevDisabled + '">' +
                '<a class="page-link" href="#" data-page="' + Math.max(1, currentPage - 1) + '">Previous</a>' +
            '</li>';

        for (let p = startPage; p <= endPage; p++) {
            const activeClass = p === currentPage ? ' active' : '';
            itemsHtml +=
                '<li class="page-item' + activeClass + '">' +
                    '<a class="page-link" href="#" data-page="' + p + '">' + p + '</a>' +
                '</li>';
        }

        const nextDisabled = currentPage >= totalPages ? ' disabled' : '';
        itemsHtml +=
            '<li class="page-item' + nextDisabled + '">' +
                '<a class="page-link" href="#" data-page="' + Math.min(totalPages, currentPage + 1) + '">Next</a>' +
            '</li>';

        dom.pagination.innerHTML = '<ul class="pagination pagination-sm mb-0">' + itemsHtml + '</ul>';
    }

    async function fetchStudents(options) {
        const opts = Object.assign({ silent: false }, options || {});
        if (state.isLoading && !opts.silent) {
            return;
        }

        state.isLoading = true;
        if (!opts.silent && dom.tbody) {
            dom.tbody.classList.add('opacity-50');
        }

        try {
            const params = buildQueryParams(state.filters, false);
            const qs = params.toString();
            const requestUrl = state.studentsApiUrl + (qs ? '?' + qs : '');

            const response = await fetch(requestUrl, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json'
                },
                cache: 'no-store'
            });

            const payload = await response.json();
            if (!response.ok || !payload || payload.success !== true) {
                throw new Error((payload && payload.message) || 'Failed to load students.');
            }

            const data = payload.data || {};
            if (data.filters) {
                state.filters = Object.assign({}, state.filters, data.filters);
            }
            renderStudentsRows(data.items || []);
            renderPagination(data.pagination || null);
            updateVersionBadge(data.data_version);
            syncBrowserUrl();
        } catch (err) {
            if (!opts.silent) {
                showAlert('danger', err.message || 'Unable to fetch students.');
            }
        } finally {
            state.isLoading = false;
            if (dom.tbody) {
                dom.tbody.classList.remove('opacity-50');
            }
        }
    }

    async function sendMutation(httpMethod, bodyPayload) {
        const response = await fetch(state.studentsApiUrl, {
            method: httpMethod,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': state.csrfToken
            },
            body: JSON.stringify(bodyPayload)
        });

        let payload = null;
        try {
            payload = await response.json();
        } catch (e) {
            throw new Error('Server returned an invalid JSON response.');
        }

        if (!response.ok || !payload || payload.success !== true) {
            throw new Error((payload && payload.message) || 'Operation failed.');
        }

        return payload;
    }

    function bindModalPopulation() {
        if (dom.editModalEl) {
            dom.editModalEl.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                if (!button) return;
                document.getElementById('edit-student-id-hidden').value = button.getAttribute('data-student-id') || '';
                document.getElementById('edit-student-id-display').value = button.getAttribute('data-student-id') || '';
                document.getElementById('edit-full-name').value = button.getAttribute('data-full-name') || '';
                document.getElementById('edit-email').value = button.getAttribute('data-email') || '';
                document.getElementById('edit-class-id').value = button.getAttribute('data-class-id') || '';
            });
        }

        if (dom.deleteModalEl) {
            dom.deleteModalEl.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                if (!button) return;
                const id = button.getAttribute('data-student-id') || '';
                const name = button.getAttribute('data-full-name') || '';
                document.getElementById('delete-student-id-hidden').value = id;
                document.getElementById('delete-student-label').textContent = id + ' (' + name + ')';
            });
        }
    }

    function bindAjaxAndPollingHandlers() {
        let searchDebounceTimer = null;

        if (dom.filterForm) {
            dom.filterForm.addEventListener('submit', function (event) {
                event.preventDefault();
                readFiltersFromForm();
                state.filters.page = 1;
                fetchStudents();
            });
        }

        if (dom.filterSearch) {
            dom.filterSearch.addEventListener('input', function () {
                clearTimeout(searchDebounceTimer);
                searchDebounceTimer = setTimeout(function () {
                    readFiltersFromForm();
                    state.filters.page = 1;
                    fetchStudents();
                }, 300);
            });
        }

        [dom.filterMajor, dom.filterClass, dom.filterSort, dom.filterOrder, dom.filterPageSize].forEach(function (el) {
            if (!el) return;
            el.addEventListener('change', function () {
                if (el === dom.filterMajor) {
                    syncClassOptionsWithMajor();
                }
                readFiltersFromForm();
                state.filters.page = 1;
                fetchStudents();
            });
        });

        if (dom.btnResetFilters) {
            dom.btnResetFilters.addEventListener('click', function (event) {
                event.preventDefault();
                state.filters = {
                    search: '',
                    major_id: '',
                    class_id: '',
                    sort: 'student_id',
                    order: 'asc',
                    page: 1,
                    page_size: 10
                };
                writeFiltersToForm();
                fetchStudents();
            });
        }

        if (dom.btnRefresh) {
            dom.btnRefresh.addEventListener('click', function () {
                fetchStudents();
            });
        }

        if (dom.pagination) {
            dom.pagination.addEventListener('click', function (event) {
                const link = event.target.closest('a.page-link[data-page]');
                if (!link) return;
                event.preventDefault();
                const parentLi = link.closest('.page-item');
                if (parentLi && (parentLi.classList.contains('disabled') || parentLi.classList.contains('active'))) {
                    return;
                }
                const targetPage = Number(link.getAttribute('data-page')) || 1;
                state.filters.page = targetPage;
                fetchStudents();
            });
        }

        if (dom.createForm) {
            dom.createForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                const submitBtn = dom.createForm.querySelector('button[type="submit"]');
                if (submitBtn) submitBtn.disabled = true;

                try {
                    const payload = {
                        student_id: document.getElementById('create-student-id').value.trim(),
                        full_name: document.getElementById('create-full-name').value.trim(),
                        email: document.getElementById('create-email').value.trim(),
                        class_id: document.getElementById('create-class-id').value
                    };
                    const res = await sendMutation('POST', payload);
                    hideBootstrapModal(dom.createModalEl);
                    dom.createForm.reset();
                    if (res.data && res.data.data_version !== undefined) {
                        updateVersionBadge(res.data.data_version);
                    }
                    showAlert('success', res.message || 'Student created successfully.');
                    await fetchStudents({ silent: true });
                } catch (err) {
                    showAlert('danger', err.message || 'Failed to create student.');
                } finally {
                    if (submitBtn) submitBtn.disabled = false;
                }
            });
        }

        if (dom.editForm) {
            dom.editForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                const submitBtn = dom.editForm.querySelector('button[type="submit"]');
                if (submitBtn) submitBtn.disabled = true;

                try {
                    const payload = {
                        student_id: document.getElementById('edit-student-id-hidden').value.trim(),
                        full_name: document.getElementById('edit-full-name').value.trim(),
                        email: document.getElementById('edit-email').value.trim(),
                        class_id: document.getElementById('edit-class-id').value
                    };
                    const res = await sendMutation('PUT', payload);
                    hideBootstrapModal(dom.editModalEl);
                    if (res.data && res.data.data_version !== undefined) {
                        updateVersionBadge(res.data.data_version);
                    }
                    showAlert('success', res.message || 'Student updated successfully.');
                    await fetchStudents({ silent: true });
                } catch (err) {
                    showAlert('danger', err.message || 'Failed to update student.');
                } finally {
                    if (submitBtn) submitBtn.disabled = false;
                }
            });
        }

        if (dom.deleteForm) {
            dom.deleteForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                const submitBtn = dom.deleteForm.querySelector('button[type="submit"]');
                if (submitBtn) submitBtn.disabled = true;

                try {
                    const payload = {
                        student_id: document.getElementById('delete-student-id-hidden').value.trim()
                    };
                    const res = await sendMutation('DELETE', payload);
                    hideBootstrapModal(dom.deleteModalEl);
                    if (res.data && res.data.data_version !== undefined) {
                        updateVersionBadge(res.data.data_version);
                    }
                    showAlert('success', res.message || 'Student deleted successfully.');
                    await fetchStudents({ silent: true });
                } catch (err) {
                    showAlert('danger', err.message || 'Failed to delete student.');
                } finally {
                    if (submitBtn) submitBtn.disabled = false;
                }
            });
        }
    }

    function scheduleNextPoll(delayMs) {
        if (state.isUnloading || state.method !== 'polling') {
            return;
        }
        clearTimeout(state.pollTimerId);
        state.pollTimerId = setTimeout(runLongPollCycle, delayMs);
    }

    async function runLongPollCycle() {
        if (state.isUnloading || state.method !== 'polling') {
            return;
        }

        if (state.pollAbortController) {
            state.pollAbortController.abort();
        }
        const controller = new AbortController();
        state.pollAbortController = controller;

        setPollingStatus('● Polling (v' + state.version + ')', 'bg-success-subtle text-success border border-success-subtle');

        try {
            const url =
                state.pollApiUrl +
                '?since_version=' + encodeURIComponent(state.version) +
                '&version=' + encodeURIComponent(state.version) +
                '&timeout=20';

            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json'
                },
                cache: 'no-store',
                signal: controller.signal
            });

            if (response.status === 401 || response.status === 403) {
                setPollingStatus('● Session expired', 'bg-danger-subtle text-danger border');
                return;
            }

            if (!response.ok) {
                throw new Error('Poll HTTP ' + response.status);
            }

            const payload = await response.json();
            const data = (payload && payload.data) ? payload.data : {};
            const remoteVersion = String(
                data.data_version ?? data.current_version ?? data.version ?? ''
            );

            const hasChanged =
                data.changed === true ||
                (remoteVersion !== '' && remoteVersion !== state.version);

            if (hasChanged) {
                if (remoteVersion !== '') {
                    updateVersionBadge(remoteVersion);
                }
                setPollingStatus('● Synced (v' + state.version + ')', 'bg-primary-subtle text-primary border border-primary-subtle');
                await fetchStudents({ silent: true });
            }

            scheduleNextPoll(150);
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            setPollingStatus('● Reconnecting...', 'bg-warning-subtle text-dark border border-warning-subtle');
            scheduleNextPoll(3000);
        }
    }

    function stopLongPolling() {
        state.isUnloading = true;
        clearTimeout(state.pollTimerId);
        if (state.pollAbortController) {
            state.pollAbortController.abort();
        }
    }

    // Initialize
    syncClassOptionsWithMajor();
    bindModalPopulation();

    if (dom.filterMajor) {
        dom.filterMajor.addEventListener('change', syncClassOptionsWithMajor);
    }

    if (state.method === 'ajax' || state.method === 'polling') {
        bindAjaxAndPollingHandlers();
    }

    if (state.method === 'polling') {
        window.addEventListener('beforeunload', stopLongPolling);
        runLongPollCycle();
    }
})();