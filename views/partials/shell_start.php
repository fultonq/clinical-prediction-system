<?php

declare(strict_types=1);

use App\View\ViewRenderer as V;

/**
 * Shared AdminLTE-style application shell (sidebar + top bar + content header).
 * Required variables: $appName, $appEnv, $pageTitle, $shellMode ('clinical'|'admin'), $sidebarSections.
 * Optional: $initialTab (title/breadcrumb shown before JS runs).
 *
 * @var string $appName
 * @var string $appEnv
 * @var string $pageTitle
 * @var string $shellMode
 * @var list<array{title: string, type: string, items: list<array<string, string>>}> $sidebarSections
 */
$isAdmin = ($shellMode ?? 'clinical') === 'admin';
$pageTitle = $pageTitle ?? $appName;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= V::escape($pageTitle) ?> | <?= V::escape($appName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="/assets/css/clinical.css" rel="stylesheet">
    <link href="/assets/css/adminlte-lite.css" rel="stylesheet">
    <script src="https://cdn.plot.ly/plotly-2.35.2.min.js"></script>
</head>
<body class="app-body <?= $isAdmin ? 'mode-admin' : 'mode-clinical' ?>" data-shell-mode="<?= V::escape($shellMode ?? 'clinical') ?>">
<a class="visually-hidden-focusable skip-link" href="#mainContent">Skip to content</a>

<div class="app-wrapper">
    <!-- ============ Sidebar ============ -->
    <aside class="app-sidebar" id="appSidebar" aria-label="Primary navigation">
        <a class="brand-link" href="<?= $isAdmin ? '/admin' : '/' ?>">
            <span class="brand-mark"><i class="bi bi-heart-pulse-fill"></i></span>
            <span class="brand-text">
                <strong>DHHS Clinical</strong>
                <small><?= $isAdmin ? 'Administration Console' : 'Prediction System' ?></small>
            </span>
        </a>

        <div class="sidebar-scroll">
            <?php foreach ($sidebarSections as $section): ?>
                <?php if (($section['title'] ?? '') !== ''): ?>
                    <div class="sidebar-heading"><?= V::escape($section['title']) ?></div>
                <?php endif; ?>

                <?php if ($section['type'] === 'tabs'): ?>
                    <ul class="nav nav-pills flex-column sidebar-menu" role="tablist">
                        <?php foreach ($section['items'] as $item): ?>
                            <li class="nav-item" role="presentation">
                                <button type="button"
                                        class="nav-link<?= !empty($item['active']) ? ' active' : '' ?>"
                                        id="<?= V::escape($item['id']) ?>"
                                        data-bs-toggle="pill"
                                        data-bs-target="<?= V::escape($item['target']) ?>"
                                        data-title="<?= V::escape($item['title'] ?? $item['label']) ?>"
                                        data-hash="<?= V::escape($item['hash'] ?? '') ?>"
                                        role="tab">
                                    <i class="bi <?= V::escape($item['icon']) ?> nav-icon"></i>
                                    <span class="nav-label"><?= V::escape($item['label']) ?></span>
                                    <?php if (!empty($item['badge_id'])): ?>
                                        <span class="badge rounded-pill nav-badge d-none" id="<?= V::escape($item['badge_id']) ?>">0</span>
                                    <?php endif; ?>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <ul class="nav flex-column sidebar-menu">
                        <?php foreach ($section['items'] as $item): ?>
                            <li class="nav-item">
                                <a class="nav-link" href="<?= V::escape($item['href']) ?>"
                                   <?= !empty($item['external']) ? 'target="_blank" rel="noopener"' : '' ?>>
                                    <i class="bi <?= V::escape($item['icon']) ?> nav-icon"></i>
                                    <span class="nav-label"><?= V::escape($item['label']) ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <div class="sidebar-footer">
            <div class="sidebar-status" id="sidebarStatus" title="Overall system status">
                <span class="status-dot status-unknown" id="sidebarStatusDot"></span>
                <span id="sidebarStatusText">Checking status…</span>
            </div>
            <small class="text-white-50 d-block mt-1"><?= V::escape(strtoupper($appEnv)) ?> environment</small>
        </div>
    </aside>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <!-- ============ Main ============ -->
    <div class="app-main">
        <header class="app-topbar">
            <button type="button" class="icon-btn" id="sidebarToggle" aria-label="Toggle navigation" aria-controls="appSidebar">
                <i class="bi bi-list"></i>
            </button>

            <nav class="topbar-links d-none d-md-flex" aria-label="Quick links">
                <a href="/" class="topbar-link<?= $isAdmin ? '' : ' active' ?>">Dashboard</a>
                <a href="/admin" class="topbar-link<?= $isAdmin ? ' active' : '' ?>">Admin</a>
                <a href="/api/health" class="topbar-link" target="_blank" rel="noopener">Health</a>
            </nav>

            <div class="topbar-right">
                <span class="badge env-badge env-<?= V::escape(strtolower($appEnv)) ?> d-none d-sm-inline"><?= V::escape(strtoupper($appEnv)) ?></span>

                <span id="systemStatusBadge" class="status-pill status-unknown" role="status" aria-live="polite">
                    <span class="status-dot"></span><span id="systemStatusLabel">Checking…</span>
                </span>

                <button type="button" id="openHelpBtn" class="icon-btn d-none d-sm-inline-flex" title="Help &amp; guide" aria-label="Help and guide"<?= $isAdmin ? ' hidden' : '' ?>>
                    <i class="bi bi-question-circle"></i>
                </button>

                <button type="button" class="icon-btn d-none d-md-inline-flex" id="fullscreenBtn" title="Toggle full screen" aria-label="Toggle full screen">
                    <i class="bi bi-arrows-fullscreen"></i>
                </button>

                <!-- Notification center -->
                <div class="dropdown">
                    <button type="button" class="icon-btn position-relative" id="notifBell" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                            aria-expanded="false" aria-label="Notifications">
                        <i class="bi bi-bell"></i>
                        <span class="notif-count d-none" id="notifCount">0</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end notif-menu" aria-labelledby="notifBell">
                        <div class="notif-header">
                            <strong>Notifications</strong>
                            <span class="small text-muted" id="notifSummary"></span>
                        </div>
                        <div class="notif-list" id="notifList" role="list">
                            <div class="notif-empty">Loading…</div>
                        </div>
                        <div class="notif-footer">
                            <button type="button" class="btn btn-link btn-sm p-0" id="notifMarkRead">Mark all as read</button>
                            <button type="button" class="btn btn-link btn-sm p-0" id="notifRefresh"><i class="bi bi-arrow-clockwise"></i> Refresh</button>
                        </div>
                    </div>
                </div>

                <!-- Role menu (informational; the system has no per-user accounts) -->
                <div class="dropdown">
                    <button type="button" class="user-btn" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar"><?= $isAdmin ? 'AD' : 'CL' ?></span>
                        <span class="d-none d-lg-inline small fw-semibold"><?= $isAdmin ? 'Administrator' : 'Clinical Analyst' ?></span>
                        <i class="bi bi-chevron-down small d-none d-lg-inline"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li><h6 class="dropdown-header"><?= $isAdmin ? 'Admin console' : 'Clinical workspace' ?></h6></li>
                        <li><a class="dropdown-item" href="/"><i class="bi bi-speedometer2 me-2"></i>Clinical dashboard</a></li>
                        <li><a class="dropdown-item" href="/admin"><i class="bi bi-sliders me-2"></i>Admin console</a></li>
                        <li><a class="dropdown-item" href="/api/reports/predictions.csv"><i class="bi bi-download me-2"></i>Export audit CSV</a></li>
                        <?php if ($isAdmin && !empty($usesKey)): ?>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="post" action="/admin/logout" class="px-3 py-1">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary w-100">Sign out</button>
                                </form>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </header>

        <main class="app-content" id="mainContent">
            <div class="content-header">
                <div>
                    <h1 class="page-title" id="pageTitle"><?= V::escape($pageTitle) ?></h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 small">
                            <li class="breadcrumb-item"><a href="<?= $isAdmin ? '/admin' : '/' ?>"><?= $isAdmin ? 'Admin' : 'Home' ?></a></li>
                            <li class="breadcrumb-item active" aria-current="page" id="breadcrumbCurrent"><?= V::escape($initialTab ?? $pageTitle) ?></li>
                        </ol>
                    </nav>
                </div>
                <div class="content-header-actions d-none d-md-flex">
                    <span class="small text-muted" id="lastUpdated"></span>
                </div>
            </div>

            <!-- Alert banners (critical/warning system and data events) -->
            <div id="alertBanner" class="alert-banner-stack" aria-live="polite"></div>
