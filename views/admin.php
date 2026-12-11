<?php

declare(strict_types=1);

use App\View\ViewRenderer;

/** @var string $appName */
/** @var string $appEnv */
/** @var bool $usesKey */

$shellMode = 'admin';
$pageTitle = 'Administration Console';
$initialTab = 'System Overview';
$alertsEndpoint = '/api/admin/alerts';
$sidebarSections = [
    ['title' => 'Operate', 'type' => 'tabs', 'items' => [
        ['id' => 'atab-overview', 'target' => '#apane-overview', 'icon' => 'bi-speedometer2', 'label' => 'System Overview', 'title' => 'System Overview', 'active' => true, 'hash' => 'overview'],
        ['id' => 'atab-alerts',   'target' => '#apane-alerts',   'icon' => 'bi-bell',          'label' => 'Notification Center', 'title' => 'Notification Center', 'hash' => 'alerts', 'badge_id' => 'navAlertBadge'],
        ['id' => 'atab-data',     'target' => '#apane-data',     'icon' => 'bi-database',      'label' => 'Data & Pipeline', 'title' => 'Data & Pipeline', 'hash' => 'data'],
        ['id' => 'atab-models',   'target' => '#apane-models',   'icon' => 'bi-cpu',           'label' => 'Model Governance', 'title' => 'Model Governance', 'hash' => 'models'],
    ]],
    ['title' => 'Audit', 'type' => 'tabs', 'items' => [
        ['id' => 'atab-method',   'target' => '#apane-method',   'icon' => 'bi-journal-check', 'label' => 'Methodology & Lineage', 'title' => 'Methodology & Data Lineage', 'hash' => 'method'],
        ['id' => 'atab-logs',     'target' => '#apane-logs',     'icon' => 'bi-terminal',      'label' => 'System Log', 'title' => 'System Log', 'hash' => 'logs'],
        ['id' => 'atab-config',   'target' => '#apane-config',   'icon' => 'bi-gear',          'label' => 'Configuration', 'title' => 'Configuration (redacted)', 'hash' => 'config'],
    ]],
    ['title' => 'Go to', 'type' => 'links', 'items' => [
        ['href' => '/', 'icon' => 'bi-hospital', 'label' => 'Clinical Dashboard'],
        ['href' => '/api/health', 'icon' => 'bi-heart-pulse', 'label' => 'Health Endpoint', 'external' => '1'],
        ['href' => '/api/metrics', 'icon' => 'bi-graph-up', 'label' => 'Prometheus Metrics', 'external' => '1'],
        ['href' => '/api/reports/predictions.csv', 'icon' => 'bi-download', 'label' => 'Export Audit CSV'],
    ]],
];

require __DIR__ . '/partials/shell_start.php';
?>
    <div class="tab-content">
        <!-- Overview -->
        <div class="tab-pane fade show active" id="apane-overview" role="tabpanel">
            <div class="row g-3 mb-3" id="svcTiles">
                <div class="col-12 text-muted">Loading system status…</div>
            </div>
            <div class="row g-3">
                <div class="col-lg-6">
                    <div class="panel-card h-100">
                        <div class="card-head"><h2 class="card-title"><i class="bi bi-pc-display me-2 text-primary"></i>Runtime</h2></div>
                        <table class="table table-sm kv-table mb-0"><tbody id="sysInfo"></tbody></table>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="panel-card h-100">
                        <div class="card-head"><h2 class="card-title"><i class="bi bi-bell me-2 text-warning"></i>Active Notifications</h2>
                            <a href="#alerts" class="small" data-go="alerts">View all</a></div>
                        <ul class="alert-mini-list" id="ovAlertsList"><li class="text-muted small">Loading…</li></ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- Notification center -->
        <div class="tab-pane fade" id="apane-alerts" role="tabpanel">
            <div class="panel-card">
                <div class="card-head">
                    <h2 class="card-title">All system, data, model and security notifications</h2>
                    <div class="d-flex gap-2 align-items-center">
                        <select id="alertSeverityFilter" class="form-select form-select-sm w-auto" aria-label="Severity filter">
                            <option value="">All severities</option><option value="critical">Critical</option>
                            <option value="warning">Warning</option><option value="info">Info</option><option value="success">OK</option>
                        </select>
                        <select id="alertCategoryFilter" class="form-select form-select-sm w-auto" aria-label="Category filter">
                            <option value="">All categories</option><option value="system">System</option><option value="data">Data</option>
                            <option value="model">Model</option><option value="clinical">Clinical</option><option value="security">Security</option>
                        </select>
                        <button class="btn btn-sm btn-outline-primary" id="alertsRefreshBtn"><i class="bi bi-arrow-clockwise"></i> Refresh</button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover data-table mb-0" id="alertsTable">
                        <thead><tr><th>Severity</th><th>Category</th><th>Notification</th><th>Action</th></tr></thead>
                        <tbody><tr><td colspan="4" class="text-muted text-center py-3">Loading…</td></tr></tbody>
                    </table>
                </div>
                <div class="card-foot small text-muted">Notifications are derived live from the database, model files, benchmark syncs, audit ledger and application log. Nothing is stored.</div>
            </div>
        </div>

        <!-- Data & pipeline -->
        <div class="tab-pane fade" id="apane-data" role="tabpanel">
            <div class="row g-3">
                <div class="col-lg-6">
                    <div class="panel-card h-100">
                        <div class="card-head"><h2 class="card-title">Warehouse tables</h2></div>
                        <div id="tableChart" class="chart-box"></div>
                        <div class="table-responsive"><table class="table table-sm data-table mb-0"><thead><tr><th>Table</th><th class="text-end">Rows</th></tr></thead><tbody id="tableRows"></tbody></table></div>
                    </div>
                </div>
                <div class="col-lg-6 d-flex flex-column gap-3">
                    <div class="panel-card">
                        <div class="card-head"><h2 class="card-title">Public reference data (CMS / CDC)</h2></div>
                        <div class="table-responsive"><table class="table table-sm data-table mb-0">
                            <thead><tr><th>Source</th><th>Last attempt</th><th>Last success</th><th>State</th></tr></thead><tbody id="extRows"></tbody></table></div>
                        <div class="card-foot small text-muted">Outbound downloads are CLI-only by design: run <code>php bin/console.php external:sync</code>. The web application never contacts external sites.</div>
                    </div>
                    <div class="panel-card">
                        <div class="card-head"><h2 class="card-title text-danger"><i class="bi bi-exclamation-octagon me-2"></i>Pipeline control</h2></div>
                        <div class="p-3">
                            <p class="small mb-2">Regenerate the synthetic cohort and retrain the ensemble. This <strong>overwrites</strong> <code>data/*.csv</code>, the model bundle and the evaluation report, and can take several minutes while this server is busy.</p>
                            <div class="input-group input-group-sm mb-2">
                                <span class="input-group-text">Rows</span>
                                <input type="number" class="form-control" id="retrainRows" value="29000" min="500" max="100000">
                                <input type="text" class="form-control" id="retrainConfirm" placeholder="Type RETRAIN to confirm" autocomplete="off">
                                <button class="btn btn-danger" id="retrainBtn" disabled>Retrain</button>
                            </div>
                            <div id="retrainResult" class="small"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Models -->
        <div class="tab-pane fade" id="apane-models" role="tabpanel">
            <div class="row g-3" id="modelTiles"></div>
            <div class="panel-card mt-3">
                <div class="card-head"><h2 class="card-title">Deployed model</h2><a class="small" href="/#models">Open full evaluation</a></div>
                <table class="table table-sm kv-table mb-0"><tbody id="modelInfo"></tbody></table>
            </div>
        </div>

        <!-- Methodology & lineage -->
        <div class="tab-pane fade" id="apane-method" role="tabpanel">
            <div class="row g-3">
                <div class="col-lg-6">
                    <div class="panel-card h-100">
                        <div class="card-head"><h2 class="card-title">Metric definitions</h2></div>
                        <div class="p-3 small">
                            <dl class="mb-0">
                                <dt>N-day readmission (30 / 60 / 90)</dt>
                                <dd>A discharge counts as readmitted when the same patient's <em>next</em> admission starts 0&ndash;N days after discharge (PostgreSQL <code>LEAD()</code> over the patient timeline).</dd>
                                <dt>Open follow-up windows</dt>
                                <dd>Discharges whose N-day window extends past the latest discharge in the data are excluded from that window's denominator (their outcome is unknown).</dd>
                                <dt>Headline 30-day KPI</dt>
                                <dd>Uses the recorded <code>readmitted_30d_actual</code> flag when present, otherwise the timeline. The two can disagree; the notification center raises an alert when they do.</dd>
                                <dt>Risk tiers</dt>
                                <dd>LOW &lt; 25% &le; MODERATE &lt; 50% &le; HIGH &lt; 75% &le; CRITICAL, from the ensemble probability.</dd>
                                <dt>Not yet implemented</dt>
                                <dd>Frailty scoring and complication tracking are not in the current schema (no frailty or complication fields exist). See the project roadmap.</dd>
                            </dl>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="panel-card h-100">
                        <div class="card-head"><h2 class="card-title">Audit controls</h2></div>
                        <ul class="list-unstyled small p-3 mb-0">
                            <li class="mb-2"><i class="bi bi-check2-circle text-success me-2"></i>Every score is written to <code>prediction_audit_logs</code> with model version, per-model probabilities and risk drivers.</li>
                            <li class="mb-2"><i class="bi bi-check2-circle text-success me-2"></i>Each response carries an <code>X-Request-Id</code>; errors and admin actions are logged with it.</li>
                            <li class="mb-2"><i class="bi bi-check2-circle text-success me-2"></i>Admin pipeline actions require typed confirmation and are logged.</li>
                            <li><i class="bi bi-exclamation-triangle text-warning me-2"></i>The audit table currently cascades on admission delete, so it is not tamper-proof at the database level.</li>
                        </ul>
                    </div>
                </div>
                <div class="col-12">
                    <div class="panel-card">
                        <div class="card-head"><h2 class="card-title">Reproducibility manifest (data lineage)</h2>
                            <button class="btn btn-sm btn-outline-secondary" id="copyManifestBtn"><i class="bi bi-clipboard"></i> Copy JSON</button></div>
                        <div class="table-responsive"><table class="table table-sm data-table mb-0">
                            <thead><tr><th>Artifact</th><th>Purpose</th><th class="text-end">Size</th><th>Modified</th><th>SHA-256</th></tr></thead><tbody id="lineageRows"></tbody></table></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Logs -->
        <div class="tab-pane fade" id="apane-logs" role="tabpanel">
            <div class="panel-card">
                <div class="card-head">
                    <h2 class="card-title">Application log (most recent first)</h2>
                    <div class="d-flex gap-2">
                        <select id="logLevel" class="form-select form-select-sm w-auto" aria-label="Log level">
                            <option value="">All levels</option><option>ERROR</option><option>WARNING</option><option>INFO</option>
                        </select>
                        <button class="btn btn-sm btn-outline-primary" id="logRefreshBtn"><i class="bi bi-arrow-clockwise"></i> Refresh</button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover data-table mb-0" id="logTable">
                        <thead><tr><th>Time (UTC)</th><th>Level</th><th>Status</th><th>Request</th><th>Message</th></tr></thead>
                        <tbody><tr><td colspan="5" class="text-muted text-center py-3">Open this tab to load the log.</td></tr></tbody>
                    </table>
                </div>
                <div class="card-foot small text-muted" id="logMeta"></div>
            </div>
        </div>

        <!-- Config -->
        <div class="tab-pane fade" id="apane-config" role="tabpanel">
            <div class="row g-3" id="configCards"></div>
            <p class="small text-muted mt-3 mb-0">Read-only and redacted: passwords, the API key value and connection strings are never displayed. Change settings in <code>.env</code> and restart.</p>
        </div>
    </div>
<?php
$pageScripts = ['/assets/js/admin.js'];
require __DIR__ . '/partials/shell_end.php';
