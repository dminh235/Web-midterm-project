<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/version_service.php';
require_once __DIR__ . '/../services/student_service.php';

requireAdmin(false);

$pdo = db();

$allowedModes = ['reload', 'ajax', 'polling'];
$rawMethod = $_GET['method'] ?? 'ajax';
$method = in_array($rawMethod, $allowedModes, true) ? $rawMethod : 'ajax';

require_once __DIR__ . '/page_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Method not allowed');
}

$flash = $_SESSION['students_flash'] ?? null;
unset($_SESSION['students_flash']);

try {
    $result = listStudents($pdo, array_merge($_GET, ['include_options' => '1']));
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    exit(e($error->getMessage()));
}
$options = $result['options'];
$students = $result['data'];
$pagination = $result['pagination'];
$filters = $result['filters'];
$token = csrfToken();
$dataVersion = $result['version'];

$clientConfig = [
    'method'         => $method,
    'detailUrl'      => url('/students/detail.php'),
    'pageUrl'        => url('/students/index.php'),
    'initialVersion' => $dataVersion,
    'filters'        => $filters,
];

$pageTitle = 'Student Management';
$activePage = 'students';
$pageScripts = ['/assets/js/polling.js', '/assets/js/students.js'];
$pageStyles = ['/assets/css/students.css'];

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div><h2 class="h4 mb-1">Student Directory</h2><p class="text-muted mb-0">View and manage student records.</p></div>
</div>
<?php require_once __DIR__ . '/../includes/mode_switch.php'; ?>

<div id="students-alert">
    <?php if (is_array($flash)): ?>
        <div class="alert alert-<?= e($flash['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
            <?= e($flash['message'] ?? '') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">Add Student</div>
    <div class="card-body">
        <form id="create-student-form" method="POST" action="<?= e(str_replace('/students/index.php', '/students/save.php', buildStudentsPageUrl($method, $filters))) ?>">
            <div class="row g-3 align-items-end student-create-fields">
                <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="method" value="<?= e($method) ?>">

                <div class="col-12 col-md-6 col-xl-3">
                    <label for="create-student-id" class="form-label fw-semibold">Student ID <span class="text-danger">*</span></label>
                    <input type="text"
                           id="create-student-id"
                           name="student_id"
                           class="form-control"
                           maxlength="20"
                           pattern="[A-Za-z0-9_\-]{1,20}"
                           placeholder="e.g. SV00101"
                           required>
                </div>

                <div class="col-12 col-md-6 col-xl-3">
                    <label for="create-full-name" class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                    <input type="text"
                           id="create-full-name"
                           name="full_name"
                           class="form-control"
                           maxlength="120"
                           placeholder="e.g. Nguyen Van An"
                           required>
                </div>

                <div class="col-12 col-md-6 col-xl-3">
                    <label for="create-email" class="form-label fw-semibold">Email <span class="text-danger">*</span></label>
                    <input type="email"
                           id="create-email"
                           name="email"
                           class="form-control"
                           maxlength="150"
                           placeholder="e.g. sv00101@example.test"
                           required>
                </div>

                <div class="col-12 col-md-6 col-xl-3">
                    <label for="create-class-id" class="form-label fw-semibold">Class <span class="text-danger">*</span></label>
                    <select id="create-class-id" name="class_id" class="form-select" required>
                        <option value="">-- Select Class --</option>
                        <?php foreach ($options['classes'] as $class): ?>
                            <option value="<?= e((string) $class['class_id']) ?>">
                                <?= e($class['class_code'] . ' - ' . $class['class_name'] . ' (' . $class['major_code'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary">Add Student</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <form id="student-filter-form" method="GET" action="<?= e(url('/students/index.php')) ?>" class="row g-3 align-items-end">
            <input type="hidden" id="filter-method" name="method" value="<?= e($method) ?>">

            <div class="col-12 col-md-4">
                <label for="filter-search" class="form-label">Search</label>
                <input type="text"
                       id="filter-search"
                       name="search"
                       class="form-control"
                       value="<?= e($filters['search']) ?>"
                       maxlength="120" placeholder="Student ID or full name...">
            </div>

            <div class="col-12 col-md-4">
                <label for="filter-major" class="form-label">Major</label>
                <select id="filter-major" name="major_id" class="form-select">
                    <option value="">All Majors</option>
                    <?php foreach ($options['majors'] as $major): ?>
                        <?php $selected = ($filters['major_id'] === (int) $major['major_id']); ?>
                        <option value="<?= e((string) $major['major_id']) ?>" <?= $selected ? 'selected' : '' ?>>
                            <?= e($major['major_code'] . ' - ' . $major['major_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-4">
                <label for="filter-class" class="form-label">Class</label>
                <select id="filter-class" name="class_id" class="form-select">
                    <option value="">All Classes</option>
                    <?php foreach ($options['classes'] as $class): ?>
                        <?php $selected = ($filters['class_id'] === (int) $class['class_id']); ?>
                        <option value="<?= e((string) $class['class_id']) ?>"
                                data-major-id="<?= e((string) $class['major_id']) ?>"
                                <?= $selected ? 'selected' : '' ?>>
                            <?= e($class['class_code'] . ' (' . $class['major_code'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-4">
                <label for="filter-sort" class="form-label">Sort by</label>
                <select id="filter-sort" name="sort" class="form-select">
                    <option value="student_id" <?= $filters['sort'] === 'student_id' ? 'selected' : '' ?>>Student ID</option>
                    <option value="full_name" <?= $filters['sort'] === 'full_name' ? 'selected' : '' ?>>Full Name</option>
                    <option value="class_code" <?= $filters['sort'] === 'class_code' ? 'selected' : '' ?>>Class</option>
                    <option value="major_code" <?= $filters['sort'] === 'major_code' ? 'selected' : '' ?>>Major</option>
                </select>
            </div>

            <div class="col-12 col-md-4">
                <label for="filter-order" class="form-label">Order</label>
                <select id="filter-order" name="order" class="form-select">
                    <option value="asc" <?= $filters['order'] === 'asc' ? 'selected' : '' ?>>Ascending</option>
                    <option value="desc" <?= $filters['order'] === 'desc' ? 'selected' : '' ?>>Descending</option>
                </select>
            </div>

            <div class="col-12 col-md-4">
                <label for="filter-page-size" class="form-label">Rows per page</label>
                <select id="filter-page-size" name="page_size" class="form-select">
                    <?php foreach (STUDENT_ALLOWED_PAGE_SIZES as $sizeOption): ?>
                        <option value="<?= e((string) $sizeOption) ?>" <?= $filters['page_size'] === $sizeOption ? 'selected' : '' ?>>
                            <?= e((string) $sizeOption) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 d-flex flex-wrap align-items-center gap-2">
                <button type="submit" class="btn btn-primary">Search</button>
                <a id="btn-reset-filters" href="<?= e(url('/students/index.php?method=' . urlencode($method))) ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm" id="students-page">
    <div class="card-header bg-white">Student Records</div>
    <div class="table-responsive">
        <table id="students-table" class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col">Student ID</th>
                    <th scope="col">Full Name</th>
                    <th scope="col">Email</th>
                    <th scope="col">Class</th>
                    <th scope="col">Major</th>
                    <th scope="col" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="students-tbody">
                <?php if (empty($students)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">
                            No students matched the current search and filter criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($students as $student): ?>
                        <tr data-student-id="<?= e($student['student_id']) ?>">
                            <td class="fw-semibold text-nowrap"><?= e($student['student_id']) ?></td>
                            <td><?= e($student['full_name']) ?></td>
                            <td class="text-muted small"><?= e($student['email']) ?></td>
                            <td class="text-nowrap">
                                <span class="badge bg-light text-dark border"><?= e($student['class_code']) ?></span>
                            </td>
                            <td class="small"><?= e($student['major_code'] . ' - ' . $student['major_name']) ?></td>
                            <td class="text-end">
                                <a class="btn btn-outline-secondary btn-sm me-1 mb-1" href="<?= e(url('/students/detail.php?student_id=' . rawurlencode($student['student_id']))) ?>">Details</a>
                                <button type="button"
                                        class="btn btn-outline-primary btn-sm btn-edit-student me-1"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editStudentModal"
                                        data-student-id="<?= e($student['student_id']) ?>"
                                        data-full-name="<?= e($student['full_name']) ?>"
                                        data-email="<?= e($student['email']) ?>"
                                        data-class-id="<?= e((string) $student['class_id']) ?>">
                                    Edit
                                </button>
                                <button type="button"
                                        class="btn btn-outline-danger btn-sm btn-delete-student"
                                        data-bs-toggle="modal"
                                        data-bs-target="#deleteStudentModal"
                                        data-student-id="<?= e($student['student_id']) ?>"
                                        data-full-name="<?= e($student['full_name']) ?>">
                                    Delete
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card-footer bg-white py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <?php
        $totalItems = $pagination['total_items'];
        $currentPage = $pagination['page'];
        $pageSize = $pagination['page_size'];
        $totalPages = $pagination['total_pages'];
        $fromItem = ($totalItems === 0) ? 0 : (($currentPage - 1) * $pageSize + 1);
        $toItem = min($totalItems, $currentPage * $pageSize);
        ?>
        <div id="students-summary" class="small text-muted">
            Showing <strong><?= e((string) $fromItem) ?></strong>–<strong><?= e((string) $toItem) ?></strong> of <strong><?= e((string) $totalItems) ?></strong> students
        </div>

        <nav id="students-pagination" aria-label="Students pagination">
            <?php if ($totalPages > 1): ?>
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(buildStudentsPageUrl($method, $filters, ['page' => 1])) ?>" data-page="1">First</a>
                    </li>
                    <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(buildStudentsPageUrl($method, $filters, ['page' => max(1, $currentPage - 1)])) ?>" data-page="<?= e((string) max(1, $currentPage - 1)) ?>">Previous</a>
                    </li>
                    <?php
                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($totalPages, $currentPage + 2);
                    for ($p = $startPage; $p <= $endPage; $p++):
                    ?>
                        <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e(buildStudentsPageUrl($method, $filters, ['page' => $p])) ?>" data-page="<?= e((string) $p) ?>"><?= e((string) $p) ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(buildStudentsPageUrl($method, $filters, ['page' => min($totalPages, $currentPage + 1)])) ?>" data-page="<?= e((string) min($totalPages, $currentPage + 1)) ?>">Next</a>
                    </li>
                    <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(buildStudentsPageUrl($method, $filters, ['page' => $totalPages])) ?>" data-page="<?= e((string) $totalPages) ?>">Last</a>
                    </li>
                </ul>
            <?php endif; ?>
        </nav>
    </div>
</div>

<!-- Edit Student Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1" aria-labelledby="editStudentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form id="edit-student-form" method="POST" action="<?= e(str_replace('/students/index.php', '/students/save.php', buildStudentsPageUrl($method, $filters))) ?>" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="editStudentModalLabel">Edit Student</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="method" value="<?= e($method) ?>">
                <input type="hidden" id="edit-student-id-hidden" name="student_id" value="">

                <div class="mb-3">
                    <label for="edit-student-id-display" class="form-label fw-semibold">Student ID</label>
                    <input type="text" id="edit-student-id-display" class="form-control bg-light" readonly>
                </div>

                <div class="mb-3">
                    <label for="edit-full-name" class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                    <input type="text"
                           id="edit-full-name"
                           name="full_name"
                           class="form-control"
                           maxlength="120"
                           required>
                </div>

                <div class="mb-3">
                    <label for="edit-email" class="form-label fw-semibold">Email <span class="text-danger">*</span></label>
                    <input type="email"
                           id="edit-email"
                           name="email"
                           class="form-control"
                           maxlength="150"
                           required>
                </div>

                <div class="mb-0">
                    <label for="edit-class-id" class="form-label fw-semibold">Class <span class="text-danger">*</span></label>
                    <select id="edit-class-id" name="class_id" class="form-select" required>
                        <?php foreach ($options['classes'] as $class): ?>
                            <option value="<?= e((string) $class['class_id']) ?>">
                                <?= e($class['class_code'] . ' - ' . $class['class_name'] . ' (' . $class['major_code'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Update Student</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Student Modal -->
<div class="modal fade" id="deleteStudentModal" tabindex="-1" aria-labelledby="deleteStudentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form id="delete-student-form" method="POST" action="<?= e(str_replace('/students/index.php', '/students/delete.php', buildStudentsPageUrl($method, $filters))) ?>" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-danger" id="deleteStudentModalLabel">Confirm Student Deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="method" value="<?= e($method) ?>">
                <input type="hidden" id="delete-student-id-hidden" name="student_id" value="">

                <p class="mb-0">
                    Are you sure you want to delete student <strong id="delete-student-label"></strong>?
                    All associated grade records for this student will also be removed.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm">Delete Student</button>
            </div>
        </form>
    </div>
</div>

<script>
window.STUDENTS_PAGE_CONFIG = <?= json_encode($clientConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>