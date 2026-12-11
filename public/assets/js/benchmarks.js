(() => {
    'use strict';

    const panel = document.getElementById('benchmarkPanel');
    if (!panel) return;

    const esc = (value) => String(value ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const pct = (v) => (v === null || v === undefined ? '&ndash;' : `${Number(v).toFixed(1)}%`);
    const num = (v) => (v === null || v === undefined ? '&ndash;' : Number(v).toLocaleString());

    const measureNames = {
        ACCESS2: 'No health insurance (ages 18-64)',
        BPHIGH: 'High blood pressure',
        CASTHMA: 'Current asthma',
        CHD: 'Coronary heart disease',
        COPD: 'COPD',
        CSMOKING: 'Current smoking',
        DEPRESSION: 'Depression',
        DIABETES: 'Diagnosed diabetes',
        OBESITY: 'Obesity',
        STROKE: 'Stroke'
    };

    let loaded = false;

    function sourceLine(source) {
        if (!source || !source.synced) return 'Not yet synced.';
        const parts = [esc(source.citation)];
        if (source.dataset_title) parts.push(`Dataset: ${esc(source.dataset_title)}`);
        if (source.source_modified) parts.push(`Source updated ${esc(String(source.source_modified).slice(0, 10))}`);
        if (source.last_success_at) parts.push(`Loaded here ${esc(String(source.last_success_at).slice(0, 10))}`);
        return parts.join(' &middot; ');
    }

    function renderFreshness(sources) {
        const badge = document.getElementById('benchmarkFreshness');
        const known = sources.filter((s) => s.synced);
        if (known.length === 0) {
            badge.className = 'badge bg-secondary';
            badge.textContent = 'No data loaded';
        } else if (sources.some((s) => !s.synced || s.stale || s.last_status === 'failed')) {
            badge.className = 'badge bg-warning text-dark';
            badge.textContent = 'Partial or stale';
        } else {
            badge.className = 'badge bg-success';
            badge.textContent = 'Up to date';
        }
        document.getElementById('benchmarkEmpty').classList.toggle('d-none', known.length > 0);
    }

    function renderHrrp(data) {
        const body = document.querySelector('#hrrpComparisonTable tbody');
        body.innerHTML = data.comparisons.map((c) => {
            const diff = c.difference_pts;
            const diffClass = diff === null ? '' : (diff > 0 ? 'text-danger' : 'text-success');
            const diffText = diff === null ? '&ndash;' : `${diff > 0 ? '+' : ''}${diff.toFixed(1)} pts`;
            const mine = c.internal_rate_pct === null ? '&ndash;' : `${pct(c.internal_rate_pct)} <span class="text-muted small">(n=${num(c.internal_discharges)})</span>`;
            return `<tr>
                <td>${esc(c.condition)} <span class="text-muted small">${esc(c.icd10_category)}</span></td>
                <td class="text-end">${mine}</td>
                <td class="text-end">${pct(c.national_observed_pct)}</td>
                <td class="text-end">${pct(c.national_predicted_pct)}</td>
                <td class="text-end ${diffClass}">${diffText}</td>
                <td class="text-end">${num(c.hospitals_reporting)}</td>
            </tr>`;
        }).join('');

        const first = data.comparisons.find((c) => c.period_start);
        const period = first ? ` Reporting period ${esc(String(first.period_start).slice(0, 10))} to ${esc(String(first.period_end).slice(0, 10))}.` : '';
        document.getElementById('hrrpCaption').innerHTML = esc(data.caption) + period;
        document.getElementById('hrrpSource').innerHTML = sourceLine(data.source);
    }

    function renderPlaces(data) {
        const select = document.getElementById('placesStateSelect');
        if (select.options.length <= 1 && data.states.length > 0) {
            data.states.forEach((s) => select.add(new Option(s, s)));
        }
        select.value = data.state || '';

        document.getElementById('placesStateHeader').textContent = data.state || 'State';
        document.querySelector('#placesTable tbody').innerHTML = data.measures.map((m) => `<tr>
            <td>${esc(measureNames[m.measure_id] || m.measure_label)}</td>
            <td class="text-end">${pct(m.national_pct)}</td>
            <td class="text-end">${data.state ? pct(m.state_pct) : '&ndash;'}</td>
            <td class="text-end">${num(m.counties)}</td>
        </tr>`).join('');
        document.getElementById('placesCaption').innerHTML = esc(data.caption);
        document.getElementById('placesSource').innerHTML = sourceLine(data.source);
    }

    async function load(state) {
        try {
            const query = state ? `?state=${encodeURIComponent(state)}` : '';
            const [hrrp, places] = await Promise.all([
                fetch('/api/benchmarks/readmissions').then((r) => r.json()),
                fetch(`/api/benchmarks/population${query}`).then((r) => r.json())
            ]);
            if (hrrp.status !== 'success' || places.status !== 'success') throw new Error('benchmark request failed');
            renderHrrp(hrrp.data);
            renderPlaces(places.data);
            renderFreshness([hrrp.data.source, places.data.source]);
            loaded = true;
        } catch (err) {
            const badge = document.getElementById('benchmarkFreshness');
            badge.className = 'badge bg-danger';
            badge.textContent = 'Unavailable';
        }
    }

    document.getElementById('tab-analytics')?.addEventListener('shown.bs.tab', () => {
        if (!loaded) load('');
    });
    document.getElementById('placesStateSelect')?.addEventListener('change', (event) => {
        load(event.target.value);
    });
})();
