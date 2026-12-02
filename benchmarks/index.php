<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/version_service.php';

requireAdmin(false);

$pdo = db();
$totalStudents = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$totalGrades   = (int) $pdo->query('SELECT COUNT(*) FROM grades')->fetchColumn();
$dataVersion   = (string) currentVersion($pdo);

$benchConfig = [
    'reloadUrl'      => url('/students/index.php'),
    'ajaxApiUrl'     => url('/api/students.php'),
    'pollApiUrl'     => url('/api/poll.php'),
    'currentVersion' => $dataVersion,
    'totalStudents'  => $totalStudents,
    'totalGrades'    => $totalGrades,
];

$pageTitle = 'Benchmarks';
$activePage = 'benchmarks';

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 mb-0 fw-bold text-dark">Communication Architecture Benchmarks</h2>
        <small class="text-muted">Empirical comparison of Full-Page Reload, AJAX JSON Fetch, and Long Polling</small>
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-light text-dark border">
            Dataset: <strong><?= e(number_format($totalStudents)) ?></strong> students / <strong><?= e(number_format($totalGrades)) ?></strong> grades
        </span>
        <span class="badge bg-secondary-subtle text-secondary border">v<?= e($dataVersion) ?></span>
    </div>
</div>

<!-- Benchmark Controls -->
<div class="card border shadow-sm mb-3">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-3 col-lg-2">
                <label for="bench-page-size" class="form-label small fw-semibold mb-1">Rows per Request</label>
                <select id="bench-page-size" class="form-select form-select-sm">
                    <option value="10" selected>10 rows</option>
                    <option value="25">25 rows</option>
                    <option value="50">50 rows</option>
                    <option value="100">100 rows</option>
                </select>
            </div>

            <div class="col-6 col-md-3 col-lg-2">
                <label for="bench-iterations" class="form-label small fw-semibold mb-1">Iterations / Mode</label>
                <select id="bench-iterations" class="form-select form-select-sm">
                    <option value="3">3 runs</option>
                    <option value="5" selected>5 runs</option>
                    <option value="10">10 runs</option>
                </select>
            </div>

            <div class="col-12 col-md-6 col-lg-5 d-flex flex-wrap gap-2">
                <button type="button" id="btn-run-benchmark" class="btn btn-edu-primary btn-sm">
                    Run All Benchmarks
                </button>
                <button type="button" id="btn-export-benchmark" class="btn btn-outline-secondary btn-sm" disabled>
                    Export JSON Report
                </button>
            </div>

            <div class="col-12 col-lg-3 text-lg-end">
                <span id="bench-status-text" class="small text-muted">Ready to measure</span>
            </div>
        </div>

        <div class="progress mt-3" style="height: 6px;">
            <div id="bench-progress-bar" class="progress-bar bg-primary" role="progressbar" style="width: 0%;"></div>
        </div>
    </div>
</div>

<!-- Summary Comparison Table -->
<div class="card border shadow-sm mb-3">
    <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
        <h3 class="h6 mb-0 fw-bold">Performance Comparison Summary</h3>
        <small class="text-muted">Lower latency &amp; smaller payload indicate higher efficiency</small>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Communication Mode</th>
                    <th class="text-end">Min RTT (ms)</th>
                    <th class="text-end">Avg RTT (ms)</th>
                    <th class="text-end">Max RTT (ms)</th>
                    <th class="text-end">Avg Payload</th>
                    <th class="text-end">Bandwidth Saved</th>
                </tr>
            </thead>
            <tbody id="bench-summary-tbody">
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">
                        Click <strong>Run All Benchmarks</strong> to measure Full-Page Reload, AJAX Fetch, and Long Polling.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Visual Comparison Bars & CLI Scale Guide -->
<div class="row g-3">
    <div class="col-12 col-lg-7">
        <div class="card border shadow-sm h-100">
            <div class="card-header bg-white py-2 px-3">
                <h3 class="h6 mb-0 fw-bold">Latency &amp; Payload Comparison</h3>
            </div>
            <div id="bench-visual-bars" class="card-body">
                <p class="text-muted small mb-0">Visual bar comparisons will appear after running the benchmark suite.</p>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card border shadow-sm h-100">
            <div class="card-header bg-white py-2 px-3">
                <h3 class="h6 mb-0 fw-bold">Dataset Scale Testing (CLI)</h3>
            </div>
            <div class="card-body small">
                <p class="text-muted mb-2">
                    To evaluate database and network scalability across <strong>100</strong>, <strong>1,000</strong>, and <strong>10,000</strong> students, run the CLI generator in terminal and re-run this benchmark:
                </p>
                <pre class="bg-light border rounded p-2 mb-0"><code>php database/generate_data.php --students=100 --reset
php database/generate_data.php --students=1000 --reset
php database/generate_data.php --students=10000 --reset</code></pre>
            </div>
        </div>
    </div>
</div>

<script>
window.BENCHMARK_CONFIG = <?= json_encode($benchConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
<script src="<?= e(url('/assets/js/benchmarks.js')) ?>"></script>