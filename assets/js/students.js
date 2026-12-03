(function () {
    'use strict';

    const config = window.STUDENTS_PAGE_CONFIG || null;
    if (!config) {
        return;
    }

    const app = window.EduSync;
    const state = {
        method: config.method || 'ajax',
        pageUrl: config.pageUrl,
        detailUrl: config.detailUrl,
        version: String(config.initialVersion ?? '0'),
        filters: Object.assign(
            {
                search: '',
                major_id: '',
                class_id: '',
                sort: 'student_id',
                order: 'asc',
                page: 1,
                page_size: 20
            },
            config.filters || {}
        )
    };

    const dom = {
        alertBox: document.getElementById('students-alert'),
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

    function updateVersion(newVersion) {
        if (newVersion !== undefined && newVersion !== null && newVersion !== '') {
            state.version = String(newVersion);
        }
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
        if (Number(filtersObj.page_size) && Number(filtersObj.page_size) !== 20) {
            params.set('page_size', String(filtersObj.page_size));
        }
        return params;
    }

    function syncBrowserUrl() {
        if (!window.history || !window.history.replaceState) {
            return;
        }
        const params = buildQueryParams(state.filters, true);
        window.history.replaceState(null, '', state.pageUrl + '?' + params.toString());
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
        state.filters.page_size = dom.filterPageSize ? Number(dom.filterPageSize.value) || 20 : 20;
    }

    function writeFiltersToForm() {
        if (dom.filterSearch) dom.filterSearch.value = state.filters.search || '';
        if (dom.filterMajor) dom.filterMajor.value = state.filters.major_id ? String(state.filters.major_id) : '';
        syncClassOptionsWithMajor();
        if (dom.filterClass) dom.filterClass.value = state.filters.class_id ? String(state.filters.class_id) : '';
        if (dom.filterSort) dom.filterSort.value = state.filters.sort || 'student_id';
        if (dom.filterOrder) dom.filterOrder.value = state.filters.order || 'asc';
        if (dom.filterPageSize) dom.filterPageSize.value = String(state.filters.page_size || 20);
    }

    function renderStudentsRows(items) {
        if (!dom.tbody) {
            return;
        }
        if (!Array.isArray(items) || items.length === 0) {
            dom.tbody.innerHTML =
                '<tr>' +
                    '<td colspan="6" class="text-center text-muted py-4">' +
                        'No students matched the current search and filter criteria.' +
                    '</td>' +
                '</tr>';
            return;
        }

        const html = items.map(function (student) {
            return (
                '<tr data-student-id="' + escapeHtml(student.student_id) + '">' +
                    '<td class="fw-semibold text-nowrap">' + escapeHtml(student.student_id) + '</td>' +
                    '<td>' + escapeHtml(student.full_name) + '</td>' +
                    '<td class="text-muted small">' + escapeHtml(student.email) + '</td>' +
                    '<td class="text-nowrap"><span class="badge bg-light text-dark border">' + escapeHtml(student.class_code) + '</span></td>' +
                    '<td class="small">' + escapeHtml(student.major_code + ' - ' + student.major_name) + '</td>' +
                    '<td class="text-end">' +
                        '<a class="btn btn-outline-secondary btn-sm me-1 mb-1" href="' + escapeHtml(state.detailUrl + '?student_id=' + encodeURIComponent(student.student_id)) + '">Details</a>' +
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
        const pageSize = Number(pagination.page_size) || 20;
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
        itemsHtml += '<li class="page-item' + prevDisabled + '"><a class="page-link" href="#" data-page="1">First</a></li>';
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

        itemsHtml += '<li class="page-item' + nextDisabled + '"><a class="page-link" href="#" data-page="' + totalPages + '">Last</a></li>';
        dom.pagination.innerHTML = '<ul class="pagination pagination-sm mb-0">' + itemsHtml + '</ul>';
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

    // The shared poller owns timeout/retry; the page owns its current snapshot.
    let snapshot = { ...state.filters };
    let controller = null;
    let poller = null;
    let operation = 0;
    let busy = false;
    let leaving = false;

    function setStatus(text, status) {
        app.setConnectionStatus(text, status);
    }

    function readQuery(page = 1) {
        readFiltersFromForm();
        const query = { ...state.filters, page };
        state.filters = { ...snapshot };
        return query;
    }

    function populateSelect(select, items, key, text, placeholder, value, withMajor = false) {
        if (!select) return;
        const first = new Option(placeholder, '');
        select.replaceChildren(first);
        for (const row of items) {
            const option = new Option(text(row), String(row[key]));
            if (withMajor) option.dataset.majorId = String(row.major_id);
            select.add(option);
        }
        select.value = String(value ?? '');
        if (select.value === '') select.selectedIndex = 0;
    }

    function refreshOptions(options, query) {
        const majorValue = query.major_id;
        const classValue = query.class_id;
        populateSelect(dom.filterMajor, options.majors, 'major_id', r => r.major_code + ' - ' + r.major_name, 'All Majors', majorValue);
        populateSelect(dom.filterClass, options.classes, 'class_id', r => r.class_code + ' (' + r.major_code + ')', 'All Classes', classValue, true);
        for (const id of ['create-class-id', 'edit-class-id']) {
            const select = document.getElementById(id);
            populateSelect(select, options.classes, 'class_id', r => r.class_code + ' - ' + r.class_name + ' (' + r.major_code + ')', '-- Select Class --', select?.value);
        }
    }

    async function refreshStudents(query, pollSignal = null) {
        controller?.abort();
        const request = new AbortController();
        controller = request;
        const abort = () => request.abort();
        if (pollSignal?.aborted) abort();
        pollSignal?.addEventListener('abort', abort, { once: true });
        const active = () => controller === request && !request.signal.aborted && !leaving;
        if (!pollSignal) setStatus('Updating', 'waiting');
        dom.tbody?.classList.add('opacity-50');
        try {
            let next = { ...query };
            const load = async () => {
                const params = buildQueryParams(next, false);
                params.set('include_options', '1');
                return app.api('/api/students.php?' + params, { signal: request.signal });
            };
            let payload = await load();
            if (!active()) return false;
            // A deleted catalog option must not leave an impossible filter selected.
            const valid = (items, key, value) => !value || items.some(item => String(item[key]) === String(value));
            if (payload.version !== state.version) {
                let changed = false;
                if (!valid(payload.options.majors, 'major_id', next.major_id)) { next.major_id = ''; changed = true; }
                if (!valid(payload.options.classes, 'class_id', next.class_id)) { next.class_id = ''; changed = true; }
                if (next.major_id && next.class_id && !payload.options.classes.some(c => String(c.class_id) === String(next.class_id) && String(c.major_id) === String(next.major_id))) {
                    next.class_id = ''; changed = true;
                }
                if (changed) { next.page = 1; payload = await load(); }
            }
            if (!active()) return false;
            if (!Array.isArray(payload.data) || !payload.pagination || !payload.options) throw new Error('Invalid student snapshot.');
            refreshOptions(payload.options, next);
            state.filters = next;
            renderStudentsRows(payload.data);
            renderPagination(payload.pagination);
            snapshot = { ...state.filters };
            writeFiltersToForm();
            updateVersion(payload.version);
            syncBrowserUrl();
            if (!pollSignal) setStatus('Updated', 'success');
            return true;
        } catch (error) {
            if (!active() || error.name === 'AbortError') return false;
            state.filters = { ...snapshot };
            if (!pollSignal) writeFiltersToForm();
            if (error.status === 401) leaving = true;
            if (pollSignal) throw error;
            if (!leaving) {
                showAlert('danger', error.message);
                setStatus('Connection error', 'error');
            }
            return false;
        } finally {
            pollSignal?.removeEventListener('abort', abort);
            if (controller === request) {
                controller = null;
                dom.tbody?.classList.remove('opacity-50');
            }
        }
    }

    function cancelPending() {
        operation++;
        liveSearch.cancel();
        poller?.stop();
        controller?.abort();
        controller = null;
        dom.tbody?.classList.remove('opacity-50');
    }
    function resumePolling() {
        if (!busy && !leaving) poller?.start();
    }
    async function userRefresh(query) {
        if (busy || leaving) return;
        cancelPending();
        const token = operation;
        try { await refreshStudents(query); }
        finally { if (token === operation) resumePolling(); }
    }
    const liveSearch = app.debounce(() => userRefresh(readQuery(1)), 300);

    function setBusy(value) {
        busy = value;
        for (const form of [dom.filterForm, dom.createForm, dom.editForm, dom.deleteForm]) {
            form?.querySelectorAll('input, select, button[type="submit"]').forEach(el => el.disabled = value);
        }
        for (const el of [document.getElementById('refresh-data')]) {
            if (el) el.disabled = value;
        }
    }

    bindModalPopulation();
    const refreshButton = document.getElementById('refresh-data');
    if (state.method === 'reload') {
        refreshButton?.addEventListener('click', () => location.reload());
        dom.filterMajor?.addEventListener('change', syncClassOptionsWithMajor);
        syncClassOptionsWithMajor();
        return;
    }
    // Keep an explicit mode in the URL, so common.js and the SSR mode agree.
    syncBrowserUrl();
    dom.filterForm?.addEventListener('submit', event => {
        event.preventDefault();
        userRefresh(readQuery(1));
    });
    dom.filterSearch?.addEventListener('input', () => {
        if (busy || leaving) return;
        cancelPending();
        liveSearch();
    });
    for (const element of [dom.filterMajor, dom.filterClass, dom.filterSort, dom.filterOrder, dom.filterPageSize]) {
        element?.addEventListener('change', () => {
            if (element === dom.filterMajor) syncClassOptionsWithMajor();
            userRefresh(readQuery(1));
        });
    }
    dom.btnResetFilters?.addEventListener('click', event => {
        event.preventDefault();
        userRefresh({ search: '', major_id: '', class_id: '', sort: 'student_id', order: 'asc', page: 1, page_size: 20 });
    });
    for (const button of [refreshButton]) {
        button?.addEventListener('click', () => userRefresh({ ...snapshot }));
    }
    dom.pagination?.addEventListener('click', event => {
        const link = event.target.closest('[data-page]');
        if (!link) return;
        event.preventDefault();
        if (link.closest('.disabled, .active')) return;
        const page = Number(link.dataset.page);
        if (Number.isInteger(page) && page >= 1) userRefresh({ ...snapshot, page });
    });
    for (const [form, modal, action] of [[dom.createForm, null, 'create'], [dom.editForm, dom.editModalEl, 'update'], [dom.deleteForm, dom.deleteModalEl, 'delete']]) {
        form?.addEventListener('submit', event => {
            event.preventDefault();
            if (busy || leaving) return;
            form.querySelector('.student-mutation-error')?.remove();
            const input = new FormData(form);
            const body = { action, student_id: String(input.get('student_id') ?? '') };
            if (action !== 'delete') {
                body.full_name = String(input.get('full_name') ?? '');
                body.email = String(input.get('email') ?? '');
                body.class_id = Number(input.get('class_id'));
            }
            cancelPending();
            setBusy(true);
            app.trackMutation((async () => {
                try {
                    const result = await app.api('/api/students.php', { method: 'POST', body });
                    hideBootstrapModal(modal);
                    if (action === 'create') form.reset();
                    if (leaving) return;
                    const ok = await refreshStudents({ ...snapshot });
                    showAlert(ok ? 'success' : 'warning', result.message + (ok ? '' : ' Refresh the list.'));
                } catch (error) {
                    if (error.status === 401) leaving = true;
                    if (!leaving) {
                        showAlert('danger', error.message);
                        const errorBox = document.createElement('div');
                        errorBox.className = 'alert alert-danger student-mutation-error';
                        errorBox.textContent = error.message;
                        (form.querySelector('.modal-body') || form).prepend(errorBox);
                    }
                } finally {
                    setBusy(false);
                    resumePolling();
                }
            })());
        });
    }
    app.registerBeforeModeSwitch(() => { leaving = true; cancelPending(); });
    window.addEventListener('pagehide', () => { leaving = true; cancelPending(); });
    window.addEventListener('pageshow', event => {
        if (event.persisted) { leaving = false; resumePolling(); }
    });
    syncClassOptionsWithMajor();
    if (state.method === 'polling') {
        poller = app.createPoller({
            getVersion: () => state.version,
            refresh: async signal => {
                const ok = await refreshStudents({ ...snapshot }, signal);
                if (!ok && !signal.aborted) throw new Error('Unable to refresh students.');
            },
            onStatus: setStatus
        });
        resumePolling();
    }
})();
