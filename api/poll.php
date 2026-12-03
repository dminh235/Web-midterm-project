<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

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

$since = $_GET['since'] ?? null;

// Validate unsigned BIGINT version.
if (!is_string($since) || !preg_match('/\A[0-9]+\z/', $since)) {
    jsonResponse([
        'success' => false,
        'message' => 'Invalid version',
        'data' => null
    ], 400);
}

$since = ltrim($since, '0');

if ($since === '') {
    $since = '0';
}

if (
    strlen($since) > 20 ||
    (
        strlen($since) === 20 &&
        strcmp($since, '18446744073709551615') > 0
    )
) {
    jsonResponse([
        'success' => false,
        'message' => 'Version out of range',
        'data' => null
    ], 400);
}

try {
    $pdo = db();

    $startTime = microtime(true);

    while (true) {
        $version = currentVersion($pdo);

        // Return immediately if data has changed.
        if ($version !== $since) {
            jsonResponse([
                'success' => true,
                'message' => 'Data changed',
                'version' => $version,
                'changed' => true,
                'data' => null
            ]);
        }

        $elapsed = microtime(true) - $startTime;

        // Return after the waiting period expires.
        if ($elapsed >= POLL_TIMEOUT_SECONDS) {
            jsonResponse([
                'success' => true,
                'message' => 'No changes',
                'version' => $version,
                'changed' => false,
                'data' => null
            ]);
        }

        usleep(POLL_INTERVAL_MS * 1000);
    }

} catch (Throwable $error) {
    error_log($error->getMessage());

    jsonResponse([
        'success' => false,
        'message' => 'Internal server error',
        'data' => null
    ], 500);
}
