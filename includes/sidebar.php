<?php
declare(strict_types=1);

$activePage = $activePage ?? 'dashboard';
$pageTitle = $pageTitle ?? 'Dashboard';
$adminUsername = (string) ($_SESSION['username'] ?? 'Admin');
$token = csrfToken();

$navItems = [
    'dashboard' => ['label' => 'Dashboard', 'path' => '/index.php'],
    'students'  => ['label' => 'Students',  'path' => '/students/index.php'],
    'grades'    => ['label' => 'Grades',    'path' => '/grades/index.php'],
    'majors'    => ['label' => 'Majors',    'path' => '/majors/index.php'],
    'classes'   => ['label' => 'Classes',   'path' => '/classes/index.php'],
    'subjects'  => ['label' => 'Subjects',  'path' => '/subjects/index.php'],
];
?>
<aside class="edu-sidebar offcanvas offcanvas-start text-white" tabindex="-1" id="eduSidebar" style="--bs-offcanvas-bg: #003870; --bs-offcanvas-color: #fff; background-color: #003870 !important; color: #fff;" aria-labelledby="eduSidebarLabel">
    <div class="offcanvas-header border-bottom border-white border-opacity-10">
        <span class="offcanvas-title fw-bold fs-5" id="eduSidebarLabel">
            Edu<span class="edu-brand-accent">Sync</span>
        </span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#eduSidebar" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body d-flex flex-column p-3">
        <nav class="nav flex-column gap-1" aria-label="Main navigation">
            <?php foreach ($navItems as $key => $item): ?>
                <?php $isActive = ($activePage === $key); ?>
                <a class="nav-link edu-nav-link <?= $isActive ? 'active' : '' ?>"
                   href="<?= e(url($item['path'])) ?>"
                   <?= $isActive ? 'aria-current="page"' : '' ?>>
                    <?= e($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
</aside>

<div class="edu-content-wrapper flex-grow-1 d-flex flex-column min-w-0">
    <header class="edu-topbar bg-white border-bottom px-3 px-lg-4 py-2 d-flex align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-secondary btn-sm edu-menu-toggle" type="button" data-bs-toggle="offcanvas" data-bs-target="#eduSidebar" aria-controls="eduSidebar" aria-label="Open navigation">
                <svg width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 5h14M3 10h14M3 15h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </button>
            <h1 class="h5 mb-0 fw-bold text-dark"><?= e($pageTitle) ?></h1>
        </div>

        <div class="d-flex align-items-center gap-2 gap-md-3">
            <span class="text-muted small d-none d-sm-inline">Signed in as <strong><?= e($adminUsername) ?></strong></span>
            <form method="POST" action="<?= e(url('/auth/logout.php')) ?>" class="m-0">
                <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                <button type="submit" class="btn btn-outline-danger btn-sm">Logout</button>
            </form>
        </div>
    </header>

    <main class="edu-main container-fluid px-3 px-lg-4 py-4 flex-grow-1">