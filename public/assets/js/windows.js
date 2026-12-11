/* 30/60/90-day readmission windows (GET /api/analytics/readmission-windows). */
(function () {
    'use strict';

    const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    let data = null;

    const $ = id => document.getElementById(id);
    const selected = () => parseInt(document.querySelector('input[name="rwWindow"]:checked')?.value || '30', 10);

    function render() {
        if (!data) return;
        const sel = selected();
        const w = data.windows.find(x => x.days === sel) || data.windows[0];
        if (!w) return;

        $('rwRate').textContent = `${w.rate_pct.toFixed(2)}%`;
        $('rwEligible').textContent = w.eligible.toLocaleString();
        $('rwReadmitted').textContent = w.readmitted.toLocaleString();
        $('rwCensored').textContent = w.censored_excluded.toLocaleString();
        $('rwCutoff').textContent = data.cutoff_date || '–';
        $('rwMethod').textContent = data.method || '';

        const q = data.quality;
        const box = $('rwQuality');
        if (q && q.compared > 0 && q.gap_pct_points > 10) {
            box.classList.remove('d-none');
            box.innerHTML = `<strong>Data-quality notice.</strong> The recorded 30-day outcome flag shows ${q.recorded_rate_pct.toFixed(1)}%,
                but the admission timeline shows ${q.timeline_rate_pct.toFixed(1)}% (${q.compared.toLocaleString()} admissions compared).
                The headline KPI uses the recorded flag; this panel uses the timeline.`;
        } else {
            box.classList.add('d-none');
        }

        const el = $('rwChart');
        if (el && typeof Plotly !== 'undefined') {
            el.innerHTML = '';
            Plotly.newPlot(el, [{
                x: data.windows.map(x => `${x.days} days`), y: data.windows.map(x => x.rate_pct), type: 'bar',
                marker: { color: data.windows.map(x => x.days === sel ? '#2563eb' : '#bfdbfe') },
                text: data.windows.map(x => `${x.rate_pct.toFixed(1)}%`), textposition: 'outside',
                hovertemplate: '%{x}<br>%{y:.2f}% readmitted<extra></extra>',
            }], {
                margin: { t: 20, b: 40, l: 50, r: 16 }, yaxis: { title: 'Readmission rate (%)', rangemode: 'tozero', gridcolor: '#eef2f7' },
                paper_bgcolor: 'rgba(0,0,0,0)', plot_bgcolor: 'rgba(0,0,0,0)', font: { size: 12, color: '#334155' },
            }, { responsive: true, displayModeBar: false });
        }
    }

    async function load() {
        try {
            const res = await fetch('/api/analytics/readmission-windows', { headers: { Accept: 'application/json' } });
            if (!res.ok) throw new Error(res.status);
            data = (await res.json()).data;
            render();
        } catch {
            const el = $('rwChart');
            if (el) el.innerHTML = '<div class="empty">Readmission windows are unavailable right now.</div>';
        }
    }

    document.querySelectorAll('input[name="rwWindow"]').forEach(r => r.addEventListener('change', render));
    document.getElementById('tab-analytics')?.addEventListener('shown.bs.tab', render);
    load();
})();
