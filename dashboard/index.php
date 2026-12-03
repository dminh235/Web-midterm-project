<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/dashboard_service.php';
requireAdmin();
$pageTitle = 'Dashboard';
$activePage = 'dashboard';
$error = null;
try {
    $stats = getDashboardStats(db());
} catch (Throwable $error) {
    error_log($error->getMessage());
    http_response_code(500);
}
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/sidebar.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div><h2 class="h4 mb-1">Academic Overview</h2><p class="text-muted mb-0">Student, catalog and grade statistics.</p></div>
    <a href="<?= e(url('/dashboard/index.php')) ?>" class="btn btn-outline-secondary">Refresh Data</a>
</div>
<?php if ($error !== null): ?>
    <div class="alert alert-danger">Unable to load dashboard statistics.</div>
<?php else: ?>
<div class="row g-3 mb-3">
    <?php foreach (['total_students'=>'Total Students', 'total_majors'=>'Total Majors', 'total_classes'=>'Total Classes', 'total_subjects'=>'Total Subjects'] as $key => $label): ?>
        <div class="col-6 col-xl-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted fw-semibold"><?= e($label) ?></div>
                <div class="fs-3 fw-bold text-dark mt-1"><?= e(number_format($stats[$key])) ?></div>
            </div></div>
        </div>
    <?php endforeach; ?>
</div>
<div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">Grade Summary</div>
    <div class="card-body">
        <?php $total = $stats['passed_count'] + $stats['failed_count']; ?>
        <div class="row g-3 mb-3">
            <?php foreach ([['Total Grades', $total, 'text-dark'], ['Passed', $stats['passed_count'], 'text-success'], ['Failed', $stats['failed_count'], 'text-danger']] as [$label, $count, $color]): ?>
                <div class="col-12 col-sm-4"><div class="border rounded p-3 h-100">
                    <div class="text-muted fw-semibold"><?= e($label) ?></div>
                    <div class="fs-3 fw-bold <?= e($color) ?>"><?= e(number_format($count)) ?></div>
                </div></div>
            <?php endforeach; ?>
        </div>
        <?php if ($total > 0): $passed = 100 * $stats['passed_count'] / $total; ?>
            <div class="progress" role="progressbar" aria-label="Passed grades percentage" aria-valuenow="<?= e(number_format($passed, 1, '.', '')) ?>" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar bg-success" style="width: <?= e(number_format($passed, 2, '.', '')) ?>%"></div>
                <div class="progress-bar bg-danger" style="width: <?= e(number_format(100 - $passed, 2, '.', '')) ?>%"></div>
            </div>
            <p class="text-muted small mt-2 mb-0"><?= e(number_format($passed, 1)) ?>% of grade records passed (score ≥ 5).</p>
        <?php else: ?>
            <p class="text-muted mb-0">No grades recorded.</p>
        <?php endif; ?>
    </div>
</div>
<div class="row g-3 mt-1">
    <?php foreach ([['Highest Average Scores', $stats['top_students'], 'text-success'], ['Lowest Average Scores', $stats['bottom_students'], 'text-danger']] as [$heading, $students, $color]): ?>
        <div class="col-12 col-xl-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold <?= e($color) ?>"><?= e($heading) ?> — Top 5</div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light"><tr>
                            <th scope="col">#</th><th scope="col">Student ID</th><th scope="col">Full Name</th><th scope="col">Class</th><th scope="col" class="text-end">Grades</th><th scope="col" class="text-end">Avg. / 10</th>
                        </tr></thead>
                        <tbody>
                        <?php if (!$students): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No students with recorded grades.</td></tr>
                        <?php else: foreach ($students as $i => $student): ?>
                            <tr>
                                <td><?= e((string) ($i + 1)) ?></td>
                                <td><a href="<?= e(url('/students/detail.php') . '?' . http_build_query(['student_id' => $student['student_id']])) ?>"><?= e($student['student_id']) ?></a></td>
                                <td><?= e($student['full_name']) ?></td>
                                <td><?= e($student['class_code']) ?></td>
                                <td class="text-end"><?= e((string) $student['grade_count']) ?></td>
                                <td class="text-end fw-semibold <?= e($color) ?>"><?= e(number_format((float) $student['average_score'], 2, '.', '')) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<p class="text-muted small mt-3 mb-0">Average of all recorded subject scores, equally weighted. Students without grades are excluded. Equal averages are ordered by student ID.</p>
<?php endif; require __DIR__ . '/../includes/footer.php'; ?>
