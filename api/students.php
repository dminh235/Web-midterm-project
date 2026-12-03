<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/student_service.php';
requireAdmin(true);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    if ($method === 'GET') {
        closeSession();
        $result = listStudents(db(), $_GET);
        $body = [
            'success' => true, 'message' => 'Data retrieved successfully',
            'version' => $result['version'], 'data' => $result['data'],
            'pagination' => $result['pagination'],
        ];
        if (isset($result['options'])) $body['options'] = $result['options'];
        jsonResponse($body);
    }
    if ($method !== 'POST') {
        header('Allow: GET, POST');
        jsonResponse(['success' => false, 'message' => 'Method not allowed', 'data' => null], 405);
    }
    verifyCsrf((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''), true);
    closeSession();
    $body = readJson();
    $action = $body['action'] ?? null;
    if (!in_array($action, ['create', 'update', 'delete'], true)) {
        throw new InvalidArgumentException('Invalid action.', 400);
    }
    $pdo = db();
    if ($action === 'delete') {
        deleteStudent($pdo, studentId($body['student_id'] ?? null));
        jsonResponse(['success' => true, 'message' => 'Student deleted successfully.', 'data' => null]);
    }
    $item = saveStudent($pdo, $action, $body);
    jsonResponse(['success' => true, 'message' => 'Student saved successfully.', 'data' => $item], $action === 'create' ? 201 : 200);
} catch (InvalidArgumentException | DomainException $e) {
    $status = in_array($e->getCode(), [400, 404, 409, 422], true) ? $e->getCode() : 422;
    jsonResponse(['success' => false, 'message' => $e->getMessage(), 'data' => null], $status);
} catch (Throwable $e) {
    error_log($e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Internal server error', 'data' => null], 500);
}
