/* Executive Overview pane: charts, auto-generated insights, recent encounters. Pure client-side rules on the
   figures already shown; no external AI/LLM service is called. */
(function () {
    'use strict';

    const state = window.__DHHS_INITIAL_STATE__ || {};
    const cfg = { responsive: true, displayModeBar: false };
    const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const tierColor = { CRITICAL: '#dc2626', HIGH: '#d97706', MODERATE: '#0284c7', LOW: '#059669' };
    const layoutBase = { margin: { t: 16, b: 48, l: 48, r: 16 }, font: { family: 'system-ui, Segoe UI, sans-serif', size: 12, color: '#334155' }, paper_bgcolor: 'rgba(0,0,0,0)', plot_bgcolor: 'rgba(0,0,0,0)' };

    function empty(id, msg) {
        const el = document.getElementById(id);
        if (el) el.innerHTML = `<div class="empty">${esc(msg)}</div>`;
        return el;
    }
    const plot = (id, data, layout) => {
        const el = document.getElementById(id);
        if (!el || typeof Plotly === 'undefined') return;
        el.innerHTML = '';
        Plotly.newPlot(el, data, Object.assign({}, layoutBase, layout), cfg);
    };

    const MIN_MONTH_N = 20; // partial months have too few discharges for a meaningful rate
    const completeMonths = rows => (Array.isArray(rows) ? rows : []).filter(r => Number(r.total_discharges) >= MIN_MONTH_N);

    function trend(allRows) {
        const rows = completeMonths(allRows);
        if (!Array.isArray(rows) || rows.length === 0) return empty('ovTrendChart', 'Not enough monthly history yet.');
        plot('ovTrendChart', [{
            x: rows.map(r => r.month_label), y: rows.map(r => parseFloat(r.readmission_rate_pct || 0)),
            type: 'scatter', mode: 'lines+markers', fill: 'tozeroy', fillcolor: 'rgba(37,99,235,.12)',
            line: { color: '#2563eb', width: 3, shape: 'spline' }, marker: { size: 6 },
            hovertemplate: '%{x}<br>%{y:.1f}% readmitted<extra></extra>',
        }], { yaxis: { title: 'Readmission rate (%)', rangemode: 'tozero', gridcolor: '#eef2f7' }, xaxis: { tickangle: -35 } });
    }

    function segment(rates) {
        const rows = rates && rates.age_band;
        if (!Array.isArray(rows) || rows.length === 0) return empty('ovSegmentChart', 'No admissions recorded yet.');
        const order = ['Under 18', '18-44', '45-64', '65-79', '80+'];
        const sorted = [...rows].sort((a, b) => order.indexOf(a.segment) - order.indexOf(b.segment));
        const palette = ['#60a5fa', '#3b82f6', '#2563eb', '#1d4ed8', '#1e3a8a'];
        plot('ovSegmentChart', [{
            x: sorted.map(r => r.segment), y: sorted.map(r => parseFloat(r.readmission_rate_pct || 0)), type: 'bar',
            marker: { color: sorted.map((_, i) => palette[i % palette.length]) },
            text: sorted.map(r => `${parseFloat(r.readmission_rate_pct).toFixed(1)}%`), textposition: 'outside',
            hovertemplate: '%{x}<br>%{y:.2f}% (n=%{customdata:,})<extra></extra>', customdata: sorted.map(r => Number(r.total_discharges)),
        }], { yaxis: { title: 'Rate (%)', range: [0, Math.max(...sorted.map(r => parseFloat(r.readmission_rate_pct || 0))) * 1.2], gridcolor: '#eef2f7' }, xaxis: { title: 'Age group' } });
    }

    function cohort(rows) {
        if (!Array.isArray(rows) || rows.length === 0) return empty('ovCohortChart', 'No diagnosis cohorts yet.');
        const sorted = [...rows].sort((a, b) => parseFloat(a.readmission_rate_pct) - parseFloat(b.readmission_rate_pct));
        plot('ovCohortChart', [{
            y: sorted.map(r => r.category_description), x: sorted.map(r => parseFloat(r.readmission_rate_pct || 0)), type: 'bar', orientation: 'h',
            marker: { color: '#0d9488' }, text: sorted.map(r => `${parseFloat(r.readmission_rate_pct).toFixed(1)}%`), textposition: 'outside',
            hovertemplate: '%{y}<br>%{x:.2f}%<extra></extra>',
        }], { margin: { t: 10, b: 40, l: 170, r: 40 }, xaxis: { title: 'Rate (%)', range: [0, Math.max(...sorted.map(r => parseFloat(r.readmission_rate_pct || 0))) * 1.25], gridcolor: '#eef2f7' } });
    }

    function tiers(rows) {
        if (!Array.isArray(rows) || rows.length === 0) return empty('ovTierChart', 'No encounters scored yet.');
        plot('ovTierChart', [{
            labels: rows.map(r => r.risk_tier), values: rows.map(r => parseInt(r.prediction_count, 10)), type: 'pie', hole: 0.55,
            marker: { colors: rows.map(r => tierColor[r.risk_tier] || '#64748b') }, textinfo: 'label+percent',
        }], { showlegend: false, margin: { t: 10, b: 10, l: 10, r: 10 } });
    }

    function insights(d) {
        const out = [];
        const k = d.kpis || {};
        const cohorts = Array.isArray(d.cohort_rates) ? d.cohort_rates : [];
        const ages = (d.segment_rates && d.segment_rates.age_band) || [];
        const monthly = completeMonths(d.monthly_trend);
        const tiersArr = Array.isArray(d.tier_distribution) ? d.tier_distribution : [];

        if (Number(k.total_discharges) > 0) {
            out.push(['bi-arrow-repeat', `<strong>${Number(k.readmission_rate_pct || 0).toFixed(1)}%</strong> of ${Number(k.total_discharges).toLocaleString()} discharges are recorded as a 30-day readmission.`]);
        }
        if (cohorts.length) {
            const top = [...cohorts].sort((a, b) => parseFloat(b.readmission_rate_pct) - parseFloat(a.readmission_rate_pct))[0];
            out.push(['bi-heart-pulse', `Highest-rate diagnosis group: <strong>${esc(top.category_description)}</strong> at ${parseFloat(top.readmission_rate_pct).toFixed(1)}%.`]);
        }
        if (ages.length) {
            const top = [...ages].sort((a, b) => parseFloat(b.readmission_rate_pct) - parseFloat(a.readmission_rate_pct))[0];
            out.push(['bi-people', `Age group <strong>${esc(top.segment)}</strong> has the highest rate (${parseFloat(top.readmission_rate_pct).toFixed(1)}%).`]);
        }
        if (monthly.length >= 2) {
            const last = parseFloat(monthly[monthly.length - 1].readmission_rate_pct), prev = parseFloat(monthly[monthly.length - 2].readmission_rate_pct);
            const diff = last - prev;
            const flat = Math.abs(diff) < 0.05;
            out.push([flat ? 'bi-dash-lg' : (diff > 0 ? 'bi-graph-up-arrow' : 'bi-graph-down-arrow'),
                flat ? `Latest complete month is essentially unchanged from the prior month (${last.toFixed(1)}%).`
                     : `Latest complete month ${diff > 0 ? 'rose' : 'fell'} by ${Math.abs(diff).toFixed(1)} points versus the prior month (${last.toFixed(1)}%).`]);
        }
        const scored = tiersArr.reduce((s, t) => s + parseInt(t.prediction_count, 10), 0);
        if (scored > 0) {
            const hi = tiersArr.filter(t => t.risk_tier === 'HIGH' || t.risk_tier === 'CRITICAL').reduce((s, t) => s + parseInt(t.prediction_count, 10), 0);
            out.push(['bi-shield-exclamation', `<strong>${hi}</strong> of ${scored} scored encounters (${(hi / scored * 100).toFixed(0)}%) are High or Critical risk.`]);
        }
        const el = document.getElementById('ovInsights');
        if (el) el.innerHTML = out.length ? out.map(([i, t]) => `<li><i class="bi ${i}"></i><span>${t}</span></li>`).join('') : '<li class="text-muted">Insights appear once data is available.</li>';
    }

    function recent(rows) {
        const body = document.querySelector('#ovRecentTable tbody');
        if (!body) return;
        if (!Array.isArray(rows) || rows.length === 0) { body.innerHTML = '<tr><td colspan="6" class="text-muted text-center py-3">No scored encounters yet.</td></tr>'; return; }
        body.innerHTML = rows.slice(0, 8).map(r => {
            const dr = Array.isArray(r.top_feature_drivers) && r.top_feature_drivers[0] ? esc(r.top_feature_drivers[0].feature) : '&ndash;';
            return `<tr><td class="fw-semibold">${esc(r.patient_id)}</td><td>${esc(r.primary_icd10 || 'N/A')}</td>
                <td class="fw-bold">${(parseFloat(r.ensemble_probability || 0) * 100).toFixed(1)}%</td>
                <td><span class="badge risk-badge-${esc(r.risk_tier)}">${esc(r.risk_tier)}</span></td>
                <td class="small">${dr}</td><td class="small text-muted">${esc(r.scored_at)}</td></tr>`;
        }).join('');
    }

    function render(d) {
        trend(d.monthly_trend); segment(d.segment_rates); cohort(d.cohort_rates); tiers(d.tier_distribution);
        insights(d); recent(d.recent_predictions);
    }

    window.DHHS_Overview = { render };
    render(state);

    document.getElementById('ovOpenLedger')?.addEventListener('click', () => window.DHHS?.showTab('history'));
    document.getElementById('tab-overview')?.addEventListener('shown.bs.tab', () => window.dispatchEvent(new Event('resize')));
})();
