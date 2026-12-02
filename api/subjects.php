<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/catalog_service.php';

requireAdmin(true);
closeSession();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    jsonResponse([
        'success' => false,
        'message' => 'Method not allowed',
        'data' => null
    ], 405);
}

try {
    $result = listCatalog(db(), 'subjects');

    jsonResponse([
        'success' => true,
        'message' => 'Data retrieved successfully',
        'version' => $result['version'],
        'data' => $result['data']
    ]);
} catch (Throwable $error) {
    error_log($error->getMessage());

    jsonResponse([
        'success' => false,
        'message' => 'Internal server error',
        'data' => null
    ], 500);
}
