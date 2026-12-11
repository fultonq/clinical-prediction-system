(() => {
    'use strict';

    const state = window.__DHHS_INITIAL_STATE__ || {};
    const plotConfig = { responsive: true, displayModeBar: false };

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderCohortChart(cohorts) {
        const el = document.getElementById('cohortReadmissionChart');
        if (!el) return;

        if (!Array.isArray(cohorts) || cohorts.length === 0) {
            el.innerHTML = '<div class="text-muted p-4 text-center">No 3NF admission cohorts recorded yet. Score encounters or run batch ingestion to populate.</div>';
            return;
        }

        Plotly.newPlot(el, [{
            x: cohorts.map(c => `${c.category_code} (${c.category_description})`),
            y: cohorts.map(c => parseFloat(c.readmission_rate_pct || 0)),
            text: cohorts.map(c => `${c.readmission_rate_pct}% (n=${c.total_discharges})`),
            textposition: 'outside',
            type: 'bar',
            marker: { color: '#0f2942' }
        }], {
            margin: { t: 25, b: 110, l: 55, r: 20 },
            yaxis: { title: '30-Day Readmission Rate (%)', rangemode: 'tozero' },
            xaxis: { tickangle: -25 }
        }, plotConfig);
    }

    function renderTierDonut(tiers) {
        const el = document.getElementById('riskTierDonutChart');
        if (!el) return;

        if (!Array.isArray(tiers) || tiers.length === 0) {
            el.innerHTML = '<div class="text-muted p-4 text-center">No scored encounters yet.</div>';
            return;
        }

        const colorMap = {
            CRITICAL: '#dc2626',
            HIGH: '#d97706',
            MODERATE: '#0284c7',
            LOW: '#059669'
        };

        Plotly.newPlot(el, [{
            labels: tiers.map(t => t.risk_tier),
            values: tiers.map(t => parseInt(t.prediction_count, 10)),
            type: 'pie',
            hole: 0.48,
            marker: {
                colors: tiers.map(t => colorMap[t.risk_tier] || '#64748b')
            }
        }], {
            margin: { t: 20, b: 20, l: 20, r: 20 },
            showlegend: true
        }, plotConfig);
    }

    function renderMonthlyTrend(trend) {
        const el = document.getElementById('monthlyTrendChart');
        if (!el) return;

        if (!Array.isArray(trend) || trend.length === 0) {
            el.innerHTML = '<div class="text-muted p-4 text-center">Insufficient multi-month discharge history.</div>';
            return;
        }

        Plotly.newPlot(el, [
            {
                x: trend.map(r => r.month_label),
                y: trend.map(r => parseInt(r.total_discharges, 10)),
                name: 'Total Discharges',
                type: 'bar',
                marker: { color: '#cbd5e1' }
            },
            {
                x: trend.map(r => r.month_label),
                y: trend.map(r => parseFloat(r.readmission_rate_pct || 0)),
                name: '30-Day Readmission (%)',
                type: 'scatter',
                mode: 'lines+markers',
                yaxis: 'y2',
                line: { color: '#0d9488', width: 3 }
            }
        ], {
            margin: { t: 20, b: 45, l: 55, r: 55 },
            yaxis: { title: 'Discharges' },
            yaxis2: { title: 'Readmission (%)', overlaying: 'y', side: 'right', rangemode: 'tozero' },
            legend: { orientation: 'h', y: 1.12 }
        }, plotConfig);
    }

    function renderSinglePredictionResult(pred) {
        const badge = document.getElementById('resultRiskBadge');
        const alertBox = document.getElementById('protocolAlert');
        const tier = pred.risk_tier || 'LOW';

        badge.className = `badge fs-6 risk-badge-${tier}`;
        badge.textContent = `${tier} RISK — ${(pred.ensemble_probability * 100).toFixed(2)}%`;

        alertBox.className = 'alert alert-secondary border mb-3';
        alertBox.innerHTML = `
            <div class="fw-bold mb-1">Clinical Care Protocol (Admission #${escapeHtml(pred.admission_id)} | Patient ${escapeHtml(pred.patient_id)}):</div>
            <div>${escapeHtml(pred.recommended_protocol)}</div>
        `;

        const breakdown = pred.model_breakdown || {};
        Plotly.newPlot('modelBreakdownChart', [{
            x: ['XGBoost', 'LightGBM', 'CatBoost', 'Ensemble'],
            y: [
                (breakdown.xgboost || 0) * 100,
                (breakdown.lightgbm || 0) * 100,
                (breakdown.catboost || 0) * 100,
                (pred.ensemble_probability || 0) * 100
            ],
            type: 'bar',
            marker: { color: ['#3b82f6', '#0ea5e9', '#14b8a6', '#0f2942'] }
        }], {
            margin: { t: 15, b: 40, l: 45, r: 15 },
            yaxis: { title: 'Probability (%)', range: [0, 100] }
        }, plotConfig);

        const drivers = Array.isArray(pred.top_feature_drivers) ? [...pred.top_feature_drivers].reverse() : [];
        Plotly.newPlot('featureDriversChart', [{
            y: drivers.map(d => d.feature),
            x: drivers.map(d => d.contribution),
            type: 'bar',
            orientation: 'h',
            marker: {
                color: drivers.map(d => d.contribution >= 0 ? '#dc2626' : '#059669')
            }
        }], {
            margin: { t: 15, b: 40, l: 165, r: 15 },
            xaxis: { title: 'Risk Shift vs. Baseline' }
        }, plotConfig);
    }

    function renderModelEvaluation(evalData) {
        const tbody = document.querySelector('#modelMetricsTable tbody');
        const subtitle = document.getElementById('modelVersionSubtitle');
        if (!tbody) return;

        if (!evalData || !evalData.available) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-3">Model evaluation artifact not found. Click "Synthesize 29k & Retrain Ensemble" above.</td></tr>';
            return;
        }

        const cv = evalData.cross_validation_3fold || {};
        subtitle.textContent = `Version: ${evalData.model_version} | 3-Fold CV ROC-AUC: ${cv.mean_roc_auc} (±${cv.std_roc_auc}) | Engineered Features: ${evalData.dataset_summary?.engineered_feature_count}`;

        const order = ['ensemble', 'xgboost', 'lightgbm', 'catboost'];
        const metrics = evalData.validation_metrics || {};
        tbody.innerHTML = order.map(key => {
            const m = metrics[key];
            if (!m) return '';
            const highlight = key === 'ensemble' ? 'table-primary fw-bold' : '';
            return `
                <tr class="${highlight}">
                    <td class="text-uppercase">${escapeHtml(key)}</td>
                    <td>${m.roc_auc}</td>
                    <td>${m.pr_auc}</td>
                    <td>${m.brier_score}</td>
                    <td>${m.accuracy}</td>
                    <td>${m.precision}</td>
                    <td>${m.recall}</td>
                    <td>${m.f1_score}</td>
                </tr>
            `;
        }).join('');

        const dr = evalData.dimensionality_reduction || {};
        const pcaVar = (dr.pca_explained_variance_ratio || []).map(v => +(v * 100).toFixed(2));
        const svdVar = (dr.svd_explained_variance_ratio || []).map(v => +(v * 100).toFixed(2));

        Plotly.newPlot('dimReductionChart', [
            {
                x: pcaVar.map((_, i) => `PCA-${i + 1}`),
                y: pcaVar,
                name: `PCA Clinical (${((dr.pca_cumulative_variance || 0) * 100).toFixed(1)}% cum.)`,
                type: 'bar',
                marker: { color: '#0f2942' }
            },
            {
                x: svdVar.map((_, i) => `SVD-${i + 1}`),
                y: svdVar,
                name: `TruncatedSVD ICD-10 (${((dr.svd_cumulative_variance || 0) * 100).toFixed(1)}% cum.)`,
                type: 'bar',
                marker: { color: '#0d9488' }
            }
        ], {
            margin: { t: 20, b: 45, l: 50, r: 15 },
            yaxis: { title: 'Explained Variance (%)' },
            legend: { orientation: 'h', y: 1.15 }
        }, plotConfig);

        const imp = [...(evalData.global_feature_importance || [])].reverse();
        Plotly.newPlot('globalImportanceChart', [{
            y: imp.map(item => item.feature),
            x: imp.map(item => item.importance),
            type: 'bar',
            orientation: 'h',
            marker: { color: '#2563eb' }
        }], {
            margin: { t: 15, b: 40, l: 185, r: 15 },
            xaxis: { title: 'Normalized Gain Importance' }
        }, plotConfig);
    }

    function renderAuditTable(rows) {
        const tbody = document.querySelector('#auditLedgerTable tbody');
        if (!tbody) return;

        if (!Array.isArray(rows) || rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-3">No prediction audit records found.</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map(r => {
            const drivers = Array.isArray(r.top_feature_drivers) ? r.top_feature_drivers : [];
            const topDriver = drivers[0]
                ? `${escapeHtml(drivers[0].feature)} (${drivers[0].contribution >= 0 ? '+' : ''}${Number(drivers[0].contribution).toFixed(3)})`
                : 'N/A';
            const probPct = (parseFloat(r.ensemble_probability || 0) * 100).toFixed(2);
            const models = `${Number(r.xgboost_probability).toFixed(2)} / ${Number(r.lightgbm_probability).toFixed(2)} / ${Number(r.catboost_probability).toFixed(2)}`;

            return `
                <tr>
                    <td>#${escapeHtml(r.prediction_id)}</td>
                    <td class="fw-semibold">${escapeHtml(r.patient_id)}</td>
                    <td>${escapeHtml(r.primary_icd10 || 'N/A')} <small class="text-muted">${escapeHtml(r.category_description || '')}</small></td>
                    <td class="fw-bold">${probPct}%</td>
                    <td><span class="badge risk-badge-${escapeHtml(r.risk_tier)}">${escapeHtml(r.risk_tier)}</span></td>
                    <td><code>${models}</code></td>
                    <td>${topDriver}</td>
                    <td><small>${escapeHtml(r.scored_at)}</small></td>
                </tr>
            `;
        }).join('');
    }

    async function refreshAllDashboardData() {
        const res = await fetch('/api/analytics/overview');
        const json = await res.json();
        if (json.status !== 'success') return;

        const d = json.data;
        const k = d.kpis || {};
        document.getElementById('kpiTotalPatients').textContent = Number(k.total_patients || 0).toLocaleString();
        document.getElementById('kpiTotalAdmissions').textContent = Number(k.total_admissions || 0).toLocaleString();
        document.getElementById('kpiAvgLos').textContent = `${Number(k.avg_length_of_stay || 0).toFixed(1)}d`;
        document.getElementById('kpiAvgCharlson').textContent = Number(k.avg_charlson_index || 0).toFixed(2);
        document.getElementById('kpiTotalPredictions').textContent = Number(k.total_predictions || 0).toLocaleString();
        document.getElementById('kpiHighRisk').textContent = Number(k.high_risk_count || 0).toLocaleString();

        segmentRates = d.segment_rates || segmentRates;
        renderSegmentChart();
        document.getElementById('kpiReadmissionRate').textContent = `${Number(k.readmission_rate_pct || 0).toFixed(1)}%`;
        renderCohortChart(d.cohort_rates);
        renderTierDonut(d.tier_distribution);
        renderMonthlyTrend(d.monthly_trend);
        renderModelEvaluation(d.model_evaluation);
        renderAuditTable(d.recent_predictions);
        window.DHHS_Overview?.render(d);
    }

    const segmentLabels = {
        age_band: 'Age group',
        admission_type: 'Admission type',
        discharge_disposition: 'Discharge disposition',
        gender: 'Gender'
    };
    let segmentRates = state.segment_rates || {};

    function renderSegmentChart() {
        const el = document.getElementById('segmentReadmissionChart');
        if (!el) return;
        const dimension = document.getElementById('segmentDimensionSelect')?.value || 'age_band';
        const rows = segmentRates[dimension];

        if (!Array.isArray(rows) || rows.length === 0) {
            el.innerHTML = '<div class="text-muted p-4 text-center">No admissions recorded yet.</div>';
            return;
        }

        const ageOrder = ['Under 18', '18-44', '45-64', '65-79', '80+'];
        const sorted = dimension === 'age_band'
            ? [...rows].sort((a, b) => ageOrder.indexOf(a.segment) - ageOrder.indexOf(b.segment))
            : rows;

        Plotly.newPlot(el, [{
            x: sorted.map(r => String(r.segment).replace(/_/g, ' ')),
            y: sorted.map(r => parseFloat(r.readmission_rate_pct || 0)),
            text: sorted.map(r => `${r.readmission_rate_pct}% (n=${Number(r.total_discharges).toLocaleString()})`),
            textposition: 'outside',
            type: 'bar',
            marker: { color: '#0f766e' },
            hovertemplate: '%{x}<br>%{y:.2f}% readmitted<extra></extra>'
        }], {
            margin: { t: 25, b: 60, l: 55, r: 20 },
            xaxis: { title: segmentLabels[dimension] || '' },
            yaxis: { title: '30-Day Readmission Rate (%)', rangemode: 'tozero' }
        }, plotConfig);
    }

    document.getElementById('segmentDimensionSelect')?.addEventListener('change', renderSegmentChart);
    document.getElementById('tab-analytics')?.addEventListener('shown.bs.tab', () => {
        // Plotly needs a visible container to size correctly.
        renderSegmentChart();
    });

    // Initialize charts from SSR payload
    renderCohortChart(state.cohort_rates);
    renderSegmentChart();
    renderTierDonut(state.tier_distribution);
    renderMonthlyTrend(state.monthly_trend);
    renderModelEvaluation(state.model_evaluation);
    renderAuditTable(state.recent_predictions);

    // Resize Plotly charts when Bootstrap tabs become visible
    document.querySelectorAll('button[data-bs-toggle="pill"]').forEach(btn => {
        btn.addEventListener('shown.bs.tab', () => {
            window.dispatchEvent(new Event('resize'));
        });
    });

    // High-risk scenario preset button
    document.getElementById('presetHighRiskBtn')?.addEventListener('click', () => {
        const form = document.getElementById('singlePredictionForm');
        form.patient_id.value = `PAT-HR-${Math.floor(1000 + Math.random() * 9000)}`;
        form.age.value = 79;
        form.gender.value = 'M';
        form.admission_type.value = 'EMERGENCY';
        form.discharge_disposition.value = 'SNF';
        form.length_of_stay_days.value = 12;
        form.prior_admissions_count.value = 4;
        form.emergency_visits_count.value = 3;
        form.charlson_comorbidity_index.value = 8.5;
        form.icd10_codes.value = 'I50.9, A41.9, N18.3, J44.1';
    });

    // Single patient scoring form handler
    document.getElementById('singlePredictionForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const form = e.target;
        const submitBtn = document.getElementById('scoreSubmitBtn');
        const errAlert = document.getElementById('formErrorAlert');

        errAlert.classList.add('d-none');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Scoring...';

        const fd = new FormData(form);
        const payload = Object.fromEntries(fd.entries());
        payload.icd10_codes = String(payload.icd10_codes || '')
            .split(',')
            .map(s => s.trim())
            .filter(Boolean);

        try {
            const res = await fetch('/api/predictions', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();

            if (!res.ok || data.status !== 'success') {
                const details = data.errors ? Object.values(data.errors).join(' ') : (data.message || 'Scoring failed.');
                errAlert.textContent = details;
                errAlert.classList.remove('d-none');
                return;
            }

            renderSinglePredictionResult(data.prediction);
            await refreshAllDashboardData();
        } catch (err) {
            errAlert.textContent = 'Network or server error while contacting prediction service.';
            errAlert.classList.remove('d-none');
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="bi bi-lightning-charge-fill me-1"></i>Score & Persist Encounter';
        }
    });

    // Retrain ML pipeline handler
    document.getElementById('retrainPipelineBtn')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Training Ensemble...';

        try {
            const res = await fetch('/api/pipeline/retrain', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ rows: 29000 })
            });
            const data = await res.json();
            if (res.ok && data.status === 'success') {
                await refreshAllDashboardData();
            } else {
                alert(data.message || 'Retraining failed.');
            }
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i>Synthesize 29k & Retrain Ensemble';
        }
    });

    // Patient audit history search
    document.getElementById('patientSearchBtn')?.addEventListener('click', async () => {
        const pid = document.getElementById('patientSearchInput').value.trim();
        if (!pid) return;
        const res = await fetch(`/api/patients/${encodeURIComponent(pid)}/predictions`);
        const json = await res.json();
        if (json.status === 'success') {
            renderAuditTable(json.history);
        }
    });

    document.getElementById('resetHistoryBtn')?.addEventListener('click', async () => {
        document.getElementById('patientSearchInput').value = '';
        await refreshAllDashboardData();
    });

    // =========================================================================
    // Bulk CSV / JSON Discharge Upload & Batch Scoring
    // =========================================================================
    let parsedBatchRecords = [];

    function parseCsvLine(line) {
        const fields = [];
        let current = '';
        let inQuotes = false;

        for (let i = 0; i < line.length; i++) {
            const ch = line[i];
            if (ch === '"') {
                if (inQuotes && line[i + 1] === '"') {
                    current += '"';
                    i++;
                } else {
                    inQuotes = !inQuotes;
                }
            } else if (ch === ',' && !inQuotes) {
                fields.push(current.trim());
                current = '';
            } else {
                current += ch;
            }
        }
        fields.push(current.trim());
        return fields;
    }

    function parseBatchCsv(text) {
        const lines = text
            .replace(/\r\n/g, '\n')
            .replace(/\r/g, '\n')
            .split('\n')
            .map(l => l.trim())
            .filter(Boolean);

        if (lines.length < 2) {
            throw new Error('CSV file must include a header row and at least one patient record.');
        }

        const headers = parseCsvLine(lines[0]).map(h => h.toLowerCase());
        const records = [];

        for (let i = 1; i < lines.length; i++) {
            const values = parseCsvLine(lines[i]);
            if (values.length !== headers.length) {
                throw new Error(`CSV row ${i + 1} has ${values.length} columns, expected ${headers.length}.`);
            }

            const row = {};
            headers.forEach((key, idx) => {
                row[key] = values[idx];
            });

            if (typeof row.icd10_codes === 'string') {
                row.icd10_codes = row.icd10_codes
                    .split(/[;,]/)
                    .map(c => c.trim())
                    .filter(Boolean);
            }

            records.push(row);
        }

        return records;
    }

    function parseBatchFileContent(fileName, rawContent) {
        const lower = fileName.toLowerCase();
        let records;

        if (lower.endsWith('.json')) {
            const parsed = JSON.parse(rawContent);
            records = Array.isArray(parsed) ? parsed : parsed.records;
            if (!Array.isArray(records)) {
                throw new Error('JSON file must be an array of encounter objects or {"records": [...]}.');
            }
        } else {
            records = parseBatchCsv(rawContent);
        }

        if (records.length === 0) {
            throw new Error('Uploaded file contains zero encounter records.');
        }
        if (records.length > 250) {
            throw new Error(`File contains ${records.length} records; maximum allowed per batch is 250.`);
        }

        return records;
    }

    function renderBatchSummary(summary) {
        const card = document.getElementById('batchResultsCard');
        if (!card) return;
        card.classList.remove('d-none');

        const results = Array.isArray(summary.results) ? summary.results : [];
        const tiers = summary.tier_distribution || {};
        const highCrit = (tiers.HIGH || 0) + (tiers.CRITICAL || 0);

        document.getElementById('batchProcessedBadge').textContent = `${summary.total_processed || results.length} Scored`;
        document.getElementById('batchMeanRiskBadge').textContent = `Mean Risk: ${((summary.mean_readmission_probability || 0) * 100).toFixed(1)}%`;
        document.getElementById('batchCriticalBadge').textContent = `${highCrit} High/Critical`;

        const tierColors = {
            CRITICAL: '#dc2626',
            HIGH: '#d97706',
            MODERATE: '#0284c7',
            LOW: '#059669'
        };

        Plotly.newPlot('batchDistributionChart', [{
            x: results.map(r => r.patient_id),
            y: results.map(r => +(r.ensemble_probability * 100).toFixed(2)),
            text: results.map(r => `${r.risk_tier} (${(r.ensemble_probability * 100).toFixed(1)}%)`),
            type: 'bar',
            marker: {
                color: results.map(r => tierColors[r.risk_tier] || '#0f2942')
            }
        }], {
            margin: { t: 15, b: 55, l: 50, r: 15 },
            yaxis: { title: '30-Day Risk (%)', range: [0, 100] },
            xaxis: { title: 'Patient Encounter' }
        }, plotConfig);

        const tbody = document.querySelector('#batchResultsTable tbody');
        tbody.innerHTML = results.map(r => {
            const topDriver = Array.isArray(r.top_feature_drivers) && r.top_feature_drivers[0]
                ? `${escapeHtml(r.top_feature_drivers[0].feature)} (${r.top_feature_drivers[0].contribution >= 0 ? '+' : ''}${Number(r.top_feature_drivers[0].contribution).toFixed(3)})`
                : 'N/A';

            return `
                <tr>
                    <td class="fw-semibold">${escapeHtml(r.patient_id)}</td>
                    <td>#${escapeHtml(r.admission_id)}</td>
                    <td class="fw-bold">${(r.ensemble_probability * 100).toFixed(2)}%</td>
                    <td><span class="badge risk-badge-${escapeHtml(r.risk_tier)}">${escapeHtml(r.risk_tier)}</span></td>
                    <td class="small">${topDriver}</td>
                    <td class="small text-muted">${escapeHtml(r.recommended_protocol)}</td>
                </tr>
            `;
        }).join('');
    }

    function triggerFileDownload(filename, mimeType, content) {
        const blob = new Blob([content], { type: mimeType });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    }

    const sampleRecords = [
        {
            patient_id: 'PAT-BATCH-001',
            age: 77,
            gender: 'F',
            length_of_stay_days: 9,
            admission_type: 'EMERGENCY',
            discharge_disposition: 'SNF',
            prior_admissions_count: 3,
            emergency_visits_count: 2,
            charlson_comorbidity_index: 6.5,
            icd10_codes: ['I50.9', 'N18.3', 'E11.9']
        },
        {
            patient_id: 'PAT-BATCH-002',
            age: 54,
            gender: 'M',
            length_of_stay_days: 3,
            admission_type: 'ELECTIVE',
            discharge_disposition: 'HOME',
            prior_admissions_count: 0,
            emergency_visits_count: 0,
            charlson_comorbidity_index: 1.0,
            icd10_codes: ['E11.9']
        },
        {
            patient_id: 'PAT-BATCH-003',
            age: 69,
            gender: 'M',
            length_of_stay_days: 7,
            admission_type: 'EMERGENCY',
            discharge_disposition: 'HOME_HEALTH',
            prior_admissions_count: 2,
            emergency_visits_count: 1,
            charlson_comorbidity_index: 4.8,
            icd10_codes: ['J44.1', 'I10']
        },
        {
            patient_id: 'PAT-BATCH-004',
            age: 82,
            gender: 'F',
            length_of_stay_days: 11,
            admission_type: 'EMERGENCY',
            discharge_disposition: 'AMA',
            prior_admissions_count: 4,
            emergency_visits_count: 3,
            charlson_comorbidity_index: 8.2,
            icd10_codes: ['A41.9', 'I50.9', 'N17.9']
        }
    ];

    document.getElementById('downloadSampleCsvBtn')?.addEventListener('click', () => {
        const header = 'patient_id,age,gender,length_of_stay_days,admission_type,discharge_disposition,prior_admissions_count,emergency_visits_count,charlson_comorbidity_index,icd10_codes';
        const rows = sampleRecords.map(r =>
            `${r.patient_id},${r.age},${r.gender},${r.length_of_stay_days},${r.admission_type},${r.discharge_disposition},${r.prior_admissions_count},${r.emergency_visits_count},${r.charlson_comorbidity_index},"${r.icd10_codes.join(',')}"`
        );
        triggerFileDownload('dhhs_sample_discharge_batch.csv', 'text/csv;charset=utf-8;', [header, ...rows].join('\n'));
    });

    document.getElementById('downloadSampleJsonBtn')?.addEventListener('click', () => {
        triggerFileDownload(
            'dhhs_sample_discharge_batch.json',
            'application/json;charset=utf-8;',
            JSON.stringify({ records: sampleRecords }, null, 2)
        );
    });

    const dropzone = document.getElementById('batchDropzone');
    const fileInput = document.getElementById('batchFileInput');
    const submitBatchBtn = document.getElementById('submitBatchBtn');
    const batchErrorAlert = document.getElementById('batchErrorAlert');

    async function handleSelectedBatchFile(file) {
        if (!file) return;
        batchErrorAlert.classList.add('d-none');

        try {
            const text = await file.text();
            parsedBatchRecords = parseBatchFileContent(file.name, text);

            document.getElementById('batchFileLabel').innerHTML =
                `<i class="bi bi-check-circle-fill text-success me-1"></i>Loaded <strong>${escapeHtml(file.name)}</strong> (${parsedBatchRecords.length} encounters)`;
            document.getElementById('batchReadyCount').textContent = String(parsedBatchRecords.length);
            submitBatchBtn.disabled = false;
        } catch (err) {
            parsedBatchRecords = [];
            submitBatchBtn.disabled = true;
            document.getElementById('batchReadyCount').textContent = '0';
            batchErrorAlert.textContent = err.message || 'Unable to parse uploaded batch file.';
            batchErrorAlert.classList.remove('d-none');
        }
    }

    dropzone?.addEventListener('click', () => fileInput?.click());
    dropzone?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            fileInput?.click();
        }
    });
    dropzone?.addEventListener('dragover', (e) => {
        e.preventDefault();
        dropzone.classList.add('dragover');
    });
    dropzone?.addEventListener('dragleave', () => dropzone.classList.remove('dragover'));
    dropzone?.addEventListener('drop', (e) => {
        e.preventDefault();
        dropzone.classList.remove('dragover');
        const file = e.dataTransfer?.files?.[0];
        if (file) handleSelectedBatchFile(file);
    });
    fileInput?.addEventListener('change', (e) => {
        const file = e.target.files?.[0];
        if (file) handleSelectedBatchFile(file);
    });

    submitBatchBtn?.addEventListener('click', async () => {
        if (parsedBatchRecords.length === 0) return;

        batchErrorAlert.classList.add('d-none');
        submitBatchBtn.disabled = true;
        submitBatchBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Scoring Batch...';

        try {
            const res = await fetch('/api/predictions/batch', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ records: parsedBatchRecords })
            });
            const data = await res.json();

            if (!res.ok || data.status !== 'success') {
                const details = data.errors ? Object.values(data.errors).join(' ') : (data.message || 'Batch scoring failed.');
                batchErrorAlert.textContent = details;
                batchErrorAlert.classList.remove('d-none');
                return;
            }

            renderBatchSummary(data.summary);
            await refreshAllDashboardData();
        } catch (err) {
            batchErrorAlert.textContent = 'Network or server error while submitting batch predictions.';
            batchErrorAlert.classList.remove('d-none');
        } finally {
            submitBatchBtn.disabled = parsedBatchRecords.length === 0;
            submitBatchBtn.innerHTML = `<i class="bi bi-layers-fill me-1"></i>Score Batch (<span id="batchReadyCount">${parsedBatchRecords.length}</span>)`;
        }
    });

    // Help & Guide: top-bar button opens the Help tab; in-page TOC links scroll without changing the URL hash.
    document.getElementById('openHelpBtn')?.addEventListener('click', () => {
        const tab = document.getElementById('tab-help');
        if (tab && window.bootstrap) {
            window.bootstrap.Tab.getOrCreateInstance(tab).show();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });

    document.querySelectorAll('.help-toc a[href^="#help-"]').forEach(link => {
        link.addEventListener('click', event => {
            event.preventDefault();
            document.querySelector(link.getAttribute('href'))?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });
})();
