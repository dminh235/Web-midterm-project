<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/version_service.php';
require_once __DIR__ . '/../services/dashboard_service.php';

requireAdmin(false);

$pdo = db();

$allowedModes = ['reload', 'ajax', 'polling'];
$rawMethod = (string) ($_GET['method'] ?? 'reload');
$method = in_array($rawMethod, $allowedModes, true) ? $rawMethod : 'reload';

$summary = getDashboardSummary($pdo);
$kpis = $summary['kpis'];
$dist = $summary['distribution'];
$majors = $summary['majors'];
$topStudents = $summary['top_students'];
$recentStudents = $summary['recent_students'];
$dataVersion = (string) currentVersion($pdo);

$modeLabels = [
    'reload'  => 'Full-Page Reload',
    'ajax'    => 'AJAX Fetch',
    'polling' => 'Long Polling',
];

$clientConfig = [
    'method'          => $method,
    'dashboardApiUrl' => url('/api/dashboard.php'),
    'pollApiUrl'      => url('/api/poll.php'),
    'initialVersion'  => $dataVersion,
];

$pageTitle = 'Dashboard';
$activePage = 'dashboard';

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/mode_switch.php';
?>

<div id="dashboard-alert"></div>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <h2 class="h5 mb-0 fw-bold text-dark">Academic Overview</h2>
        <span class="badge bg-light text-dark border"><?= e($modeLabels[$method]) ?></span>
        <span id="dashboard-version-badge" class="badge bg-secondary-subtle text-secondary border">
            v<?= e($dataVersion) ?>
        </span>
        <?php if ($method === 'polling'): ?>
            <span id="dashboard-polling-badge" class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">
                ● Connecting...
            </span>
        <?php endif; ?>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?php if ($method === 'reload'): ?>
            <a href="<?= e(url('/dashboard/index.php?method=reload')) ?>" class="btn btn-outline-secondary btn-sm">
                Reload Page
            </a>
        <?php else: ?>
            <button type="button" id="btn-refresh-dashboard" class="btn btn-outline-secondary btn-sm">
                Refresh Stats
            </button>
        <?php endif; ?>
        <a href="<?= e(url('/students/index.php?method=' . urlencode($method))) ?>" class="btn btn-edu-primary btn-sm">
            Manage Students
        </a>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3">
        <div class="card border shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Total Students</div>
                <div id="kpi-total-students" class="fs-3 fw-bold text-dark mt-1">
                    <?= e(number_format($kpis['total_students'])) ?>
                </div>
                <div class="small text-muted mt-1">
                    Across <span id="kpi-total-classes"><?= e((string) $kpis['total_classes']) ?></span> classes
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-xl-3">
        <div class="card border shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Academic Majors</div>
                <div id="kpi-total-majors" class="fs-3 fw-bold text-dark mt-1">
                    <?= e(number_format($kpis['total_majors'])) ?>
                </div>
                <div class="small text-muted mt-1">
                    <span id="kpi-total-grades"><?= e(number_format($kpis['total_grades'])) ?></span> recorded grades
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-xl-3">
        <div class="card border shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Average GPA</div>
                <div id="kpi-avg-gpa" class="fs-3 fw-bold text-primary mt-1">
                    <?= $kpis['avg_gpa'] !== null ? e(number_format($kpis['avg_gpa'], 2)) : 'N/A' ?>
                </div>
                <div class="small text-muted mt-1">Scale 0.00 – 10.00</div>
            </div>
        </div>
    </div>

    <div class="col-6 col-xl-3">
        <div class="card border shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Pass Rate (&ge; 5.0)</div>
                <div id="kpi-pass-rate" class="fs-3 fw-bold text-success mt-1">
                    <?= $kpis['pass_rate'] !== null ? e(number_format($kpis['pass_rate'], 1) . '%') : 'N/A' ?>
                </div>
                <div class="small text-muted mt-1">Subject passing threshold</div>
            </div>
        </div>
    </div>
</div>

<!-- Major Breakdown & Score Distribution -->
<div class="row g-3 mb-3">
    <div class="col-12 col-lg-7">
        <div class="card border shadow-sm h-100">
            <div class="card-header bg-white py-2 px-3">
                <h3 class="h6 mb-0 fw-bold">Performance by Major</h3>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Major</th>
                            <th class="text-center">Classes</th>
                            <th class="text-end">Students</th>
                            <th class="text-end">Avg GPA</th>
                            <th class="text-end">Pass Rate</th>
                        </tr>
                    </thead>
                    <tbody id="dashboard-majors-tbody">
                        <?php if (empty($majors)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-3">No major records found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($majors as $m): ?>
                                <tr>
                                    <td>
                                        <span class="fw-semibold"><?= e($m['major_code']) ?></span>
                                        <span class="text-muted small d-block d-sm-inline ms-sm-1"><?= e($m['major_name']) ?></span>
                                    </td>
                                    <td class="text-center"><?= e((string) $m['class_count']) ?></td>
                                    <td class="text-end fw-semibold"><?= e(number_format($m['student_count'])) ?></td>
                                    <td class="text-end">
                                        <?= $m['avg_gpa'] !== null ? e(number_format($m['avg_gpa'], 2)) : 'N/A' ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($m['pass_rate'] !== null): ?>
                                            <span class="badge rounded-pill <?= $m['pass_rate'] >= 50 ? 'badge-passed' : 'badge-failed' ?>">
                                                <?= e(number_format($m['pass_rate'], 1)) ?>%
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted small">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card border shadow-sm h-100">
            <div class="card-header bg-white py-2 px-3">
                <h3 class="h6 mb-0 fw-bold">Grade Score Distribution</h3>
            </div>
            <div id="dashboard-distribution-body" class="card-body">
                <?php
                $totalDist = max(1, $dist['total']);
                $bands = [
                    ['label' => 'Excellent (8.0 – 10.0)', 'count' => $dist['excellent'],    'color' => 'bg-success'],
                    ['label' => 'Good (6.5 – 7.9)',       'count' => $dist['good'],         'color' => 'bg-primary'],
                    ['label' => 'Average (5.0 – 6.4)',    'count' => $dist['average_band'], 'color' => 'bg-warning'],
                    ['label' => 'Failed (< 5.0)',         'count' => $dist['failed'],       'color' => 'bg-danger'],
                ];
                ?>
                <?php if ($dist['total'] === 0): ?>
                    <p class="text-muted small mb-0">No grade records available yet.</p>
                <?php else: ?>
                    <?php foreach ($bands as $band): ?>
                        <?php $pct = round(($band['count'] / $totalDist) * 100, 1); ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="fw-semibold"><?= e($band['label']) ?></span>
                                <span class="text-muted"><?= e(number_format($band['count'])) ?> (<?= e((string) $pct) ?>%)</span>
                            </div>
                            <div class="progress" style="height: 8px;">
                                <div class="progress-bar <?= e($band['color']) ?>"
                                     role="progressbar"
                                     style="width: <?= e((string) $pct) ?>%;"
                                     aria-valuenow="<?= e((string) $pct) ?>"
                                     aria-valuemin="0"
                                     aria-valuemax="100"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Top Students & Recent Additions -->
<div class="row g-3">
    <div class="col-12 col-lg-6">
        <div class="card border shadow-sm h-100">
            <div class="card-header bg-white py-2 px-3">
                <h3 class="h6 mb-0 fw-bold">Top 5 Students by GPA</h3>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Student ID</th>
                            <th>Full Name</th>
                            <th>Class</th>
                            <th class="text-end">GPA</th>
                        </tr>
                    </thead>
                    <tbody id="dashboard-top-tbody">
                        <?php if (empty($topStudents)): ?>
                            <tr>
                                <td colspan="4" class="text-center text-muted py-3">No graded students available.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($topStudents as $st): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($st['student_id']) ?></td>
                                    <td><?= e($st['full_name']) ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= e($st['class_code']) ?></span></td>
                                    <td class="text-end">
                                        <span class="badge rounded-pill <?= ($st['gpa'] ?? 0) >= 5.0 ? 'badge-passed' : 'badge-failed' ?>">
                                            <?= e(number_format((float) $st['gpa'], 2)) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card border shadow-sm h-100">
            <div class="card-header bg-white py-2 px-3">
                <h3 class="h6 mb-0 fw-bold">Recently Added Students</h3>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Student ID</th>
                            <th>Full Name</th>
                            <th>Class</th>
                            <th>Created At</th>
                        </tr>
                    </thead>
                    <tbody id="dashboard-recent-tbody">
                        <?php if (empty($recentStudents)): ?>
                            <tr>
                                <td colspan="4" class="text-center text-muted py-3">No student records found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentStudents as $st): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($st['student_id']) ?></td>
                                    <td><?= e($st['full_name']) ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= e($st['class_code']) ?></span></td>
                                    <td class="text-muted small text-nowrap"><?= e($st['created_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
window.DASHBOARD_PAGE_CONFIG = <?= json_encode($clientConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
<script src="<?= e(url('/assets/js/dashboard.js')) ?>"></script>