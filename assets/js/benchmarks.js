(function () {
    'use strict';

    const config = window.BENCHMARK_CONFIG || null;
    if (!config) {
        return;
    }

    const dom = {
        pageSize: document.getElementById('bench-page-size'),
        iterations: document.getElementById('bench-iterations'),
        btnRun: document.getElementById('btn-run-benchmark'),
        btnExport: document.getElementById('btn-export-benchmark'),
        statusText: document.getElementById('bench-status-text'),
        progressBar: document.getElementById('bench-progress-bar'),
        summaryTbody: document.getElementById('bench-summary-tbody'),
        visualBars: document.getElementById('bench-visual-bars')
    };

    let lastReport = null;

    function formatBytes(bytes) {
        const num = Number(bytes) || 0;
        if (num < 1024) {
            return num + ' B';
        }
        return (num / 1024).toFixed(2) + ' KB';
    }

    function computeStats(samples) {
        const latencies = samples.map(function (s) { return s.latencyMs; });
        const bytesList = samples.map(function (s) { return s.bytes; });

        const minMs = Math.min.apply(null, latencies);
        const maxMs = Math.max.apply(null, latencies);
        const avgMs = latencies.reduce(function (acc, v) { return acc + v; }, 0) / latencies.length;
        const avgBytes = bytesList.reduce(function (acc, v) { return acc + v; }, 0) / bytesList.length;

        return {
            minMs: minMs,
            avgMs: avgMs,
            maxMs: maxMs,
            avgBytes: avgBytes
        };
    }

    async function measureSingleRequest(url, acceptHeader) {
        const t0 = performance.now();
        const response = await fetch(url, {
            method: 'GET',
            headers: { 'Accept': acceptHeader },
            cache: 'no-store'
        });
        const text = await response.text();
        const t1 = performance.now();

        if (!response.ok) {
            throw new Error('HTTP ' + response.status + ' while benchmarking ' + url);
        }

        const byteSize = new TextEncoder().encode(text).length;
        return {
            latencyMs: t1 - t0,
            bytes: byteSize
        };
    }

    function updateProgress(completed, total, label) {
        const pct = Math.min(100, Math.round((completed / Math.max(1, total)) * 100));
        if (dom.progressBar) {
            dom.progressBar.style.width = pct + '%';
        }
        if (dom.statusText) {
            dom.statusText.textContent = label + ' (' + pct + '%)';
        }
    }

    function renderResults(results) {
        const baselineBytes = results.reload.avgBytes || 1;

        const rows = [
            {
                name: 'Full-Page Reload (HTML Document)',
                badge: 'bg-secondary-subtle text-secondary border',
                stats: results.reload,
                savedPct: 0
            },
            {
                name: 'AJAX Fetch (JSON REST API)',
                badge: 'bg-primary-subtle text-primary border border-primary-subtle',
                stats: results.ajax,
                savedPct: Math.max(0, (1 - results.ajax.avgBytes / baselineBytes) * 100)
            },
            {
                name: 'Long Polling (Version Check + Delta)',
                badge: 'bg-success-subtle text-success border border-success-subtle',
                stats: results.polling,
                savedPct: Math.max(0, (1 - results.polling.avgBytes / baselineBytes) * 100)
            }
        ];

        if (dom.summaryTbody) {
            dom.summaryTbody.innerHTML = rows.map(function (r) {
                return (
                    '<tr>' +
                        '<td><span class="badge ' + r.badge + '">' + r.name + '</span></td>' +
                        '<td class="text-end">' + r.stats.minMs.toFixed(2) + '</td>' +
                        '<td class="text-end fw-bold">' + r.stats.avgMs.toFixed(2) + '</td>' +
                        '<td class="text-end">' + r.stats.maxMs.toFixed(2) + '</td>' +
                        '<td class="text-end">' + formatBytes(r.stats.avgBytes) + '</td>' +
                        '<td class="text-end fw-semibold text-success">' + r.savedPct.toFixed(1) + '%</td>' +
                    '</tr>'
                );
            }).join('');
        }

        if (dom.visualBars) {
            const maxLatency = Math.max(results.reload.avgMs, results.ajax.avgMs, results.polling.avgMs, 1);
            const maxBytes = Math.max(results.reload.avgBytes, results.ajax.avgBytes, results.polling.avgBytes, 1);

            const items = [
                { label: 'Full-Page Reload', ms: results.reload.avgMs, bytes: results.reload.avgBytes, color: 'bg-secondary' },
                { label: 'AJAX Fetch', ms: results.ajax.avgMs, bytes: results.ajax.avgBytes, color: 'bg-primary' },
                { label: 'Long Polling', ms: results.polling.avgMs, bytes: results.polling.avgBytes, color: 'bg-success' }
            ];

            dom.visualBars.innerHTML = items.map(function (item) {
                const latPct = Math.max(4, Math.round((item.ms / maxLatency) * 100));
                const sizePct = Math.max(4, Math.round((item.bytes / maxBytes) * 100));
                return (
                    '<div class="mb-3">' +
                        '<div class="d-flex justify-content-between small fw-semibold mb-1">' +
                            '<span>' + item.label + '</span>' +
                            '<span>' + item.ms.toFixed(2) + ' ms &middot; ' + formatBytes(item.bytes) + '</span>' +
                        '</div>' +
                        '<div class="progress mb-1" style="height: 8px;" title="Average Latency">' +
                            '<div class="progress-bar ' + item.color + '" style="width: ' + latPct + '%;"></div>' +
                        '</div>' +
                        '<div class="progress" style="height: 5px;" title="Payload Size">' +
                            '<div class="progress-bar bg-info" style="width: ' + sizePct + '%;"></div>' +
                        '</div>' +
                    '</div>'
                );
            }).join('');
        }
    }

    async function runBenchmarkSuite() {
        const pageSize = Number(dom.pageSize ? dom.pageSize.value : 10) || 10;
        const iterations = Number(dom.iterations ? dom.iterations.value : 5) || 5;
        const totalSteps = iterations * 3;
        let completed = 0;

        if (dom.btnRun) dom.btnRun.disabled = true;
        if (dom.btnExport) dom.btnExport.disabled = true;

        try {
            const reloadSamples = [];
            const ajaxSamples = [];
            const pollingSamples = [];

            const reloadTarget = config.reloadUrl + '?method=reload&page=1&page_size=' + pageSize;
            const ajaxTarget = config.ajaxApiUrl + '?page=1&page_size=' + pageSize;
            // Use since_version=0 so poll.php returns immediately with version delta metadata
            const pollTarget = config.pollApiUrl + '?since_version=0&version=0&timeout=1';

            for (let i = 0; i < iterations; i++) {
                updateProgress(completed, totalSteps, 'Measuring Full-Page Reload (' + (i + 1) + '/' + iterations + ')');
                reloadSamples.push(await measureSingleRequest(reloadTarget, 'text/html'));
                completed++;
            }

            for (let i = 0; i < iterations; i++) {
                updateProgress(completed, totalSteps, 'Measuring AJAX JSON Fetch (' + (i + 1) + '/' + iterations + ')');
                ajaxSamples.push(await measureSingleRequest(ajaxTarget, 'application/json'));
                completed++;
            }

            for (let i = 0; i < iterations; i++) {
                updateProgress(completed, totalSteps, 'Measuring Long Polling Sync (' + (i + 1) + '/' + iterations + ')');
                pollingSamples.push(await measureSingleRequest(pollTarget, 'application/json'));
                completed++;
            }

            const results = {
                reload: computeStats(reloadSamples),
                ajax: computeStats(ajaxSamples),
                polling: computeStats(pollingSamples)
            };

            lastReport = {
                timestamp: new Date().toISOString(),
                dataset: {
                    total_students: config.totalStudents,
                    total_grades: config.totalGrades,
                    data_version: config.currentVersion
                },
                parameters: {
                    page_size: pageSize,
                    iterations: iterations
                },
                results: results
            };

            renderResults(results);
            updateProgress(totalSteps, totalSteps, 'Benchmark completed');
            if (dom.btnExport) dom.btnExport.disabled = false;
        } catch (err) {
            if (dom.statusText) {
                dom.statusText.textContent = 'Error: ' + (err.message || 'Benchmark failed');
            }
        } finally {
            if (dom.btnRun) dom.btnRun.disabled = false;
        }
    }

    function exportJsonReport() {
        if (!lastReport) {
            return;
        }
        const blob = new Blob([JSON.stringify(lastReport, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'edusync-benchmark-' + (lastReport.dataset.total_students || 0) + 'students.json';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }

    if (dom.btnRun) {
        dom.btnRun.addEventListener('click', runBenchmarkSuite);
    }
    if (dom.btnExport) {
        dom.btnExport.addEventListener('click', exportJsonReport);
    }
})();