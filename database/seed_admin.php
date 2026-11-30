<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/database.php';

$username = 'admin';
$password = 'Admin@123';

try {
    $pdo = db();

    $passwordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );

    $statement = $pdo->prepare(
        'INSERT INTO users (username, password_hash)
         VALUES (:username, :password_hash)
         ON DUPLICATE KEY UPDATE
         password_hash = VALUES(password_hash)'
    );

    $statement->execute([
        'username' => $username,
        'password_hash' => $passwordHash
    ]);

    echo "Admin account created or updated successfully."
        . PHP_EOL;

    echo "Username: admin" . PHP_EOL;
} catch (Throwable $error) {
    error_log($error->getMessage());

    fwrite(STDERR, "Failed to seed admin account." . PHP_EOL);

    exit(1);
}
