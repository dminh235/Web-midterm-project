<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/grade_service.php';
require_once __DIR__ . '/../services/catalog_service.php';

requireAdmin();

$flash = $_SESSION['grade_flash'] ?? null;
unset($_SESSION['grade_flash']);

$pageTitle = 'Grade Management';
$activePage = 'grades';

$method = $_GET['method'] ?? 'ajax';

if (!in_array($method, ['reload', 'ajax', 'polling'], true)) {
    $method = 'ajax';
}

$pageScripts = [
    '/assets/js/polling.js',
    '/assets/js/grades.js'
];

$error = null;

try {
    $pdo = db();

    $result = listGrades($pdo, $_GET);

    $majors = listCatalog($pdo, 'majors')['data'];
    $classes = listCatalog($pdo, 'classes')['data'];
    $subjects = listCatalog($pdo, 'subjects')['data'];

} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    $error = $exception->getMessage();

} catch (Throwable $exception) {
    http_response_code(500);
    error_log($exception->getMessage());
    $error = 'Unable to load grades.';
}

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/sidebar.php';
?>

<link rel="stylesheet" href="<?= e(url('/assets/css/grades.css')) ?>">

<?php if ($flash !== null): ?>

    <div class="alert <?= $flash['success']
        ? 'alert-success'
        : 'alert-danger' ?>">

        <?= e($flash['message']) ?>

    </div>

<?php endif; ?>

<?php if ($error !== null): ?>

    <div class="alert alert-danger">
        <?= e($error) ?>
    </div>

    <a href="<?= e(url('/grades/index.php')) ?>"
       class="btn btn-primary">
        Back to Grades
    </a>

<?php else: ?>

<?php
$grades = $result['data'];
$pagination = $result['pagination'];

$page = $pagination['page'];
$totalPages = $pagination['total_pages'];
$pageSize = $pagination['page_size'];

$search = trim($_GET['search'] ?? '');
$majorId = $_GET['major_id'] ?? '';
$classId = $_GET['class_id'] ?? '';
$subjectId = $_GET['subject_id'] ?? '';
$sort = $_GET['sort'] ?? 'student_id';
$order = $_GET['order'] ?? 'asc';

$filters = [
    'search' => $search,
    'major_id' => $majorId,
    'class_id' => $classId,
    'subject_id' => $subjectId,
    'sort' => $sort,
    'order' => $order,
    'page_size' => $pageSize,
    'method' => $method
];

$returnQuery = http_build_query(
    array_merge($filters, ['page' => $page])
);

$saveUrl = url('/grades/save.php') . '?' . $returnQuery;

$deleteUrl = url('/grades/delete.php') . '?' . $returnQuery;

function gradePageUrl(array $filters, int $page): string
{
    $filters['page'] = $page;

    return url('/grades/index.php')
        . '?' . http_build_query($filters);
}
?>

<div class="d-flex justify-content-between
            align-items-center mb-3">

    <div>
        <h2 class="h4 mb-1">Student Grades</h2>
        <p class="text-muted mb-0">
            View and manage student grades.
        </p>
    </div>

</div>

<?php require __DIR__ . '/../includes/mode_switch.php'; ?>

<div id="grades-message"
     class="alert d-none"
     role="status">
</div>


<div class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">
        Add Grade
    </div>

    <div class="card-body">
        <form method="POST"
              id="add-grade-form"
              action="<?= e($saveUrl) ?>">

            <input type="hidden" name="action" value="create">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(csrfToken()) ?>">

            <div class="row g-3 align-items-end">

                <div class="col-md-4">
                    <label for="grade-add-student" class="form-label">Student ID</label>

                    <input type="text"
                           id="grade-add-student"
                           name="student_id"
                           class="form-control"
                           maxlength="20"
                           required>
                </div>

                <div class="col-md-4">
                    <label for="grade-add-subject" class="form-label">Subject</label>

                    <select id="grade-add-subject"
                           name="subject_id"
                            class="form-select"
                            required>

                        <option value="">Select subject</option>

                        <?php foreach ($subjects as $subject): ?>

                            <option value="<?= $subject['subject_id'] ?>">
                                <?= e($subject['subject_name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="col-md-2">
                    <label for="grade-add-score" class="form-label">Score</label>

                    <input type="number"
                           id="grade-add-score"
                           name="score"
                           class="form-control"
                           min="0"
                           max="10"
                           step="0.01"
                           required>
                </div>

                <div class="col-md-2">
                    <button type="submit"
                            class="btn btn-primary w-100">
                        Add Grade
                    </button>
                </div>

            </div>
        </form>
    </div>
</div>


<div class="card shadow-sm mb-3">
    <div class="card-body">

        <form method="GET"
              id="grades-form"
              action="<?= e(url('/grades/index.php')) ?>">

            <input type="hidden" name="method" value="<?= e($method) ?>">
            <input type="hidden" name="page" value="1">

            <div class="row g-3">

                <div class="col-md-6 col-lg-3">
                    <label for="grades-search" class="form-label">
                        Search
                    </label>

                    <input type="text"
                           class="form-control"
                           id="grades-search"
                           name="search"
                           maxlength="120"
                           placeholder="Student ID or name"
                           value="<?= e($search) ?>">
                </div>

                <?php
                $catalogFilters = [
                    ['major_id', 'Major', $majors,
                        'major_name', $majorId],
                    ['class_id', 'Class', $classes,
                        'class_code', $classId],
                    ['subject_id', 'Subject', $subjects,
                        'subject_name', $subjectId]
                ];
                ?>

                <?php foreach ($catalogFilters as $filter): ?>

                    <?php
                    [$key, $label, $items, $nameKey, $selected]
                        = $filter;
                    ?>

                    <div class="col-md-6 col-lg-3">
                        <label for="<?= e($key) ?>"
                               class="form-label">
                            <?= e($label) ?>
                        </label>

                        <select class="form-select"
                                id="<?= e($key) ?>"
                                name="<?= e($key) ?>">

                            <option value="">
                                All <?= e($label === 'Class' ? 'Classes' : $label . 's') ?>
                            </option>

                            <?php foreach ($items as $item): ?>

                                <option
                                    value="<?= e((string) $item[$key]) ?>"
                                    <?= (string) $selected ===
                                        (string) $item[$key]
                                        ? 'selected' : '' ?>>

                                    <?= e($item[$nameKey]) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                <?php endforeach; ?>

                <div class="col-md-4">
                    <label for="sort" class="form-label">
                        Sort by
                    </label>

                    <select class="form-select"
                            id="sort" name="sort">

                        <?php
                        $sortOptions = [
                            'student_id' => 'Student ID',
                            'full_name' => 'Full Name',
                            'major_code' => 'Major',
                            'class_code' => 'Class',
                            'subject_code' => 'Subject',
                            'score' => 'Score'
                        ];
                        ?>

                        <?php foreach ($sortOptions as $key => $label): ?>

                            <option value="<?= e($key) ?>"
                                <?= $sort === $key
                                    ? 'selected' : '' ?>>

                                <?= e($label) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="col-md-4">
                    <label for="order" class="form-label">
                        Order
                    </label>

                    <select class="form-select"
                            id="order" name="order">

                        <option value="asc"
                            <?= $order === 'asc'
                                ? 'selected' : '' ?>>
                            Ascending
                        </option>

                        <option value="desc"
                            <?= $order === 'desc'
                                ? 'selected' : '' ?>>
                            Descending
                        </option>

                    </select>
                </div>

                <div class="col-md-4">
                    <label for="page_size" class="form-label">
                        Rows per page
                    </label>

                    <select class="form-select"
                            id="page_size" name="page_size">

                        <?php foreach ([10, 20, 50, 100] as $size): ?>

                            <option value="<?= $size ?>"
                                <?= $pageSize === $size
                                    ? 'selected' : '' ?>>

                                <?= $size ?>

                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="col-12">
                    <button type="submit"
                            class="btn btn-primary">
                        Search
                    </button>
                    <a id="grades-reset"
                        href="<?= e(url('/grades/index.php?method=' . $method)) ?>"
                        class="btn btn-outline-secondary">
                        Reset
                    </a>
                </div>

            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm"
     id="grades-page"
     data-page="<?= $page ?>"
     data-version="<?= e($result['version']) ?>">

    <div class="card-header bg-white">
        Total records:
        <strong id="total-records">
            <?= $pagination['total_items'] ?>
        </strong>
    </div>

    <div class="table-responsive">

        <table class="table table-hover align-middle mb-0">

            <thead class="table-light">
                <tr>
                    <th scope="col">Student ID</th>
                    <th scope="col">Full Name</th>
                    <th scope="col">Major</th>
                    <th scope="col">Class</th>
                    <th scope="col">Subject</th>
                    <th scope="col">Score</th>
                    <th scope="col">Status</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>

            <tbody id="grades-table-body">

                <?php if (empty($grades)): ?>

                    <tr>
                        <td colspan="8"
                            class="text-center text-muted py-4">
                            No grades found.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($grades as $grade): ?>

                        <tr>
                            <td><?= e($grade['student_id']) ?></td>
                            <td><?= e($grade['full_name']) ?></td>
                            <td><?= e($grade['major_code']) ?></td>
                            <td><?= e($grade['class_code']) ?></td>
                            <td><?= e($grade['subject_name']) ?></td>

                            <td>
                                <?= number_format($grade['score'], 2) ?>
                            </td>

                            <td>
                                <span class="badge
                                    <?= $grade['status'] === 'Passed'
                                        ? 'text-bg-success'
                                        : 'text-bg-danger' ?>">

                                    <?= e($grade['status']) ?>

                                </span>
                            </td>

                            <td>
                                <form method="POST"
                                    class="grade-row-form d-flex gap-2 align-items-center"
                                    action="<?= e($saveUrl) ?>">

                                    <input type="hidden" name="action" value="update">

                                    <input type="hidden"
                                        name="csrf_token"
                                        value="<?= e(csrfToken()) ?>">

                                    <input type="hidden"
                                        name="student_id"
                                        value="<?= e($grade['student_id']) ?>">

                                    <input type="hidden"
                                        name="subject_id"
                                        value="<?= $grade['subject_id'] ?>">

                                    <input type="number"
                                        name="score"
                                        class="form-control form-control-sm"
                                        style="width: 85px"
                                        min="0"
                                        max="10"
                                        step="0.01"
                                        value="<?= number_format($grade['score'], 2, '.', '') ?>"
                                        required>

                                    <button type="submit"
                                            class="btn btn-primary btn-sm">
                                        Update
                                    </button>

                                    <button type="submit"
                                            class="btn btn-outline-danger btn-sm"
                                            formaction="<?= e($deleteUrl) ?>"
                                            formnovalidate
                                            onclick="return confirm('Delete this grade?')">
                                        Delete
                                    </button>

                                </form>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>
        </table>
    </div>

    <div class="card-footer bg-white
                d-flex flex-wrap justify-content-between
                align-items-center gap-2"
         id="grades-pagination">

        <span class="text-muted">
            Page <?= $page ?> of <?= max(1, $totalPages) ?>
        </span>

        <div class="btn-group">

            <?php if ($page > 1): ?>

                <a class="btn btn-outline-primary"
                   href="<?= e(gradePageUrl($filters, $page - 1)) ?>">
                    Previous
                </a>

            <?php else: ?>

                <button class="btn btn-outline-secondary"
                        disabled>
                    Previous
                </button>

            <?php endif; ?>

            <?php if ($page < $totalPages): ?>

                <a class="btn btn-outline-primary"
                   href="<?= e(gradePageUrl($filters, $page + 1)) ?>">
                    Next
                </a>

            <?php else: ?>

                <button class="btn btn-outline-secondary"
                        disabled>
                    Next
                </button>

            <?php endif; ?>

        </div>
    </div>
</div>

<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
