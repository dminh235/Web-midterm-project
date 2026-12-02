<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/student_service.php';
require_once __DIR__ . '/../services/grade_service.php';
requireAdmin();
$student = null;
$grades = [];
try {
    $id = studentId($_GET['student_id'] ?? null);
    [$student, $grades] = studentSnapshot(db(), function () use ($id) {
        $pdo = db();
        $student = getStudent($pdo, $id);
        return [$student, $student === null ? [] : getStudentGrades($pdo, $id)];
    });
    if (!$student) http_response_code(404);
} catch (DomainException $error) {
    http_response_code(400);
}
$pageTitle = 'Student Details';
$activePage = 'students';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/sidebar.php';
?>
<a class="btn btn-outline-secondary btn-sm mb-3" href="<?= e(url('/students/index.php')) ?>">Back to Students</a>
<?php if (!$student): ?>
<div class="alert alert-warning">Student not found or invalid student ID.</div>
<?php else: ?>
<div class="card shadow-sm mb-3"><div class="card-body">
    <h2 class="h5"><?= e($student['full_name']) ?></h2>
    <dl class="row mb-0">
        <?php foreach (['student_id'=>'Student ID','email'=>'Email','class_name'=>'Class','major_name'=>'Major'] as $key => $label): ?>
        <dt class="col-sm-3"><?= e($label) ?></dt><dd class="col-sm-9 text-break"><?= e($student[$key]) ?></dd>
        <?php endforeach; ?>
    </dl>
</div></div>
<div class="card shadow-sm"><div class="card-header bg-white fw-semibold">Subject Grades</div><div class="table-responsive">
<table class="table align-middle mb-0"><thead class="table-light"><tr><th>Code</th><th>Subject</th><th>Score</th><th>Status</th></tr></thead><tbody>
<?php foreach ($grades as $grade): ?>
<tr><td><?= e($grade['subject_code']) ?></td><td><?= e($grade['subject_name']) ?></td><td><?= e(number_format($grade['score'], 2)) ?></td><td><span class="badge <?= $grade['status'] === 'Passed' ? 'badge-passed' : 'badge-failed' ?>"><?= e($grade['status']) ?></span></td></tr>
<?php endforeach; ?>
<?php if (!$grades): ?><tr><td colspan="4" class="text-muted">No grades recorded.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php endif; require __DIR__ . '/../includes/footer.php'; ?>
