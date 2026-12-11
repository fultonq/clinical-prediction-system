<?php

declare(strict_types=1);

use App\View\ViewRenderer;

/** @var string $appName */
/** @var string $appEnv */
/** @var array<string, mixed> $overview */
/** @var bool $dbDown */

$kpis = $overview['kpis'] ?? [];
$initialJson = json_encode(
    $overview,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES
);

$shellMode = 'clinical';
$pageTitle = 'Clinical Dashboard';
$initialTab = 'Executive Overview';
$sidebarSections = [
    ['title' => 'Monitor', 'type' => 'tabs', 'items' => [
        ['id' => 'tab-overview',  'target' => '#pane-overview',  'icon' => 'bi-speedometer2',   'label' => 'Executive Overview', 'title' => 'Executive Overview', 'active' => true, 'hash' => 'overview'],
        ['id' => 'tab-analytics', 'target' => '#pane-analytics', 'icon' => 'bi-bar-chart-line', 'label' => 'Cohort & KPIs', 'title' => 'Cohort & Readmission KPIs', 'hash' => 'analytics'],
    ]],
    ['title' => 'Clinical Tools', 'type' => 'tabs', 'items' => [
        ['id' => 'tab-scoring', 'target' => '#pane-scoring', 'icon' => 'bi-activity', 'label' => 'Risk Scoring', 'title' => 'Real-Time Risk Scoring & Explainability', 'hash' => 'scoring'],
        ['id' => 'tab-history', 'target' => '#pane-history', 'icon' => 'bi-clock-history', 'label' => 'Audit Ledger', 'title' => 'Prediction Audit Ledger', 'hash' => 'history'],
    ]],
    ['title' => 'Model Governance', 'type' => 'tabs', 'items' => [
        ['id' => 'tab-models', 'target' => '#pane-models', 'icon' => 'bi-cpu', 'label' => 'Model Evaluation', 'title' => 'PCA / SVD & Ensemble Evaluation', 'hash' => 'models'],
    ]],
    ['title' => 'Support', 'type' => 'tabs', 'items' => [
        ['id' => 'tab-help', 'target' => '#pane-help', 'icon' => 'bi-question-circle', 'label' => 'Help & Guide', 'title' => 'Help & Guide', 'hash' => 'help'],
    ]],
    ['title' => 'Administration', 'type' => 'links', 'items' => [
        ['href' => '/admin', 'icon' => 'bi-sliders', 'label' => 'Admin Console'],
        ['href' => '/api/reports/predictions.csv', 'icon' => 'bi-download', 'label' => 'Export Audit CSV'],
    ]],
];

require __DIR__ . '/partials/shell_start.php';
?>
    <div class="tab-content">
        <!-- TAB 0: Executive Overview (AdminLTE-style home) -->
        <div class="tab-pane fade show active" id="pane-overview" role="tabpanel">
            <?php if (!empty($dbDown)): ?>
            <div class="alert alert-danger d-flex align-items-start gap-2" role="alert" id="dbDownNotice">
                <i class="bi bi-database-x fs-5"></i>
                <div><strong>The clinical database is unreachable.</strong> KPIs and charts are empty until PostgreSQL is available again. The notification bell shows live status.</div>
            </div>
            <?php endif; ?>

            <div class="row g-3 mb-3">
            <div class="col-6 col-lg-3">
                <div class="stat-tile stat-blue">
                    <span class="stat-icon"><i class="bi bi-people-fill"></i></span>
                    <div class="stat-body">
                        <div class="stat-label">Unique Patients</div>
                        <div class="stat-value" id="kpiTotalPatients"><?= number_format((int) ($kpis['total_patients'] ?? 0)) ?></div>
                        <div class="stat-sub">In the 3NF patient master</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-tile stat-cyan">
                    <span class="stat-icon"><i class="bi bi-hospital-fill"></i></span>
                    <div class="stat-body">
                        <div class="stat-label">Admissions</div>
                        <div class="stat-value" id="kpiTotalAdmissions"><?= number_format((int) ($kpis['total_admissions'] ?? 0)) ?></div>
                        <div class="stat-sub">Encounters recorded</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-tile stat-red">
                    <span class="stat-icon"><i class="bi bi-arrow-repeat"></i></span>
                    <div class="stat-body">
                        <div class="stat-label">30-Day Readmission</div>
                        <div class="stat-value" id="kpiReadmissionRate"><?= number_format((float) ($kpis['readmission_rate_pct'] ?? 0), 1) . '%' ?></div>
                        <div class="stat-sub">Of all discharges</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-tile stat-teal">
                    <span class="stat-icon"><i class="bi bi-calendar-week"></i></span>
                    <div class="stat-body">
                        <div class="stat-label">Avg Length of Stay</div>
                        <div class="stat-value" id="kpiAvgLos"><?= number_format((float) ($kpis['avg_length_of_stay'] ?? 0), 1) . 'd' ?></div>
                        <div class="stat-sub">Admission to discharge</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-4">
                <div class="stat-tile stat-purple">
                    <span class="stat-icon"><i class="bi bi-clipboard2-pulse-fill"></i></span>
                    <div class="stat-body">
                        <div class="stat-label">Avg Charlson Index</div>
                        <div class="stat-value" id="kpiAvgCharlson"><?= number_format((float) ($kpis['avg_charlson_index'] ?? 0), 2) ?></div>
                        <div class="stat-sub">Comorbidity burden</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-4">
                <div class="stat-tile stat-green">
                    <span class="stat-icon"><i class="bi bi-lightning-charge-fill"></i></span>
                    <div class="stat-body">
                        <div class="stat-label">Scored Encounters</div>
                        <div class="stat-value" id="kpiTotalPredictions"><?= number_format((int) ($kpis['total_predictions'] ?? 0)) ?></div>
                        <div class="stat-sub">In the audit ledger</div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-lg-4">
                <div class="stat-tile stat-orange">
                    <span class="stat-icon"><i class="bi bi-exclamation-triangle-fill"></i></span>
                    <div class="stat-body">
                        <div class="stat-label">High / Critical Risk</div>
                        <div class="stat-value" id="kpiHighRisk"><?= number_format((int) ($kpis['high_risk_count'] ?? 0)) ?></div>
                        <div class="stat-sub">Needs care follow-up</div>
                    </div>
                </div>
            </div>
            </div>

            <div class="row g-3">
                <!-- Left rail: key insights + active alerts (generated from current data only; no external AI service) -->
                <div class="col-xl-3 col-lg-4 d-flex flex-column gap-3">
                    <div class="panel-card insight-card">
                        <div class="card-head">
                            <h2 class="card-title"><i class="bi bi-stars me-2 text-primary"></i>Key Insights</h2>
                            <span class="badge text-bg-light border" title="Rules applied to the figures on this page; no external AI service is used">Auto-generated</span>
                        </div>
                        <ul class="insight-list" id="ovInsights">
                            <li class="text-muted">Loading insights…</li>
                        </ul>
                        <div class="card-foot small text-muted">Summaries describe the displayed data. They are not clinical recommendations.</div>
                    </div>

                    <div class="panel-card">
                        <div class="card-head">
                            <h2 class="card-title"><i class="bi bi-bell me-2 text-warning"></i>Active Alerts</h2>
                            <a href="#" class="small" id="ovAlertsOpenBell">Open center</a>
                        </div>
                        <ul class="alert-mini-list" id="ovAlertsList"><li class="text-muted small">Loading…</li></ul>
                    </div>
                </div>

                <div class="col-xl-9 col-lg-8">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="panel-card h-100">
                                <div class="card-head"><h2 class="card-title">Readmissions Over Time</h2><span class="small text-muted" title="Months with very few discharges are omitted because their rates are unreliable">Complete months only</span></div>
                                <div id="ovTrendChart" class="chart-box"></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="panel-card h-100">
                                <div class="card-head"><h2 class="card-title">Readmission Rate by Age Group</h2></div>
                                <div id="ovSegmentChart" class="chart-box"></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="panel-card h-100">
                                <div class="card-head"><h2 class="card-title">Readmission Rate by Diagnosis</h2></div>
                                <div id="ovCohortChart" class="chart-box"></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="panel-card h-100">
                                <div class="card-head"><h2 class="card-title">Scored Cohort Risk Tiers</h2></div>
                                <div id="ovTierChart" class="chart-box"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="panel-card">
                        <div class="card-head">
                            <h2 class="card-title"><i class="bi bi-clock-history me-2 text-primary"></i>Recently Scored Encounters</h2>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="ovOpenLedger">Open audit ledger</button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 data-table" id="ovRecentTable">
                                <thead>
                                <tr><th>Patient</th><th>Primary ICD-10</th><th>Risk</th><th>Tier</th><th>Top driver</th><th>Scored</th></tr>
                                </thead>
                                <tbody><tr><td colspan="6" class="text-muted text-center py-3">Loading…</td></tr></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 1: Real-Time Risk Scoring & Local Explainability -->
        <div class="tab-pane fade" id="pane-scoring" role="tabpanel">
            <div class="row g-4">
                <!-- Left Column: Single Intake + Bulk CSV/JSON Upload -->
                <div class="col-lg-5 d-flex flex-column gap-4">
                    <div class="panel-card p-4 shadow-sm">
                        <h5 class="fw-bold mb-3"><i class="bi bi-person-lines-fill me-2 text-primary"></i>Encounter Risk Intake</h5>
                        <div id="formErrorAlert" class="alert alert-danger d-none" role="alert"></div>

                        <form id="singlePredictionForm" class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Patient ID</label>
                                <input type="text" class="form-control" name="patient_id" value="PAT-20489" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Age</label>
                                <input type="number" class="form-control" name="age" min="0" max="120" value="72" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Gender</label>
                                <select class="form-select" name="gender">
                                    <option value="F" selected>Female</option>
                                    <option value="M">Male</option>
                                    <option value="OTHER">Other</option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Admission Type</label>
                                <select class="form-select" name="admission_type">
                                    <option value="EMERGENCY" selected>Emergency</option>
                                    <option value="URGENT">Urgent</option>
                                    <option value="ELECTIVE">Elective</option>
                                    <option value="TRAUMA">Trauma</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Discharge Disposition</label>
                                <select class="form-select" name="discharge_disposition">
                                    <option value="HOME">Home (Self Care)</option>
                                    <option value="HOME_HEALTH" selected>Home Health Services</option>
                                    <option value="SNF">Skilled Nursing Facility (SNF)</option>
                                    <option value="REHAB">Inpatient Rehab</option>
                                    <option value="AMA">Against Medical Advice (AMA)</option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label fw-semibold">LOS (Days)</label>
                                <input type="number" class="form-control" name="length_of_stay_days" min="0" max="365" value="7" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Prior Admits (12m)</label>
                                <input type="number" class="form-control" name="prior_admissions_count" min="0" max="50" value="2" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">ED Visits (6m)</label>
                                <input type="number" class="form-control" name="emergency_visits_count" min="0" max="50" value="1" required>
                            </div>

                            <div class="col-md-5">
                                <label class="form-label fw-semibold">Charlson Index</label>
                                <input type="number" step="0.1" class="form-control" name="charlson_comorbidity_index" min="0" max="35" value="5.2" required>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label fw-semibold">ICD-10 Codes (Primary First)</label>
                                <input type="text" class="form-control" name="icd10_codes" value="I50.9, N18.3, E11.9" required>
                            </div>

                            <div class="col-12 pt-2 d-flex gap-2">
                                <button type="submit" id="scoreSubmitBtn" class="btn btn-primary fw-semibold flex-grow-1">
                                    <i class="bi bi-lightning-charge-fill me-1"></i>Score &amp; Persist Encounter
                                </button>
                                <button type="button" id="presetHighRiskBtn" class="btn btn-outline-secondary" title="Load high-acuity CHF + Sepsis scenario">
                                    High-Risk Preset
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Bulk CSV / JSON Discharge Upload Widget -->
                    <div class="panel-card p-4 shadow-sm">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="fw-bold mb-0"><i class="bi bi-file-earmark-spreadsheet me-2 text-teal"></i>Bulk Discharge Upload (CSV / JSON)</h5>
                            <span class="badge bg-light text-dark border">Max 250 rows</span>
                        </div>
                        <p class="text-muted small mb-3">
                            Score daily unit discharge rosters in a single vectorized ensemble call and persist all encounters to PostgreSQL.
                        </p>

                        <div id="batchErrorAlert" class="alert alert-danger d-none small" role="alert"></div>

                        <div id="batchDropzone" class="batch-dropzone mb-3" tabindex="0" role="button" aria-label="Upload CSV or JSON discharge file">
                            <i class="bi bi-cloud-arrow-up fs-2 text-primary d-block mb-1"></i>
                            <div class="fw-semibold" id="batchFileLabel">Drop <code>.csv</code> or <code>.json</code> discharge file here, or click to browse</div>
                            <div class="text-muted small mt-1">Columns: <code>patient_id, age, gender, length_of_stay_days, admission_type, discharge_disposition, prior_admissions_count, emergency_visits_count, charlson_comorbidity_index, icd10_codes</code></div>
                            <input type="file" id="batchFileInput" class="d-none" accept=".csv,.json,text/csv,application/json">
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div class="btn-group btn-group-sm" role="group" aria-label="Sample Templates">
                                <button type="button" id="downloadSampleCsvBtn" class="btn btn-outline-secondary">
                                    <i class="bi bi-filetype-csv me-1"></i>Sample CSV
                                </button>
                                <button type="button" id="downloadSampleJsonBtn" class="btn btn-outline-secondary">
                                    <i class="bi bi-filetype-json me-1"></i>Sample JSON
                                </button>
                            </div>

                            <button type="button" id="submitBatchBtn" class="btn btn-dark fw-semibold" disabled>
                                <i class="bi bi-layers-fill me-1"></i>Score Batch (<span id="batchReadyCount">0</span>)
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Single Assessment + Batch Results Panel -->
                <div class="col-lg-7 d-flex flex-column gap-4">
                    <div class="panel-card p-4 shadow-sm">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0"><i class="bi bi-shield-exclamation me-2 text-primary"></i>Ensemble Risk Assessment &amp; Feature Drivers</h5>
                            <span id="resultRiskBadge" class="badge fs-6 bg-secondary">AWAITING ENCOUNTER</span>
                        </div>

                        <div id="protocolAlert" class="alert alert-light border mb-3">
                            Submit a patient admission on the left to execute 3NF persistence and PCA/SVD + XGBoost/LightGBM/CatBoost scoring.
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="border rounded p-2">
                                    <div class="small fw-bold text-muted px-2 pt-1">BASE MODEL PROBABILITY BREAKDOWN</div>
                                    <div id="modelBreakdownChart" style="height: 270px;"></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="border rounded p-2">
                                    <div class="small fw-bold text-muted px-2 pt-1">LOCAL CLINICAL RISK DRIVERS (DELTA PROB)</div>
                                    <div id="featureDriversChart" style="height: 270px;"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Batch Scoring Summary & Interactive Cohort Table -->
                    <div id="batchResultsCard" class="panel-card p-4 shadow-sm d-none">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <h5 class="fw-bold mb-0"><i class="bi bi-stack me-2 text-primary"></i>Batch Discharge Scoring Results</h5>
                            <div class="d-flex gap-2 small">
                                <span class="badge bg-primary" id="batchProcessedBadge">0 Scored</span>
                                <span class="badge bg-info text-dark" id="batchMeanRiskBadge">Mean Risk: 0.0%</span>
                                <span class="badge bg-danger" id="batchCriticalBadge">0 High/Critical</span>
                            </div>
                        </div>

                        <div id="batchDistributionChart" style="height: 230px;" class="mb-3"></div>

                        <div class="table-responsive batch-results-scroll border rounded">
                            <table class="table table-sm table-hover align-middle mb-0" id="batchResultsTable">
                                <thead class="table-light sticky-top">
                                <tr>
                                    <th>Patient ID</th>
                                    <th>Adm #</th>
                                    <th>Readmission Risk</th>
                                    <th>Tier</th>
                                    <th>Primary Driver</th>
                                    <th>Protocol Action</th>
                                </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: 3NF Cohort & Window Function Analytics -->
        <div class="tab-pane fade" id="pane-analytics" role="tabpanel">
            <div class="row g-4">
                <div class="col-12">
                    <div class="panel-card" id="windowsCard">
                        <div class="card-head">
                            <div>
                                <h2 class="card-title"><i class="bi bi-calendar2-range me-2 text-primary"></i>Longitudinal Readmission Windows</h2>
                                <div class="small text-muted">Return admission within N days of discharge, derived from each patient's admission timeline.</div>
                            </div>
                            <div class="btn-group btn-group-sm btn-group-windows" role="group" aria-label="Follow-up window">
                                <input type="radio" class="btn-check" name="rwWindow" id="rw30" value="30" checked><label class="btn btn-outline-primary" for="rw30">30 days</label>
                                <input type="radio" class="btn-check" name="rwWindow" id="rw60" value="60"><label class="btn btn-outline-primary" for="rw60">60 days</label>
                                <input type="radio" class="btn-check" name="rwWindow" id="rw90" value="90"><label class="btn btn-outline-primary" for="rw90">90 days</label>
                            </div>
                        </div>
                        <div class="row g-0">
                            <div class="col-lg-7"><div id="rwChart" class="chart-box"></div></div>
                            <div class="col-lg-5 p-3 border-start">
                                <table class="table table-sm kv-table mb-2">
                                    <tbody>
                                    <tr><th>Rate for selected window</th><td class="fw-bold fs-5" id="rwRate">&ndash;</td></tr>
                                    <tr><th>Eligible discharges</th><td id="rwEligible">&ndash;</td></tr>
                                    <tr><th>Readmitted</th><td id="rwReadmitted">&ndash;</td></tr>
                                    <tr><th>Excluded (window still open)</th><td id="rwCensored">&ndash;</td></tr>
                                    <tr><th>Data cut-off</th><td id="rwCutoff">&ndash;</td></tr>
                                    </tbody>
                                </table>
                                <div id="rwQuality" class="alert alert-warning small d-none mb-0" role="alert"></div>
                                <p class="small text-muted mt-2 mb-0" id="rwMethod"></p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="panel-card p-4 shadow-sm">
                        <h5 class="fw-bold mb-1">30-Day Readmission Rate by Primary ICD-10 Category</h5>
                        <p class="text-muted small mb-3">Uses the recorded 30-day outcome when known, otherwise a return admission found with PostgreSQL <code>LEAD() OVER (PARTITION BY patient_id ORDER BY admit_date)</code>.</p>
                        <div id="cohortReadmissionChart" class="plotly-container"></div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="panel-card p-4 shadow-sm h-100">
                        <h5 class="fw-bold mb-1">Scored Cohort Risk Tier Split</h5>
                        <p class="text-muted small mb-3">Distribution across clinical intervention tiers.</p>
                        <div id="riskTierDonutChart" class="plotly-container"></div>
                    </div>
                </div>
                <div class="col-12">
                    <div class="panel-card p-4 shadow-sm">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-2">
                            <div>
                                <h5 class="fw-bold mb-1">30-Day Readmission Rate by Patient Type</h5>
                                <p class="text-muted small mb-0">Share of discharges followed by a readmission within 30 days. Choose how to group patients.</p>
                            </div>
                            <select id="segmentDimensionSelect" class="form-select form-select-sm w-auto" aria-label="Patient grouping">
                                <option value="age_band" selected>Age group</option>
                                <option value="admission_type">Admission type</option>
                                <option value="discharge_disposition">Discharge disposition</option>
                                <option value="gender">Gender</option>
                            </select>
                        </div>
                        <div id="segmentReadmissionChart" style="height: 320px;"></div>
                    </div>
                </div>
                <div class="col-12">
                    <div class="panel-card p-4 shadow-sm">
                        <h5 class="fw-bold mb-1">Monthly Discharge Volume &amp; 30-Day Readmission Trend</h5>
                        <div id="monthlyTrendChart" style="height: 300px;"></div>
                    </div>
                </div>
                <?php require __DIR__ . '/partials/benchmarks.php'; ?>
            </div>
        </div>

        <!-- TAB 3: PCA / SVD & Gradient Boosting Evaluation -->
        <div class="tab-pane fade" id="pane-models" role="tabpanel">
            <div class="panel-card p-4 shadow-sm mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                    <div>
                        <h5 class="fw-bold mb-1">Ensemble Validation Metrics &amp; Dimensionality Reduction</h5>
                        <p class="text-muted small mb-0" id="modelVersionSubtitle">Loaded from <code>data/model_evaluation.json</code></p>
                    </div>
                    <button type="button" id="retrainPipelineBtn" class="btn btn-outline-primary fw-semibold">
                        <i class="bi bi-arrow-repeat me-1"></i>Synthesize 29k &amp; Retrain Ensemble
                    </button>
                </div>

                <div class="table-responsive mb-4">
                    <table class="table table-bordered table-hover align-middle mb-0" id="modelMetricsTable">
                        <thead class="table-light">
                        <tr>
                            <th>Classifier</th>
                            <th>ROC-AUC</th>
                            <th>PR-AUC</th>
                            <th>Brier Score</th>
                            <th>Accuracy</th>
                            <th>Precision</th>
                            <th>Recall</th>
                            <th>F1 Score</th>
                        </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>

                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="border rounded p-3">
                            <h6 class="fw-bold">PCA (Clinical Acuity) &amp; TruncatedSVD (ICD-10 Matrix) Explained Variance</h6>
                            <div id="dimReductionChart" style="height: 330px;"></div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="border rounded p-3">
                            <h6 class="fw-bold">Weighted Ensemble Global Feature Importance (Top 12)</h6>
                            <div id="globalImportanceChart" style="height: 330px;"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 4: Prediction Audit Ledger & Patient Lookup -->
        <div class="tab-pane fade" id="pane-history" role="tabpanel">
            <div class="panel-card p-4 shadow-sm">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                    <h5 class="fw-bold mb-0">Immutable PostgreSQL Prediction Audit Ledger</h5>
                    <div class="d-flex gap-2">
                        <input type="text" id="patientSearchInput" class="form-control form-control-sm" placeholder="Filter by Patient ID (e.g. PAT-20489)">
                        <button type="button" id="patientSearchBtn" class="btn btn-sm btn-primary">Lookup</button>
                        <button type="button" id="resetHistoryBtn" class="btn btn-sm btn-outline-secondary">Recent 25</button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle" id="auditLedgerTable">
                        <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Patient ID</th>
                            <th>Primary ICD-10</th>
                            <th>Ensemble Risk</th>
                            <th>Tier</th>
                            <th>XGB / LGB / CAT</th>
                            <th>Top Clinical Driver</th>
                            <th>Scored At</th>
                        </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 5: Help & Guide -->
        <div class="tab-pane fade" id="pane-help" role="tabpanel">
            <?php require __DIR__ . '/partials/help.php'; ?>
        </div>
    </div>
<?php
$inlineScript = 'window.__DHHS_INITIAL_STATE__ = ' . $initialJson . ';';
$pageScripts = ['/assets/js/dashboard.js', '/assets/js/benchmarks.js', '/assets/js/overview.js', '/assets/js/windows.js'];
require __DIR__ . '/partials/shell_end.php';
