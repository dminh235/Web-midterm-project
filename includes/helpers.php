<?php
declare(strict_types=1);

function url(string $path): string
{
    if ($path === '' || $path === '/') {
        return BASE_URL . '/';
    }

    return BASE_URL . '/' . ltrim($path, '/');
}

function assetUrl(string $path): string
{
    $file = __DIR__ . '/../' . ltrim($path, '/');
    $modified = is_file($file) ? filemtime($file) : false;
    return url($path) . ($modified === false ? '' : '?rev=' . $modified);
}

function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function jsonResponse(array $body, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function readJson(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') === false) {
        jsonResponse([
            'success' => false,
            'message' => 'Content-Type must be application/json',
            'data' => null,
        ], 400);
    }

    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        jsonResponse([
            'success' => false,
            'message' => 'Empty JSON request body',
            'data' => null,
        ], 400);
    }

    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded) || array_is_list($decoded)) {
        jsonResponse([
            'success' => false,
            'message' => 'Invalid JSON object payload',
            'data' => null,
        ], 400);
    }

    return $decoded;
}