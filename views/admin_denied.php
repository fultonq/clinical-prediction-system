<?php

declare(strict_types=1);

use App\View\ViewRenderer as V;

/** @var string $appName */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin disabled | <?= V::escape($appName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="/assets/css/adminlte-lite.css" rel="stylesheet">
</head>
<body class="app-body" style="min-height:100vh;display:grid;place-items:center">
<main class="panel-card p-4" style="width:520px;max-width:92vw">
    <h1 class="h5 fw-bold">The administration console is disabled</h1>
    <p class="mb-2">For safety the console only opens when one of these is true:</p>
    <ul class="small">
        <li><code>API_AUTH_KEY</code> is set on the server (then sign in with that key), or</li>
        <li><code>APP_ENV=local</code> and you are browsing from the same machine.</li>
    </ul>
    <a href="/" class="btn btn-outline-primary btn-sm">Back to the dashboard</a>
</main>
</body>
</html>
