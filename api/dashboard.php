<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../services/version_service.php';
require_once __DIR__ . '/../services/dashboard_service.php';

requireAdmin(true);

$pdo = db();
$httpMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($httpMethod !== 'GET') {
    header('Allow: GET');
    jsonResponse([
        'success' => false,
        'message' => "Method {$httpMethod} is not allowed.",
        'data'    => null,
    ], 405);
}

try {
    $summary = getDashboardSummary($pdo);
    $summary['data_version'] = currentVersion($pdo);

    jsonResponse([
        'success' => true,
        'message' => 'Dashboard summary retrieved successfully.',
        'data'    => $summary,
    ], 200);
} catch (Throwable $e) {
    jsonResponse([
        'success' => false,
        'message' => 'Failed to load dashboard summary.',
        'data'    => null,
    ], 500);
}