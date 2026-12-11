<?php

declare(strict_types=1);

use App\View\ViewRenderer as V;

/**
 * Closes the shell opened by shell_start.php and loads scripts.
 * Optional: $inlineScript (trusted, pre-encoded), $pageScripts (list of script URLs), $alertsEndpoint.
 *
 * @var string $appName
 */
$alertsEndpoint = $alertsEndpoint ?? '/api/alerts';
$pageScripts = $pageScripts ?? [];
?>
        </main>

        <footer class="app-footer">
            <span><strong><?= V::escape($appName) ?></strong> &middot; Decision-support prototype built on synthetic data. Not for clinical use.</span>
            <span class="text-muted">PHP <?= V::escape(PHP_VERSION) ?></span>
        </footer>
    </div>
</div>

<div class="toast-stack" id="toastStack" aria-live="assertive" aria-atomic="true"></div>

<?php if (!empty($inlineScript)): ?>
<script><?= $inlineScript ?></script>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php foreach ($pageScripts as $src): ?>
<script src="<?= V::escape($src) ?>"></script>
<?php endforeach; ?>
<script src="/assets/js/shell.js"></script>
<script src="/assets/js/notifications.js" data-endpoint="<?= V::escape($alertsEndpoint) ?>"></script>
</body>
</html>
