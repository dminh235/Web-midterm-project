<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
requireAdmin(false);

$pageTitle = $pageTitle ?? 'Dashboard';
$token = csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="app-base-url" content="<?= e(BASE_URL) ?>">
    <meta name="csrf-token" content="<?= e($token) ?>">
    <title><?= e($pageTitle) ?> - EduSync</title>
    <link rel="stylesheet" href="<?= e(url('/assets/vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/style.css')) ?>">
</head>
<body>
<div class="edu-shell d-flex min-vh-100">