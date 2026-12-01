<?php
declare(strict_types=1);

$pageScripts = $pageScripts ?? [];
?>
    </main>
</div>
</div>

<script src="<?= e(url('/assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(url('/assets/js/common.js')) ?>"></script>
<?php foreach ($pageScripts as $scriptPath): ?>
    <script src="<?= e(url((string) $scriptPath)) ?>"></script>
<?php endforeach; ?>
</body>
</html>