<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

startSecureSession();

if (!empty($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0) {
    header('Location: ' . url('/index.php'));
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf((string) ($_POST['csrf_token'] ?? ''), false);

    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Please enter both username and password.';
    } else {
        try {
            $pdo = db();
            $stmt = $pdo->prepare('SELECT user_id, username, password_hash FROM users WHERE username = :username LIMIT 1');
            $stmt->execute(['username' => $username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, (string) $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['user_id'];
                $_SESSION['username'] = (string) $user['username'];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: ' . url('/index.php'));
                exit;
            }

            $error = 'Invalid username or password.';
        } catch (Throwable $e) {
            error_log('Login error: ' . $e->getMessage());
            $error = 'An unexpected server error occurred. Please try again.';
        }
    }
}

$token = csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - EduSync</title>
    <link rel="stylesheet" href="<?= e(assetUrl('/assets/vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(assetUrl('/assets/css/style.css')) ?>">
</head>
<body class="edu-login">
    <div class="card edu-login-card shadow-sm p-4">
        <div class="fs-4 fw-bold text-primary mb-1">Edu<span class="edu-brand-accent">Sync</span></div>
        <p class="text-muted small mb-4">Student Management System — Admin Sign In</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="<?= e(url('/auth/login.php')) ?>" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= e($token) ?>">

            <div class="mb-3 form-group">
                <label for="username" class="form-label">Username</label>
                <input type="text" class="form-control" id="username" name="username" value="<?= e($username) ?>" required autofocus>
            </div>

            <div class="mb-3 form-group">
                <label for="password" class="form-label">Password</label>
                <input type="password" class="form-control" id="password" name="password" required>
            </div>

            <button type="submit" class="btn btn-primary w-100">Sign In</button>
        </form>
    </div>
</body>
</html>