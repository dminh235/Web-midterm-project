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
    <link rel="stylesheet" href="<?= e(url('/assets/vendor/bootstrap/bootstrap.min.css')) ?>">
    <style>
        body {
            background-color: #F5F7FA;
            color: #172B4D;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            padding: 1rem;
        }
        .login-card {
            background: #FFFFFF;
            border: 1px solid #DCE3EB;
            border-top: 4px solid #005BAA;
            border-radius: 8px;
            box-shadow: 0 4px 16px rgba(23, 43, 77, 0.08);
            width: 100%;
            max-width: 400px;
            padding: 2rem;
        }
        .brand-title {
            color: #005BAA;
            font-weight: 700;
            font-size: 1.5rem;
            margin-bottom: 0.25rem;
        }
        .brand-accent {
            color: #D71920;
        }
        .form-group {
            margin-bottom: 1rem;
        }
        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 0.35rem;
            font-size: 0.9rem;
        }
        .form-control {
            width: 100%;
            padding: 0.55rem 0.75rem;
            border: 1px solid #DCE3EB;
            border-radius: 6px;
            box-sizing: border-box;
            font-size: 0.95rem;
        }
        .btn-primary-edu {
            width: 100%;
            background-color: #005BAA;
            border: none;
            color: #FFFFFF;
            padding: 0.65rem 1rem;
            font-weight: 600;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.95rem;
        }
        .btn-primary-edu:hover {
            background-color: #003870;
        }
        .alert-danger-edu {
            background-color: #FEF3F2;
            border: 1px solid #FECDCA;
            color: #B42318;
            padding: 0.65rem 0.85rem;
            border-radius: 6px;
            margin-bottom: 1rem;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="brand-title">Edu<span class="brand-accent">Sync</span></div>
        <p class="text-muted mb-4" style="color: #526276; font-size: 0.9rem; margin-top: 0;">Student Management System — Admin Sign In</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger alert-danger-edu" role="alert"><?= e($error) ?></div>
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

            <button type="submit" class="btn btn-primary btn-primary-edu">Sign In</button>
        </form>
    </div>
</body>
</html>