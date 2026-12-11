/* Notification center: bell + dropdown, alert banners, toasts, status pill.
   Alerts are derived server-side on demand (GET /api/alerts or /api/admin/alerts). */
(function () {
    'use strict';

    const script = document.currentScript;
    const endpoint = script?.dataset.endpoint || '/api/alerts';
    const POLL_MS = 60000;
    const READ_KEY = 'dhhs.alerts.read';
    const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    const icons = { critical: 'bi-x-octagon-fill', warning: 'bi-exclamation-triangle-fill', info: 'bi-info-circle-fill', success: 'bi-check-circle-fill' };
    const catLabel = { system: 'System', data: 'Data', model: 'Model', clinical: 'Clinical', security: 'Security' };

    const els = {
        count: document.getElementById('notifCount'),
        list: document.getElementById('notifList'),
        summary: document.getElementById('notifSummary'),
        pill: document.getElementById('systemStatusBadge'),
        pillLabel: document.getElementById('systemStatusLabel'),
        sbDot: document.getElementById('sidebarStatusDot'),
        sbText: document.getElementById('sidebarStatusText'),
        banner: document.getElementById('alertBanner'),
        toasts: document.getElementById('toastStack'),
        updated: document.getElementById('lastUpdated'),
        mini: document.getElementById('ovAlertsList'),
    };

    const sig = a => `${a.id}|${a.title}`;
    const load = key => { try { return new Set(JSON.parse(localStorage.getItem(key) || '[]')); } catch { return new Set(); } };
    const loadSession = key => { try { return new Set(JSON.parse(sessionStorage.getItem(key) || '[]')); } catch { return new Set(); } };
    let readSet = load(READ_KEY);
    const dismissed = loadSession('dhhs.alerts.dismissed');
    const toasted = loadSession('dhhs.alerts.toasted');
    let current = { alerts: [], summary: null };

    function persist() {
        localStorage.setItem(READ_KEY, JSON.stringify([...readSet].slice(-200)));
        sessionStorage.setItem('dhhs.alerts.dismissed', JSON.stringify([...dismissed]));
        sessionStorage.setItem('dhhs.alerts.toasted', JSON.stringify([...toasted]));
    }

    function setStatus(overall, issues) {
        const map = {
            operational: ['All systems operational', 'status-operational'],
            degraded: [`${issues} issue${issues === 1 ? '' : 's'} need attention`, 'status-degraded'],
            outage: ['Service disruption', 'status-outage'],
            unknown: ['Status unavailable', 'status-unknown'],
        };
        const [label, cls] = map[overall] || map.unknown;
        if (els.pill) { els.pill.className = `status-pill ${cls}`; }
        if (els.pillLabel) els.pillLabel.textContent = label;
        if (els.sbDot) els.sbDot.className = `status-dot ${cls}`;
        if (els.sbText) els.sbText.textContent = label;
    }

    function actionLink(a, cls = 'small') {
        if (!a.action_url) return '';
        return `<a class="${cls}" href="${esc(a.action_url)}">${esc(a.action_label || 'Open')} <i class="bi bi-arrow-right-short"></i></a>`;
    }

    function renderBell() {
        const alerts = current.alerts;
        const unread = alerts.filter(a => a.severity !== 'success' && !readSet.has(sig(a)));
        if (els.count) {
            els.count.textContent = unread.length > 9 ? '9+' : String(unread.length);
            els.count.classList.toggle('d-none', unread.length === 0);
            els.count.classList.toggle('warn', !unread.some(a => a.severity === 'critical'));
        }
        const s = current.summary || {};
        if (els.summary) els.summary.textContent = s.actionable ? `${s.actionable} need attention` : 'No action needed';

        if (!els.list) return;
        if (alerts.length === 0) { els.list.innerHTML = '<div class="notif-empty">No notifications.</div>'; return; }
        els.list.innerHTML = alerts.map(a => `
            <div class="notif-item sev-${esc(a.severity)} ${readSet.has(sig(a)) || a.severity === 'success' ? '' : 'unread'}" role="listitem">
                <span class="notif-ico"><i class="bi ${icons[a.severity] || icons.info}"></i></span>
                <div class="flex-grow-1">
                    <div class="notif-title">${esc(a.title)}</div>
                    <div class="notif-msg">${esc(a.message)}</div>
                    <div class="notif-meta">${esc(catLabel[a.category] || a.category)}${a.action_url ? ' &middot; ' + actionLink(a) : ''}</div>
                </div>
            </div>`).join('');
    }

    function renderBanners() {
        if (!els.banner) return;
        const items = current.alerts.filter(a => (a.severity === 'critical' || a.severity === 'warning') && !dismissed.has(sig(a))).slice(0, 3);
        els.banner.innerHTML = items.map(a => `
            <div class="banner sev-${esc(a.severity)}" role="alert" data-sig="${esc(sig(a))}">
                <i class="bi ${icons[a.severity]} fs-5"></i>
                <div class="banner-body"><strong>${esc(a.title)}.</strong> ${esc(a.message)} ${actionLink(a)}</div>
                <button type="button" class="btn-close" aria-label="Dismiss"></button>
            </div>`).join('');
        els.banner.querySelectorAll('.banner').forEach(el => {
            el.querySelector('.btn-close').addEventListener('click', () => {
                dismissed.add(el.dataset.sig); persist(); renderBanners();
            });
        });
    }

    function toast(a) {
        if (!els.toasts) return;
        const el = document.createElement('div');
        el.className = `toast-card sev-${a.severity}`;
        el.setAttribute('role', 'alert');
        el.innerHTML = `<span class="notif-ico sev-bg-${esc(a.severity)}" style="width:34px;height:34px;border-radius:10px;display:grid;place-items:center;flex:none"><i class="bi ${icons[a.severity] || icons.info}"></i></span>
            <div class="flex-grow-1"><div class="notif-title">${esc(a.title)}</div><div class="notif-msg">${esc(a.message)}</div></div>
            <button type="button" class="btn-close" aria-label="Close"></button>`;
        el.querySelector('.btn-close').addEventListener('click', () => el.remove());
        els.toasts.appendChild(el);
        setTimeout(() => el.remove(), a.severity === 'critical' ? 15000 : 8000);
    }

    function renderMini() {
        if (!els.mini) return;
        const items = current.alerts.filter(a => a.severity !== 'success').slice(0, 5);
        const all = current.alerts.find(a => a.severity === 'success');
        els.mini.innerHTML = items.length
            ? items.map(a => `<li><span class="mini-dot ${esc(a.severity)}"></span><div><div class="fw-semibold">${esc(a.title)}</div><div class="text-muted">${esc(catLabel[a.category] || '')}</div></div></li>`).join('')
            : `<li><span class="mini-dot success"></span><div>${esc(all ? all.title : 'No active alerts')}</div></li>`;
    }

    function apply(data) {
        current = { alerts: data.alerts || [], summary: data.summary || {} };
        const s = current.summary;
        setStatus(s.overall || 'unknown', s.actionable || 0);
        renderBell(); renderBanners(); renderMini();
        if (els.updated) els.updated.textContent = `Updated ${new Date().toLocaleTimeString()}`;

        current.alerts.filter(a => (a.severity === 'critical' || a.severity === 'warning') && !toasted.has(sig(a)))
            .slice(0, 3).forEach(a => { toasted.add(sig(a)); toast(a); });
        persist();
        document.dispatchEvent(new CustomEvent('dhhs:alerts', { detail: data }));
    }

    async function refresh() {
        try {
            const res = await fetch(endpoint, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (res.status === 401 || res.status === 403) { setStatus('unknown', 0); return; }
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            apply(await res.json());
        } catch (err) {
            apply({
                summary: { overall: 'outage', actionable: 1, critical: 1 },
                alerts: [{ id: 'api-unreachable', severity: 'critical', category: 'system', title: 'Cannot reach the application API',
                           message: 'The browser could not load live status. Check the web server and network connection.',
                           action_label: null, action_url: null }],
            });
        }
    }

    document.getElementById('notifMarkRead')?.addEventListener('click', () => {
        current.alerts.forEach(a => readSet.add(sig(a))); persist(); renderBell();
    });
    document.getElementById('notifRefresh')?.addEventListener('click', refresh);
    document.getElementById('ovAlertsOpenBell')?.addEventListener('click', e => {
        e.preventDefault();
        const bell = document.getElementById('notifBell');
        if (bell && window.bootstrap) window.bootstrap.Dropdown.getOrCreateInstance(bell).show();
    });
    // Opening the dropdown marks what the user has just seen as read.
    document.getElementById('notifBell')?.addEventListener('hidden.bs.dropdown', () => {
        current.alerts.forEach(a => readSet.add(sig(a))); persist(); renderBell();
    });

    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    window.DHHS = Object.assign(window.DHHS || {}, { refreshAlerts: refresh });
    refresh();
    setInterval(() => { if (!document.hidden) refresh(); }, POLL_MS);
})();
