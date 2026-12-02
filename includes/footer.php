<?php
declare(strict_types=1);

$pageScripts = $pageScripts ?? [];
?>
    </main>
</div>
</div>

<script src="<?= e(assetUrl('/assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(assetUrl('/assets/js/common.js')) ?>"></script>
<?php foreach ($pageScripts as $scriptPath): ?>
    <script src="<?= e(assetUrl((string) $scriptPath)) ?>"></script>
<?php endforeach; ?>
</body>
</html>