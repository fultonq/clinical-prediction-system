/* Admin console. All server text is escaped before insertion. */
(function () {
    'use strict';

    const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const $ = id => document.getElementById(id);
    const fmt = n => (n === null || n === undefined) ? '–' : Number(n).toLocaleString();
    const ago = iso => { if (!iso) return '–'; const d = Math.floor((Date.now() - new Date(iso).getTime()) / 86400000); return d <= 0 ? 'today' : `${d}d ago`; };
    let overview = null;

    async function api(path, opts) {
        const res = await fetch(path, Object.assign({ headers: { Accept: 'application/json' }, cache: 'no-store' }, opts));
        const body = await res.json().catch(() => ({}));
        if (!res.ok) { const e = new Error(body.message || `HTTP ${res.status}`); e.status = res.status; e.body = body; throw e; }
        return body;
    }

    function tile(label, up, detail, icon) {
        return `<div class="col-6 col-lg"><div class="stat-tile ${up ? 'stat-green' : 'stat-red'}">
            <span class="stat-icon"><i class="bi ${icon}"></i></span>
            <div class="stat-body"><div class="stat-label">${esc(label)}</div>
            <div class="stat-value" style="font-size:1.1rem">${up ? 'Healthy' : 'Down'}</div><div class="stat-sub">${esc(detail)}</div></div></div></div>`;
    }

    function renderOverview(d) {
        const s = d.services;
        $('svcTiles').innerHTML =
            tile('PostgreSQL', s.database.up, `${s.database.latency_ms} ms ping`, 'bi-database-fill') +
            tile('ML runtime', s.ml_runtime.up, `driver: ${s.ml_runtime.driver}`, 'bi-cpu-fill') +
            tile('Model bundle', s.model_bundle.up, s.model_bundle.up ? 'present' : 'missing', 'bi-box-seam-fill') +
            tile('Eval report', s.eval_report.up, s.eval_report.up ? 'present' : 'missing', 'bi-file-earmark-bar-graph-fill') +
            tile('Log storage', s.log_writable.up, s.log_writable.up ? 'writable' : 'not writable', 'bi-journal-text');
        const sys = d.system;
        $('sysInfo').innerHTML = [['Application', sys.application], ['Environment', sys.environment], ['PHP', `${sys.php_version} (${sys.php_sapi})`],
            ['OS', sys.os], ['Timezone', sys.timezone], ['Memory in use', `${sys.memory_mb} MB`], ['Snapshot', new Date(d.generated_at).toLocaleString()]]
            .map(([k, v]) => `<tr><th>${esc(k)}</th><td>${esc(v)}</td></tr>`).join('');
    }

    function renderData(d) {
        $('tableRows').innerHTML = d.tables.map(t => `<tr><td><code>${esc(t.table)}</code></td><td class="text-end">${t.rows === null ? '<span class="text-danger">unavailable</span>' : fmt(t.rows)}</td></tr>`).join('');
        const el = $('tableChart');
        const rows = d.tables.filter(t => t.rows !== null);
        if (el && typeof Plotly !== 'undefined' && rows.length) {
            el.innerHTML = '';
            Plotly.newPlot(el, [{ y: rows.map(t => t.table), x: rows.map(t => t.rows), type: 'bar', orientation: 'h', marker: { color: '#4f46e5' }, hovertemplate: '%{y}: %{x:,}<extra></extra>' }],
                { margin: { t: 10, b: 36, l: 150, r: 20 }, xaxis: { type: 'log', title: 'Rows (log scale)', gridcolor: '#eef2f7' }, paper_bgcolor: 'rgba(0,0,0,0)', plot_bgcolor: 'rgba(0,0,0,0)', font: { size: 11 } },
                { responsive: true, displayModeBar: false });
        }
        $('extRows').innerHTML = d.external.length ? d.external.map(e => `<tr><td><strong>${esc(e.source)}</strong><div class="small text-muted">${esc(e.dataset_title || '')}</div></td>
            <td><span class="badge text-bg-${e.last_status === 'success' ? 'success' : 'danger'}">${esc(e.last_status)}</span></td>
            <td>${e.last_success_at ? esc(String(e.last_success_at).slice(0, 10)) + ' <span class="text-muted small">(' + ago(e.last_success_at) + ')</span>' : '<span class="text-muted">never</span>'}</td>
            <td>${e.stale ? '<span class="badge text-bg-warning">stale</span>' : '<span class="badge text-bg-success">fresh</span>'}</td></tr>`).join('')
            : '<tr><td colspan="4" class="text-muted text-center py-3">No sync attempts recorded.</td></tr>';
    }

    function renderModel(d) {
        const m = d.model, e = m.ensemble || {};
        const t = (label, val, cls) => `<div class="col-6 col-lg-3"><div class="stat-tile ${cls}"><div class="stat-body"><div class="stat-label">${label}</div><div class="stat-value">${val}</div></div></div></div>`;
        $('modelTiles').innerHTML = t('ROC-AUC', e.roc_auc ?? '–', 'stat-blue') + t('PR-AUC', e.pr_auc ?? '–', 'stat-cyan') + t('Brier', e.brier_score ?? '–', 'stat-purple') + t('Recall @0.50', e.recall ?? '–', 'stat-orange');
        const rows = [['Version', m.version], ['Bundle present', m.bundle_present ? 'yes' : 'NO'], ['Trained', m.trained_at ? `${new Date(m.trained_at).toLocaleString()} (${m.age_days} days ago)` : '–'],
            ['Bundle size', m.bundle_size_mb ? `${m.bundle_size_mb} MB` : '–'], ['Training rows', m.dataset ? fmt(m.dataset.total_records) : '–'],
            ['Readmission prevalence', m.dataset ? `${(m.dataset.readmission_prevalence * 100).toFixed(2)}%` : '–'], ['Engineered features', m.dataset?.engineered_feature_count ?? '–'],
            ['Ensemble weights', m.weights ? Object.entries(m.weights).map(([k, v]) => `${k} ${v}`).join(' · ') : '–'],
            ['3-fold CV ROC-AUC', m.cv ? `${m.cv.mean_roc_auc} ± ${m.cv.std_roc_auc}` : '–']];
        $('modelInfo').innerHTML = rows.map(([k, v]) => `<tr><th>${esc(k)}</th><td>${esc(v)}</td></tr>`).join('');
    }

    function renderLineage(d) {
        $('lineageRows').innerHTML = d.lineage.map(f => `<tr><td><code>${esc(f.file)}</code></td><td>${esc(f.purpose)}</td><td class="text-end">${f.present ? fmt(f.size_kb) + ' KB' : '–'}</td>
            <td class="small">${f.modified ? esc(new Date(f.modified).toLocaleString()) : '<span class="text-danger">missing</span>'}</td><td class="log-line">${f.sha256 ? esc(f.sha256.slice(0, 16)) + '…' : '–'}</td></tr>`).join('');
    }

    function renderConfig(d) {
        $('configCards').innerHTML = Object.entries(d.config).map(([group, kv]) => `<div class="col-lg-6"><div class="panel-card h-100">
            <div class="card-head"><h2 class="card-title">${esc(group)}</h2></div><table class="table table-sm kv-table mb-0"><tbody>
            ${Object.entries(kv).map(([k, v]) => `<tr><th>${esc(k.replace(/_/g, ' '))}</th><td>${typeof v === 'boolean' ? (v ? '<span class="badge text-bg-secondary">yes</span>' : '<span class="badge text-bg-light border">no</span>') : esc(v ?? '–')}</td></tr>`).join('')}
            </tbody></table></div></div>`).join('');
    }

    async function loadOverview() {
        try {
            overview = await api('/api/admin/overview');
            renderOverview(overview); renderData(overview); renderModel(overview); renderLineage(overview); renderConfig(overview);
        } catch (err) {
            $('svcTiles').innerHTML = `<div class="col-12"><div class="alert alert-danger mb-0">Could not load the admin overview: ${esc(err.message)}</div></div>`;
        }
    }

    // ----- Notification center table -----
    let lastAlerts = [];
    const sevBadge = { critical: 'danger', warning: 'warning', info: 'info', success: 'success' };
    function renderAlertsTable() {
        const sev = $('alertSeverityFilter').value, cat = $('alertCategoryFilter').value;
        const rows = lastAlerts.filter(a => (!sev || a.severity === sev) && (!cat || a.category === cat));
        $('alertsTable').querySelector('tbody').innerHTML = rows.length ? rows.map(a => `<tr>
            <td><span class="badge text-bg-${sevBadge[a.severity] || 'secondary'} text-uppercase">${esc(a.severity)}</span></td><td class="text-capitalize">${esc(a.category)}</td>
            <td><div class="fw-semibold">${esc(a.title)}</div><div class="small text-muted">${esc(a.message)}</div></td>
            <td>${a.action_url ? `<a class="small" href="${esc(a.action_url)}">${esc(a.action_label || 'Open')}</a>` : ''}</td></tr>`).join('')
            : '<tr><td colspan="4" class="text-muted text-center py-3">Nothing matches the filters.</td></tr>';
        const badge = $('navAlertBadge');
        const n = lastAlerts.filter(a => a.severity === 'critical' || a.severity === 'warning').length;
        if (badge) { badge.textContent = String(n); badge.classList.toggle('d-none', n === 0); }
    }
    document.addEventListener('dhhs:alerts', e => { lastAlerts = e.detail.alerts || []; renderAlertsTable(); });
    $('alertSeverityFilter')?.addEventListener('change', renderAlertsTable);
    $('alertCategoryFilter')?.addEventListener('change', renderAlertsTable);
    $('alertsRefreshBtn')?.addEventListener('click', () => window.DHHS?.refreshAlerts());
    document.querySelectorAll('[data-go]').forEach(a => a.addEventListener('click', e => { e.preventDefault(); window.DHHS?.showTab(a.dataset.go); }));

    // ----- Logs -----
    async function loadLogs() {
        const body = $('logTable').querySelector('tbody');
        try {
            const level = $('logLevel').value;
            const d = await api(`/api/admin/logs?limit=150${level ? '&level=' + encodeURIComponent(level) : ''}`);
            const cls = { ERROR: 'danger', WARNING: 'warning', INFO: 'secondary' };
            body.innerHTML = d.entries.length ? d.entries.map(l => `<tr>
                <td class="log-line text-nowrap">${esc(String(l.timestamp).replace('T', ' ').slice(0, 19))}</td>
                <td><span class="badge text-bg-${cls[l.level] || 'secondary'}">${esc(l.level)}</span></td>
                <td>${l.status ? esc(l.status) : ''}</td><td class="log-line">${esc(l.request_id)}</td>
                <td class="log-line" style="white-space:pre-wrap;word-break:break-word">${esc(l.message)}${l.path ? `<div class="text-muted">${esc(l.method)} ${esc(l.path)}</div>` : ''}</td></tr>`).join('')
                : '<tr><td colspan="5" class="text-muted text-center py-3">No matching log entries.</td></tr>';
            $('logMeta').textContent = `${d.entries.length} shown from the last ${d.total_scanned} parsed entries (most recent 512 KB of the log).`;
        } catch (err) {
            body.innerHTML = `<tr><td colspan="5" class="text-danger text-center py-3">${esc(err.message)}</td></tr>`;
        }
    }
    $('logRefreshBtn')?.addEventListener('click', loadLogs);
    $('logLevel')?.addEventListener('change', loadLogs);
    $('atab-logs')?.addEventListener('shown.bs.tab', loadLogs);
    $('atab-data')?.addEventListener('shown.bs.tab', () => window.dispatchEvent(new Event('resize')));

    // ----- Retrain (typed confirmation; server enforces it too) -----
    const confirmInput = $('retrainConfirm'), retrainBtn = $('retrainBtn');
    confirmInput?.addEventListener('input', () => { retrainBtn.disabled = confirmInput.value.trim() !== 'RETRAIN'; });
    retrainBtn?.addEventListener('click', async () => {
        const out = $('retrainResult');
        retrainBtn.disabled = true; retrainBtn.textContent = 'Running…';
        out.innerHTML = '<span class="text-muted">Retraining started. This may take several minutes; do not close this page.</span>';
        try {
            const r = await api('/api/admin/retrain', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ confirm: 'RETRAIN', rows: parseInt($('retrainRows').value, 10) || 29000 }) });
            out.innerHTML = `<span class="text-success"><i class="bi bi-check-circle"></i> Retraining completed (request ${esc(r.request_id)}).</span>`;
            loadOverview(); window.DHHS?.refreshAlerts();
        } catch (err) {
            out.innerHTML = `<span class="text-danger"><i class="bi bi-x-circle"></i> ${esc(err.message)}</span>`;
        } finally {
            confirmInput.value = ''; retrainBtn.textContent = 'Retrain';
        }
    });

    $('copyManifestBtn')?.addEventListener('click', async () => {
        if (!overview) return;
        try { await navigator.clipboard.writeText(JSON.stringify(overview.lineage, null, 2)); $('copyManifestBtn').textContent = 'Copied'; }
        catch { $('copyManifestBtn').textContent = 'Copy failed'; }
        setTimeout(() => { $('copyManifestBtn').innerHTML = '<i class="bi bi-clipboard"></i> Copy JSON'; }, 1500);
    });

    loadOverview();
})();
