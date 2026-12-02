(function () {
    'use strict';

    const config = window.DASHBOARD_PAGE_CONFIG || null;
    if (!config) {
        return;
    }

    const state = {
        method: config.method || 'reload',
        dashboardApiUrl: config.dashboardApiUrl || '/EduSync-AJAX/api/dashboard.php',
        pollApiUrl: config.pollApiUrl || '/EduSync-AJAX/api/poll.php',
        version: String(config.initialVersion ?? '0'),
        pollAbortController: null,
        pollTimerId: null,
        isUnloading: false
    };

    const dom = {
        alertBox: document.getElementById('dashboard-alert'),
        versionBadge: document.getElementById('dashboard-version-badge'),
        pollingBadge: document.getElementById('dashboard-polling-badge'),
        btnRefresh: document.getElementById('btn-refresh-dashboard'),
        kpiStudents: document.getElementById('kpi-total-students'),
        kpiClasses: document.getElementById('kpi-total-classes'),
        kpiMajors: document.getElementById('kpi-total-majors'),
        kpiGrades: document.getElementById('kpi-total-grades'),
        kpiAvgGpa: document.getElementById('kpi-avg-gpa'),
        kpiPassRate: document.getElementById('kpi-pass-rate'),
        majorsTbody: document.getElementById('dashboard-majors-tbody'),
        distBody: document.getElementById('dashboard-distribution-body'),
        topTbody: document.getElementById('dashboard-top-tbody'),
        recentTbody: document.getElementById('dashboard-recent-tbody')
    };

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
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

    function renderDashboard(data) {
        const kpis = data.kpis || {};
        if (dom.kpiStudents) dom.kpiStudents.textContent = Number(kpis.total_students || 0).toLocaleString();
        if (dom.kpiClasses) dom.kpiClasses.textContent = String(kpis.total_classes || 0);
        if (dom.kpiMajors) dom.kpiMajors.textContent = Number(kpis.total_majors || 0).toLocaleString();
        if (dom.kpiGrades) dom.kpiGrades.textContent = Number(kpis.total_grades || 0).toLocaleString();
        if (dom.kpiAvgGpa) {
            dom.kpiAvgGpa.textContent = (kpis.avg_gpa !== null && kpis.avg_gpa !== undefined)
                ? Number(kpis.avg_gpa).toFixed(2)
                : 'N/A';
        }
        if (dom.kpiPassRate) {
            dom.kpiPassRate.textContent = (kpis.pass_rate !== null && kpis.pass_rate !== undefined)
                ? Number(kpis.pass_rate).toFixed(1) + '%'
                : 'N/A';
        }

        if (dom.majorsTbody) {
            const majors = Array.isArray(data.majors) ? data.majors : [];
            if (majors.length === 0) {
                dom.majorsTbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">No major records found.</td></tr>';
            } else {
                dom.majorsTbody.innerHTML = majors.map(function (m) {
                    const gpaText = (m.avg_gpa !== null && m.avg_gpa !== undefined) ? Number(m.avg_gpa).toFixed(2) : 'N/A';
                    const passHtml = (m.pass_rate !== null && m.pass_rate !== undefined)
                        ? '<span class="badge rounded-pill ' + (Number(m.pass_rate) >= 50 ? 'badge-passed' : 'badge-failed') + '">' + Number(m.pass_rate).toFixed(1) + '%</span>'
                        : '<span class="text-muted small">N/A</span>';
                    return (
                        '<tr>' +
                            '<td><span class="fw-semibold">' + escapeHtml(m.major_code) + '</span> <span class="text-muted small">' + escapeHtml(m.major_name) + '</span></td>' +
                            '<td class="text-center">' + escapeHtml(m.class_count) + '</td>' +
                            '<td class="text-end fw-semibold">' + Number(m.student_count || 0).toLocaleString() + '</td>' +
                            '<td class="text-end">' + gpaText + '</td>' +
                            '<td class="text-end">' + passHtml + '</td>' +
                        '</tr>'
                    );
                }).join('');
            }
        }

        if (dom.distBody) {
            const dist = data.distribution || {};
            const total = Number(dist.total || 0);
            if (total === 0) {
                dom.distBody.innerHTML = '<p class="text-muted small mb-0">No grade records available yet.</p>';
            } else {
                const bands = [
                    { label: 'Excellent (8.0 – 10.0)', count: Number(dist.excellent || 0), color: 'bg-success' },
                    { label: 'Good (6.5 – 7.9)', count: Number(dist.good || 0), color: 'bg-primary' },
                    { label: 'Average (5.0 – 6.4)', count: Number(dist.average_band || 0), color: 'bg-warning' },
                    { label: 'Failed (< 5.0)', count: Number(dist.failed || 0), color: 'bg-danger' }
                ];
                dom.distBody.innerHTML = bands.map(function (b) {
                    const pct = ((b.count / total) * 100).toFixed(1);
                    return (
                        '<div class="mb-3">' +
                            '<div class="d-flex justify-content-between small mb-1">' +
                                '<span class="fw-semibold">' + escapeHtml(b.label) + '</span>' +
                                '<span class="text-muted">' + b.count.toLocaleString() + ' (' + pct + '%)</span>' +
                            '</div>' +
                            '<div class="progress" style="height: 8px;">' +
                                '<div class="progress-bar ' + b.color + '" style="width: ' + pct + '%;"></div>' +
                            '</div>' +
                        '</div>'
                    );
                }).join('');
            }
        }

        if (dom.topTbody) {
            const top = Array.isArray(data.top_students) ? data.top_students : [];
            dom.topTbody.innerHTML = top.length === 0
                ? '<tr><td colspan="4" class="text-center text-muted py-3">No graded students available.</td></tr>'
                : top.map(function (st) {
                    const gpa = Number(st.gpa || 0);
                    return (
                        '<tr>' +
                            '<td class="fw-semibold">' + escapeHtml(st.student_id) + '</td>' +
                            '<td>' + escapeHtml(st.full_name) + '</td>' +
                            '<td><span class="badge bg-light text-dark border">' + escapeHtml(st.class_code) + '</span></td>' +
                            '<td class="text-end"><span class="badge rounded-pill ' + (gpa >= 5.0 ? 'badge-passed' : 'badge-failed') + '">' + gpa.toFixed(2) + '</span></td>' +
                        '</tr>'
                    );
                }).join('');
        }

        if (dom.recentTbody) {
            const recent = Array.isArray(data.recent_students) ? data.recent_students : [];
            dom.recentTbody.innerHTML = recent.length === 0
                ? '<tr><td colspan="4" class="text-center text-muted py-3">No student records found.</td></tr>'
                : recent.map(function (st) {
                    return (
                        '<tr>' +
                            '<td class="fw-semibold">' + escapeHtml(st.student_id) + '</td>' +
                            '<td>' + escapeHtml(st.full_name) + '</td>' +
                            '<td><span class="badge bg-light text-dark border">' + escapeHtml(st.class_code) + '</span></td>' +
                            '<td class="text-muted small text-nowrap">' + escapeHtml(st.created_at) + '</td>' +
                        '</tr>'
                    );
                }).join('');
        }
    }

    async function fetchDashboard() {
        try {
            const response = await fetch(state.dashboardApiUrl, {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });
            const payload = await response.json();
            if (!response.ok || !payload || payload.success !== true) {
                throw new Error((payload && payload.message) || 'Failed to load dashboard.');
            }
            const data = payload.data || {};
            renderDashboard(data);
            updateVersionBadge(data.data_version);
        } catch (err) {
            if (dom.alertBox) {
                dom.alertBox.innerHTML =
                    '<div class="alert alert-danger alert-dismissible fade show" role="alert">' +
                        escapeHtml(err.message || 'Unable to refresh dashboard.') +
                        '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>' +
                    '</div>';
            }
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
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
                signal: controller.signal
            });

            if (!response.ok) {
                throw new Error('Poll HTTP ' + response.status);
            }

            const payload = await response.json();
            const data = (payload && payload.data) ? payload.data : {};
            const remoteVersion = String(data.data_version ?? data.current_version ?? data.version ?? '');

            if (data.changed === true || (remoteVersion !== '' && remoteVersion !== state.version)) {
                if (remoteVersion !== '') {
                    updateVersionBadge(remoteVersion);
                }
                setPollingStatus('● Synced (v' + state.version + ')', 'bg-primary-subtle text-primary border border-primary-subtle');
                await fetchDashboard();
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

    if (dom.btnRefresh && (state.method === 'ajax' || state.method === 'polling')) {
        dom.btnRefresh.addEventListener('click', fetchDashboard);
    }

    if (state.method === 'polling') {
        window.addEventListener('beforeunload', function () {
            state.isUnloading = true;
            clearTimeout(state.pollTimerId);
            if (state.pollAbortController) {
                state.pollAbortController.abort();
            }
        });
        runLongPollCycle();
    }
})();