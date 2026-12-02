<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
requireAdmin();

$labels = [
    'majors' => 'Major',
    'classes' => 'Class',
    'subjects' => 'Subject'
];

if (!isset($catalogType) || !isset($labels[$catalogType])) {
    http_response_code(404);
    exit('Not found.');
}

$label = $labels[$catalogType];
$pageTitle = $label . ' Management';
$activePage = $catalogType;
$pageScripts = ['/assets/js/catalog.js'];
$isClass = $catalogType === 'classes';
$nameLength = $catalogType === 'subjects' ? 120 : 100;

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/sidebar.php';
?>

<link rel="stylesheet" href="<?= e(url('/assets/css/catalog.css')) ?>">

<section id="catalog-page" data-type="<?= e($catalogType) ?>"
         data-label="<?= e($label) ?>">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="h4 mb-1"><?= e($pageTitle) ?></h2>
            <p class="text-muted mb-0">View and manage <?= e($catalogType) ?>.</p>
        </div>
        <button type="button" id="catalog-refresh" class="btn btn-outline-primary">
            Refresh Data
        </button>
    </div>

    <div id="catalog-message" class="alert d-none" role="status" aria-live="polite"></div>

    <div class="card shadow-sm mb-3">
        <div id="catalog-form-title" class="card-header bg-white fw-semibold">
            Add <?= e($label) ?>
        </div>
        <div class="card-body">
            <form id="catalog-form">
                <fieldset id="catalog-fields" disabled>
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-4">
                            <label for="catalog-code" class="form-label">Code</label>
                            <input id="catalog-code" class="form-control" type="text"
                                   maxlength="20" pattern="[A-Za-z0-9_\-]{1,20}" required>
                        </div>
                        <div class="col-12 col-md-<?= $isClass ? '4' : '8' ?>">
                            <label for="catalog-name" class="form-label">Name</label>
                            <input id="catalog-name" class="form-control" type="text"
                                   maxlength="<?= $nameLength ?>" required>
                        </div>
                        <?php if ($isClass): ?>
                            <div class="col-12 col-md-4">
                                <label for="catalog-major" class="form-label">Major</label>
                                <select id="catalog-major" class="form-select" required>
                                    <option value="">Select major</option>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div class="col-12 d-flex flex-wrap gap-2">
                            <button id="catalog-save" type="submit" class="btn btn-primary">
                                Add <?= e($label) ?>
                            </button>
                            <button id="catalog-cancel" type="button" class="btn btn-outline-secondary d-none">
                                Cancel Edit
                            </button>
                        </div>
                    </div>
                </fieldset>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white">Total records: <strong id="catalog-total">0</strong></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Name</th>
                        <?php if ($isClass): ?><th scope="col">Major</th><?php endif; ?>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody id="catalog-table-body">
                    <tr><td colspan="<?= $isClass ? 4 : 3 ?>" class="text-center text-muted py-4">Loading...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <noscript><p class="alert alert-warning mt-3">JavaScript is required for catalog management.</p></noscript>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
