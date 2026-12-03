<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/student_service.php';
require_once __DIR__ . '/page_helpers.php';
requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed');
}
verifyCsrf(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '');
try {
    $filters = normalizeStudentFilters($_GET);
} catch (InvalidArgumentException $error) {
    $filters = normalizeStudentFilters([]);
}
try {
    if ($deleteRequest ?? false) {
        deleteStudent(db(), studentId($_POST['student_id'] ?? null));
        $message = 'Student deleted successfully.';
    } else {
        $action = $_POST['action'] ?? null;
        if (!in_array($action, ['create', 'update'], true)) throw new DomainException('Invalid action.', 422);
        saveStudent(db(), $action, $_POST);
        $message = 'Student saved successfully.';
    }
    $_SESSION['students_flash'] = ['type' => 'success', 'message' => $message];
} catch (DomainException $error) {
    $_SESSION['students_flash'] = ['type' => 'danger', 'message' => $error->getMessage()];
} catch (Throwable $error) {
    error_log($error->getMessage());
    $_SESSION['students_flash'] = ['type' => 'danger', 'message' => 'Unable to save student data.'];
}
header('Location: ' . buildStudentsPageUrl('reload', $filters), true, 303);
exit;
