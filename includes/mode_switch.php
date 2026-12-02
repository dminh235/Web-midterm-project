<?php
declare(strict_types=1);

$allowedModes = ['reload', 'ajax', 'polling'];
$rawMethod = $method ?? ($_GET['method'] ?? 'ajax');
$currentMethod = in_array($rawMethod, $allowedModes, true) ? $rawMethod : 'ajax';

$modes = [
    'reload'  => 'Full-Page Reload',
    'ajax'    => 'AJAX',
    'polling' => 'Long Polling',
];

$initialStatusText = ($currentMethod === 'polling') ? 'Waiting for updates' : 'Idle';
$initialStatusClass = ($currentMethod === 'polling') ? 'edu-status-waiting' : 'edu-status-idle';
?>
<div class="card border shadow-sm mb-3">
    <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="small fw-semibold text-muted me-1">Communication Mode:</span>
            <div id="mode-switch" class="btn-group btn-group-sm" role="group" aria-label="Communication mode switcher">
                <?php foreach ($modes as $modeKey => $modeLabel): ?>
                    <?php $active = ($currentMethod === $modeKey); ?>
                    <button type="button"
                            class="btn <?= $active ? 'btn-edu-primary active' : 'btn-outline-primary' ?>"
                            data-mode="<?= e($modeKey) ?>"
                            aria-pressed="<?= $active ? 'true' : 'false' ?>">
                        <?= e($modeLabel) ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" id="refresh-data" class="btn btn-outline-secondary btn-sm">
                Refresh Data
            </button>
            <span id="connection-status"
                  class="badge rounded-pill <?= e($initialStatusClass) ?>"
                  aria-live="polite">
                <?= e($initialStatusText) ?>
            </span>
        </div>
    </div>
</div>