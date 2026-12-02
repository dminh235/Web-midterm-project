<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/catalog_service.php';

requireAdmin(true);

if (!in_array($catalogType ?? null, ['majors', 'classes', 'subjects'], true)) {
    jsonResponse([
        'success' => false,
        'message' => 'Not found',
        'data' => null
    ], 404);
}

try {
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        closeSession();
        $result = listCatalog(db(), $catalogType);

        jsonResponse([
            'success' => true,
            'message' => 'Data retrieved successfully',
            'version' => $result['version'],
            'data' => $result['data']
        ]);
    }

    if ($method === 'POST') {
        verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '', true);
        closeSession();

        $input = readJson();
        $action = $input['action'] ?? null;
        $prefix = catalogPrefix($catalogType);

        if ($action === 'delete') {
            $id = validateCatalogId($input[$prefix . '_id'] ?? null);
            deleteCatalog(db(), $catalogType, $id);

            jsonResponse([
                'success' => true,
                'message' => 'Record deleted successfully',
                'data' => null
            ]);
        }

        if (!in_array($action, ['create', 'update'], true)) {
            throw new DomainException('Invalid action.', 422);
        }

        $item = saveCatalog(db(), $catalogType, $action, $input);

        jsonResponse([
            'success' => true,
            'message' => 'Record saved successfully',
            'data' => $item
        ], $action === 'create' ? 201 : 200);
    }

    closeSession();
    header('Allow: GET, POST');
    jsonResponse([
        'success' => false,
        'message' => 'Method not allowed',
        'data' => null
    ], 405);

} catch (DomainException | InvalidArgumentException $error) {
    $status = $error->getCode();

    jsonResponse([
        'success' => false,
        'message' => $error->getMessage(),
        'data' => null
    ], in_array($status, [400, 404, 409, 422], true) ? $status : 422);

} catch (Throwable $error) {
    error_log($error->getMessage());

    jsonResponse([
        'success' => false,
        'message' => 'Internal server error',
        'data' => null
    ], 500);
}
