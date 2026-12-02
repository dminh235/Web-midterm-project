<?php
declare(strict_types=1);

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function requireAdmin(bool $api = false): void
{
    startSecureSession();

    if (empty($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
        if ($api) {
            jsonResponse([
                'success' => false,
                'message' => 'Authentication required',
                'data' => null,
            ], 401);
        }

        header('Location: ' . url('/auth/login.php'));
        exit;
    }
}

function csrfToken(): string
{
    startSecureSession();

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrf(string $token, bool $api = false): void
{
    $expected = csrfToken();

    if ($token === '' || !hash_equals($expected, $token)) {
        if ($api) {
            jsonResponse([
                'success' => false,
                'message' => 'Invalid or missing CSRF token',
                'data' => null,
            ], 403);
        }

        http_response_code(403);
        exit('403 Forbidden: Invalid CSRF token.');
    }
}

function closeSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}