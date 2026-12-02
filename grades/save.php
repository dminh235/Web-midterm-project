<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/grade_service.php';

requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

verifyCsrf(
    is_string($_POST['csrf_token'] ?? null)
        ? $_POST['csrf_token']
        : ''
);

try {
    if ($deleteRequest ?? false) {
        $studentId = validateGradeStudentId(
            $_POST['student_id'] ?? null
        );

        $subjectId = validateGradeSubjectId(
            $_POST['subject_id'] ?? null
        );

        deleteGrade(db(), $studentId, $subjectId);

        $message = 'Grade deleted successfully.';
    } else {
        $action = $_POST['action'] ?? '';

        if (!in_array($action, ['create', 'update'], true)) {
            throw new DomainException('Invalid action.', 422);
        }

        saveGrade(db(), $action, $_POST);

        $message = 'Grade saved successfully.';
    }

    $_SESSION['grade_flash'] = [
        'success' => true,
        'message' => $message
    ];

} catch (DomainException $error) {
    $_SESSION['grade_flash'] = [
        'success' => false,
        'message' => $error->getMessage()
    ];

} catch (Throwable $error) {
    error_log($error->getMessage());

    $_SESSION['grade_flash'] = [
        'success' => false,
        'message' => 'Unable to process grade.'
    ];
}

$allowed = [
    'search', 'major_id', 'class_id',
    'subject_id', 'sort', 'order',
    'page', 'page_size'
];

$query = ['method' => 'reload'];

foreach ($allowed as $key) {
    if (isset($_GET[$key]) && is_string($_GET[$key])) {
        $query[$key] = $_GET[$key];
    }
}

header(
    'Location: ' . url('/grades/index.php')
    . '?' . http_build_query($query),
    true,
    303
);

exit;
