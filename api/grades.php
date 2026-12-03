<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/grade_service.php';

requireAdmin(true);

try {
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        closeSession();

        $result = listGrades(db(), $_GET);

        jsonResponse([
            'success' => true,
            'message' => 'Data retrieved successfully',
            'version' => $result['version'],
            'data' => $result['data'],
            'pagination' => $result['pagination']
        ]);
    }

    if ($method === 'POST') {
        verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '', true);
        closeSession();

        $input = readJson();
        $action = $input['action'] ?? '';

        if ($action === 'delete') {
            $studentId = validateGradeStudentId(
                $input['student_id'] ?? null
            );

            $subjectId = validateGradeSubjectId(
                $input['subject_id'] ?? null
            );

            deleteGrade(db(), $studentId, $subjectId);

            jsonResponse([
                'success' => true,
                'message' => 'Grade deleted successfully',
                'data' => null
            ]);
        }

        if (!in_array($action, ['create', 'update'], true)) {
            throw new DomainException('Invalid action.', 422);
        }

        $score = $input['score'] ?? null;

        if (!is_int($score) && !is_float($score)) {
            throw new DomainException(
                'Score must be a number.',
                422
            );
        }

        $grade = saveGrade(db(), $action, $input);

        jsonResponse([
            'success' => true,
            'message' => 'Grade saved successfully',
            'data' => $grade
        ], $action === 'create' ? 201 : 200);
    }

    header('Allow: GET, POST');

    jsonResponse([
        'success' => false,
        'message' => 'Method not allowed',
        'data' => null
    ], 405);

} catch (InvalidArgumentException | DomainException $error) {
    $status = $error->getCode();

    if (!in_array($status, [400, 404, 409, 422], true)) {
        $status = 422;
    }

    jsonResponse([
        'success' => false,
        'message' => $error->getMessage(),
        'data' => null
    ], $status);

} catch (Throwable $error) {
    error_log($error->getMessage());

    jsonResponse([
        'success' => false,
        'message' => 'Internal server error',
        'data' => null
    ], 500);
}
