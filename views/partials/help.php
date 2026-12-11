<?php

declare(strict_types=1);

use App\Domain\Enum\RiskTier;
use App\View\ViewRenderer;

/** Risk-tier bands mirror RiskTier::fromProbability(); keep both in sync. */
$tierBands = [
    ['tier' => RiskTier::LOW,      'range' => 'Below 25%'],
    ['tier' => RiskTier::MODERATE, 'range' => '25% to under 50%'],
    ['tier' => RiskTier::HIGH,     'range' => '50% to under 75%'],
    ['tier' => RiskTier::CRITICAL, 'range' => '75% and above'],
];
?>
<div class="panel-card p-4 shadow-sm help-guide">
    <div class="alert alert-warning d-flex gap-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div>
            <strong>Decision support only.</strong> Scores estimate the chance of a 30-day hospital readmission.
            They do not replace clinical judgment, and the bundled dataset is <strong>synthetic</strong>, so figures
            here are for demonstration and evaluation, not patient care.
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-3">
            <div class="list-group sticky-top help-toc" style="top: 1rem;">
                <a class="list-group-item list-group-item-action" href="#help-start">Quick start</a>
                <a class="list-group-item list-group-item-action" href="#help-kpis">Top KPI strip</a>
                <a class="list-group-item list-group-item-action" href="#help-scoring">Scoring a patient</a>
                <a class="list-group-item list-group-item-action" href="#help-tiers">Risk tiers</a>
                <a class="list-group-item list-group-item-action" href="#help-drivers">Feature drivers</a>
                <a class="list-group-item list-group-item-action" href="#help-batch">Bulk upload</a>
                <a class="list-group-item list-group-item-action" href="#help-readmit">Readmission rate</a>
                <a class="list-group-item list-group-item-action" href="#help-analytics">Cohort &amp; trends</a>
                <a class="list-group-item list-group-item-action" href="#help-benchmarks">National benchmarks</a>
                <a class="list-group-item list-group-item-action" href="#help-models">Model evaluation</a>
                <a class="list-group-item list-group-item-action" href="#help-audit">Audit ledger</a>
                <a class="list-group-item list-group-item-action" href="#help-glossary">Glossary</a>
                <a class="list-group-item list-group-item-action" href="#help-trouble">Troubleshooting</a>
            </div>
        </div>

        <div class="col-lg-9">
            <section id="help-start" class="mb-4">
                <h5 class="fw-bold">Quick start</h5>
                <ol class="mb-0">
                    <li>Open <strong>Real-Time Risk Scoring</strong> and review the pre-filled encounter.</li>
                    <li>Adjust the fields and submit to get a probability, risk tier and care protocol.</li>
                    <li>Check <strong>Prediction Audit Ledger</strong> to see the result recorded.</li>
                    <li>Use <strong>Cohort &amp; Readmission KPIs</strong> for population-level context.</li>
                </ol>
            </section>

            <section id="help-kpis" class="mb-4">
                <h5 class="fw-bold">Top KPI strip</h5>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle">
                        <thead class="table-light"><tr><th>Tile</th><th>Meaning</th></tr></thead>
                        <tbody>
                        <tr><td>Unique Patients</td><td>Distinct patients that have at least one admission on record.</td></tr>
                        <tr><td>Total Admissions</td><td>Inpatient encounters in the warehouse, including ones you score here.</td></tr>
                        <tr><td>30-Day Readmission Rate</td><td>Share of all discharges followed by a readmission within 30 days. See <a href="#help-readmit">how it is measured</a>.</td></tr>
                        <tr><td>Avg Length of Stay</td><td>Mean days from admission to discharge.</td></tr>
                        <tr><td>Avg Charlson Index</td><td>Mean comorbidity burden. Higher means more chronic illness.</td></tr>
                        <tr><td>Scored Encounters</td><td>Predictions saved to the audit ledger.</td></tr>
                        <tr><td>High / Critical Risk</td><td>Scored encounters at or above 50% predicted risk.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section id="help-scoring" class="mb-4">
                <h5 class="fw-bold">Scoring a single patient</h5>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle">
                        <thead class="table-light"><tr><th>Field</th><th>What to enter</th></tr></thead>
                        <tbody>
                        <tr><td>Patient ID</td><td>Your identifier. Repeat IDs link encounters into one patient history, and prior admissions are looked up automatically.</td></tr>
                        <tr><td>Age / Gender</td><td>Age in years (0&ndash;120). Gender is F, M or OTHER.</td></tr>
                        <tr><td>Admission Type</td><td>Emergency, Urgent, Elective or Trauma.</td></tr>
                        <tr><td>Discharge Disposition</td><td>Where the patient goes next: Home, Home Health, SNF, Rehab or AMA (against medical advice).</td></tr>
                        <tr><td>LOS (Days)</td><td>Length of stay in days.</td></tr>
                        <tr><td>Prior Admits (12m)</td><td>Admissions in the previous 12 months.</td></tr>
                        <tr><td>ED Visits (6m)</td><td>Emergency department visits in the previous 6 months.</td></tr>
                        <tr><td>Charlson Index</td><td>Charlson Comorbidity Index score; decimals allowed.</td></tr>
                        <tr><td>ICD-10 Codes</td><td>Comma-separated diagnosis codes, <strong>primary diagnosis first</strong> (for example <code>I50.9, N18.3</code>).</td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="small text-muted mb-0">Invalid values, such as an impossible age or a malformed ICD-10 code, are rejected with a message naming the field.</p>
            </section>

            <section id="help-tiers" class="mb-4">
                <h5 class="fw-bold">Risk tiers and care protocols</h5>
                <p>The ensemble probability is mapped to a tier. Each tier carries a suggested care pathway.</p>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle">
                        <thead class="table-light"><tr><th>Tier</th><th>Predicted risk</th><th>Suggested protocol</th></tr></thead>
                        <tbody>
                        <?php foreach ($tierBands as $band): ?>
                            <tr>
                                <td><span class="badge bg-<?= ViewRenderer::escape($band['tier']->bootstrapVariant()) ?>"><?= ViewRenderer::escape($band['tier']->value) ?></span></td>
                                <td><?= ViewRenderer::escape($band['range']) ?></td>
                                <td><?= ViewRenderer::escape($band['tier']->recommendedProtocol()) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section id="help-drivers" class="mb-4">
                <h5 class="fw-bold">Reading the feature drivers</h5>
                <p class="mb-2">Each score lists the top patient-specific factors. For each factor the model swaps in the typical cohort value and measures how the probability changes.</p>
                <ul class="mb-0">
                    <li>A larger contribution means that factor mattered more for this patient.</li>
                    <li>Drivers explain <em>this score</em>. They are associations in the training data, not proof of cause.</li>
                    <li>The probability breakdown shows XGBoost, LightGBM and CatBoost separately. Close agreement suggests a stable estimate.</li>
                </ul>
            </section>

            <section id="help-batch" class="mb-4">
                <h5 class="fw-bold">Bulk discharge upload</h5>
                <ul class="mb-0">
                    <li>Drag a <strong>CSV or JSON</strong> file onto the dropzone, or click to browse. Maximum <strong>250 records</strong> per run.</li>
                    <li>Use the sample CSV download for the exact layout.</li>
                    <li>CSV columns: <code>patient_id, age, gender, length_of_stay_days, admission_type, discharge_disposition, prior_admissions_count, emergency_visits_count, charlson_comorbidity_index, icd10_codes</code>.</li>
                    <li>Every CSV row must have the same number of columns as the header. Put multiple ICD-10 codes in a quoted cell.</li>
                    <li>Results list each patient with tier and probability, with a summary of tier counts.</li>
                </ul>
            </section>

            <section id="help-readmit" class="mb-4">
                <h5 class="fw-bold">How the 30-day readmission rate is measured</h5>
                <ul class="mb-0">
                    <li>A discharge counts as a readmission when the patient returned to hospital within 30 days.</li>
                    <li>The recorded outcome is used when it is known. Otherwise the system looks for the patient's next admission within 30 days of discharge.</li>
                    <li>Very recent discharges may not have had 30 days to return yet, so the latest months can read lower than they will finally be.</li>
                    <li>The same definition drives the KPI tile, the diagnosis chart, the patient-type chart and the monthly trend, so the numbers agree.</li>
                </ul>
            </section>

            <section id="help-analytics" class="mb-4">
                <h5 class="fw-bold">Cohort and trend charts</h5>
                <ul class="mb-0">
                    <li><strong>Readmission rate by patient type:</strong> use the drop-down to group by age group, admission type, discharge disposition or gender. The label on each bar shows the rate and the number of discharges (n); small groups, such as under-18 patients, vary a lot.</li>
                    <li><strong>Readmission rate by ICD-10 category:</strong> share of discharges in each primary-diagnosis group readmitted within 30 days (window functions in PostgreSQL). Groups are ranked highest first.</li>
                    <li><strong>Risk tier split:</strong> distribution of tiers across encounters you have scored.</li>
                    <li><strong>Monthly volume and trend:</strong> discharges per month (bars) against the 30-day readmission rate (line, second axis).</li>
                    <li>Hover any mark for exact values. Click legend entries to hide or show a series.</li>
                </ul>
            </section>

            <section id="help-benchmarks" class="mb-4">
                <h5 class="fw-bold">National benchmarks (CMS and CDC)</h5>
                <ul class="mb-0">
                    <li>The <strong>National Benchmarks</strong> panel at the bottom of the Cohort tab sets this cohort's readmission rates beside national figures from the CMS Hospital Readmissions Reduction Program, for heart failure, heart attack, COPD and pneumonia.</li>
                    <li><strong>National observed</strong> is readmissions divided by discharges across reporting hospitals. <strong>Risk-adjusted</strong> is CMS's predicted rate after adjusting for patient mix. Both are weighted by discharges, so large hospitals count more than small ones.</li>
                    <li>CMS covers Medicare fee-for-service patients over a multi-year window and only six conditions. Compare as context, not as validation. A large gap on the synthetic cohort mainly reflects how the demo data was generated.</li>
                    <li>The CDC PLACES table shows how common chronic conditions are in communities, nationally or for a chosen state.</li>
                    <li>Neither source contains patient-level data. The badge shows when the data was last loaded. If it says <em>No data loaded</em> or <em>Stale</em>, ask an administrator to run <code>external:sync</code>; the dashboard never contacts outside websites itself.</li>
                </ul>
            </section>

            <section id="help-models" class="mb-4">
                <h5 class="fw-bold">Model evaluation</h5>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle">
                        <thead class="table-light"><tr><th>Metric</th><th>How to read it</th></tr></thead>
                        <tbody>
                        <tr><td>ROC-AUC</td><td>Ability to rank readmitted patients above others. 0.5 is chance, 1.0 is perfect.</td></tr>
                        <tr><td>PR-AUC</td><td>Precision and recall trade-off. Most useful when readmissions are the minority.</td></tr>
                        <tr><td>Brier score</td><td>Accuracy of the probabilities themselves. Lower is better; 0 is perfect.</td></tr>
                        <tr><td>Accuracy / Precision / Recall / F1</td><td>Classification quality at the default 0.5 cut-off. Recall is the share of true readmissions caught.</td></tr>
                        </tbody>
                    </table>
                </div>
                <ul class="mb-0">
                    <li><strong>PCA</strong> condenses continuous acuity and utilization measures. <strong>TruncatedSVD</strong> condenses the ICD-10 comorbidity matrix. Their explained-variance charts show how much information each component keeps.</li>
                    <li><strong>Feature importance</strong> shows which inputs influence the ensemble most overall.</li>
                    <li>The <strong>Synthesize &amp; Retrain</strong> button regenerates the synthetic cohort and retrains the models. It takes a while and replaces the current model files.</li>
                </ul>
            </section>

            <section id="help-audit" class="mb-4">
                <h5 class="fw-bold">Prediction audit ledger</h5>
                <ul class="mb-0">
                    <li>Every score is logged with its probabilities, tier and top driver. Entries are append-only.</li>
                    <li>Shows the most recent 25. Enter a Patient ID and press <strong>Lookup</strong> for that patient's history, or <strong>Recent 25</strong> to reset.</li>
                    <li><strong>Export Audit CSV</strong> in the top bar downloads recent scored encounters.</li>
                </ul>
            </section>

            <section id="help-glossary" class="mb-4">
                <h5 class="fw-bold">Glossary</h5>
                <dl class="row mb-0">
                    <dt class="col-sm-4">30-day readmission</dt><dd class="col-sm-8">Unplanned return to hospital within 30 days of discharge.</dd>
                    <dt class="col-sm-4">ICD-10</dt><dd class="col-sm-8">International diagnosis code set. The first code is the primary diagnosis.</dd>
                    <dt class="col-sm-4">Charlson Index</dt><dd class="col-sm-8">Weighted count of chronic conditions that predicts mortality and resource use.</dd>
                    <dt class="col-sm-4">SNF</dt><dd class="col-sm-8">Skilled nursing facility.</dd>
                    <dt class="col-sm-4">AMA</dt><dd class="col-sm-8">Discharge against medical advice.</dd>
                    <dt class="col-sm-4">Ensemble</dt><dd class="col-sm-8">Weighted average of three models: XGBoost 35%, LightGBM 35%, CatBoost 30%.</dd>
                    <dt class="col-sm-4">3NF</dt><dd class="col-sm-8">Third Normal Form, a database design that stores each fact once.</dd>
                </dl>
            </section>

            <section id="help-trouble" class="mb-0">
                <h5 class="fw-bold">Troubleshooting</h5>
                <ul class="mb-0">
                    <li><strong>Charts are blank or the page looks unstyled:</strong> the page loads Bootstrap and Plotly from a CDN, so it needs internet access.</li>
                    <li><strong>Scoring returns an error:</strong> a field failed validation (422), the model files are missing (502, run <code>ml:train</code>), or the database is down (503). Check <code>/api/health</code>.</li>
                    <li><strong>Scoring returns 401:</strong> the server has an API key configured. Write requests need an <code>X-API-Key</code> or Bearer token.</li>
                    <li><strong>Batch upload rejected:</strong> check for more than 250 records or a CSV row with the wrong number of columns.</li>
                </ul>
            </section>
        </div>
    </div>
</div>
