<?php

declare(strict_types=1);

/** National benchmark panel. Content is loaded from local tables via /api/benchmarks/*; this view never calls external sites. */
?>
<div class="col-12" id="benchmarkPanel">
    <div class="panel-card p-4 shadow-sm">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <h5 class="fw-bold mb-1"><i class="bi bi-globe-americas me-2 text-primary"></i>National Benchmarks (CMS HRRP &amp; CDC PLACES)</h5>
                <p class="text-muted small mb-0">Public HHS and CDC reference data stored locally. For context only.</p>
            </div>
            <span id="benchmarkFreshness" class="badge bg-secondary">Loading</span>
        </div>

        <div id="benchmarkEmpty" class="alert alert-info d-none mb-3" role="alert">
            No national reference data is loaded yet. An administrator can load it with
            <code>php bin/console.php external:sync</code>. The dashboard never contacts outside sites itself.
        </div>

        <h6 class="fw-bold mt-3">30-day readmission rate: this cohort vs national (CMS HRRP)</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-1" id="hrrpComparisonTable">
                <thead class="table-light">
                <tr>
                    <th>Condition</th>
                    <th class="text-end">This cohort</th>
                    <th class="text-end">National observed</th>
                    <th class="text-end">National risk-adjusted</th>
                    <th class="text-end">Difference</th>
                    <th class="text-end">Hospitals</th>
                </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
        <p class="small text-muted mb-1" id="hrrpCaption"></p>
        <p class="small text-muted mb-4" id="hrrpSource"></p>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
            <h6 class="fw-bold mb-0">Community chronic-condition prevalence (CDC PLACES)</h6>
            <select id="placesStateSelect" class="form-select form-select-sm w-auto" aria-label="State">
                <option value="">United States only</option>
            </select>
        </div>
        <div class="table-responsive mt-2">
            <table class="table table-sm table-bordered align-middle mb-1" id="placesTable">
                <thead class="table-light">
                <tr>
                    <th>Measure</th>
                    <th class="text-end">National</th>
                    <th class="text-end" id="placesStateHeader">State</th>
                    <th class="text-end">Counties</th>
                </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
        <p class="small text-muted mb-1" id="placesCaption"></p>
        <p class="small text-muted mb-0" id="placesSource"></p>
    </div>
</div>
