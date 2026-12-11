<?php

declare(strict_types=1);

use App\View\ViewRenderer as V;

/** @var string $appName */
/** @var bool $failed */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin sign-in | <?= V::escape($appName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="/assets/css/adminlte-lite.css" rel="stylesheet">
</head>
<body class="app-body mode-admin" style="min-height:100vh;display:grid;place-items:center;background:linear-gradient(135deg,#1e1b4b,#0f2942)">
<main class="panel-card p-4" style="width:380px;max-width:92vw">
    <div class="text-center mb-3">
        <span class="brand-mark mx-auto mb-2" style="color:#fff"><i class="bi bi-shield-lock-fill"></i></span>
        <h1 class="h5 fw-bold mb-0">Administration Console</h1>
        <div class="small text-muted"><?= V::escape($appName) ?></div>
    </div>
    <?php if ($failed): ?>
        <div class="alert alert-danger small py-2" role="alert">That key was not accepted.</div>
    <?php endif; ?>
    <form method="post" action="/admin/login" autocomplete="off">
        <label for="admin_key" class="form-label fw-semibold small">Administrator key</label>
        <input type="password" class="form-control mb-3" id="admin_key" name="admin_key" required autofocus>
        <button class="btn btn-primary w-100" type="submit">Sign in</button>
    </form>
    <p class="small text-muted mt-3 mb-0">The key is the server's <code>API_AUTH_KEY</code>. Sessions last 8 hours.</p>
</main>
</body>
</html>
