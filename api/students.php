<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/version_service.php';
require_once __DIR__ . '/../services/student_service.php';

requireAdmin(true);

$pdo = db();
$httpMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

function verifyApiCsrfToken(): void
{
    $headerToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($headerToken === '' || !hash_equals(csrfToken(), $headerToken)) {
        jsonResponse([
            'success' => false,
            'message' => 'Invalid or missing X-CSRF-Token header.',
            'data'    => null,
        ], 403);
    }
}

try {
    if ($httpMethod === 'GET') {
        $studentId = trim((string) ($_GET['student_id'] ?? ''));

        if ($studentId !== '') {
            $student = findStudentById($pdo, $studentId);
            if ($student === null) {
                jsonResponse([
                    'success' => false,
                    'message' => "Student '{$studentId}' was not found.",
                    'data'    => null,
                ], 404);
            }

            jsonResponse([
                'success' => true,
                'message' => 'Student loaded successfully.',
                'data'    => [
                    'student'      => $student,
                    'data_version' => currentVersion($pdo),
                ],
            ], 200);
        }

        $result = listStudents($pdo, $_GET);
        $payload = [
            'items'        => $result['items'],
            'pagination'   => $result['pagination'],
            'filters'      => $result['filters'],
            'data_version' => currentVersion($pdo),
        ];

        if (($_GET['include_options'] ?? '') === '1') {
            $payload['options'] = getStudentFilterOptions($pdo);
        }

        jsonResponse([
            'success' => true,
            'message' => 'Students retrieved successfully.',
            'data'    => $payload,
        ], 200);
    }

    if ($httpMethod === 'POST') {
        verifyApiCsrfToken();
        $body = readJson();

        try {
            $created = createStudent($pdo, $body);
            jsonResponse([
                'success' => true,
                'message' => "Student {$created['student_id']} ({$created['full_name']}) was added successfully.",
                'data'    => [
                    'student'      => $created,
                    'data_version' => currentVersion($pdo),
                ],
            ], 201);
        } catch (InvalidArgumentException $e) {
            jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
                'data'    => null,
            ], 422);
        }
    }

    if ($httpMethod === 'PUT' || $httpMethod === 'PATCH') {
        verifyApiCsrfToken();
        $body = readJson();

        $studentId = trim((string) ($body['student_id'] ?? $_GET['student_id'] ?? ''));
        if ($studentId === '') {
            jsonResponse([
                'success' => false,
                'message' => 'Student ID is required.',
                'data'    => null,
            ], 422);
        }

        if (findStudentById($pdo, $studentId) === null) {
            jsonResponse([
                'success' => false,
                'message' => "Student '{$studentId}' was not found.",
                'data'    => null,
            ], 404);
        }

        try {
            $updated = updateStudent($pdo, $studentId, $body);
            jsonResponse([
                'success' => true,
                'message' => "Student {$updated['student_id']} ({$updated['full_name']}) was updated successfully.",
                'data'    => [
                    'student'      => $updated,
                    'data_version' => currentVersion($pdo),
                ],
            ], 200);
        } catch (InvalidArgumentException $e) {
            jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
                'data'    => null,
            ], 422);
        }
    }

    if ($httpMethod === 'DELETE') {
        verifyApiCsrfToken();

        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        $body = (stripos($contentType, 'application/json') !== false) ? readJson() : [];
        $studentId = strtoupper(trim((string) ($body['student_id'] ?? $_GET['student_id'] ?? '')));

        if ($studentId === '') {
            jsonResponse([
                'success' => false,
                'message' => 'Student ID is required.',
                'data'    => null,
            ], 422);
        }

        if (findStudentById($pdo, $studentId) === null) {
            jsonResponse([
                'success' => false,
                'message' => "Student '{$studentId}' was not found.",
                'data'    => null,
            ], 404);
        }

        deleteStudent($pdo, $studentId);
        jsonResponse([
            'success' => true,
            'message' => "Student {$studentId} and associated grade records were deleted.",
            'data'    => [
                'student_id'   => $studentId,
                'data_version' => currentVersion($pdo),
            ],
        ], 200);
    }

    header('Allow: GET, POST, PUT, PATCH, DELETE');
    jsonResponse([
        'success' => false,
        'message' => "Method {$httpMethod} is not allowed.",
        'data'    => null,
    ], 405);
} catch (Throwable $e) {
    jsonResponse([
        'success' => false,
        'message' => 'An unexpected server error occurred while processing the student request.',
        'data'    => null,
    ], 500);
}