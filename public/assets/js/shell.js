/* Application shell: sidebar, tab <-> title/breadcrumb/hash sync, fullscreen. */
(function () {
    'use strict';

    const body = document.body;
    const desktop = () => window.matchMedia('(min-width: 992px)').matches;

    // ----- Sidebar -----
    if (localStorage.getItem('dhhs.sidebar') === 'collapsed' && desktop()) {
        body.classList.add('sidebar-collapse');
    }
    document.getElementById('sidebarToggle')?.addEventListener('click', () => {
        if (desktop()) {
            const collapsed = body.classList.toggle('sidebar-collapse');
            localStorage.setItem('dhhs.sidebar', collapsed ? 'collapsed' : 'open');
        } else {
            body.classList.toggle('sidebar-open');
        }
        setTimeout(() => window.dispatchEvent(new Event('resize')), 280);
    });
    document.getElementById('sidebarBackdrop')?.addEventListener('click', () => body.classList.remove('sidebar-open'));

    // ----- Tabs: keep title, breadcrumb and URL hash in sync -----
    const tabButtons = Array.from(document.querySelectorAll('.app-sidebar [data-bs-toggle="pill"]'));
    const titleEl = document.getElementById('pageTitle');
    const crumbEl = document.getElementById('breadcrumbCurrent');

    function keyFor(btn) {
        return btn.dataset.hash || btn.dataset.bsTarget.replace('#', '');
    }

    tabButtons.forEach(btn => {
        btn.addEventListener('shown.bs.tab', () => {
            const label = btn.dataset.title || btn.textContent.trim();
            if (crumbEl) crumbEl.textContent = label;
            document.title = `${label} | ${document.title.split('|').pop().trim()}`;
            history.replaceState(null, '', `#${keyFor(btn)}`);
            if (!desktop()) body.classList.remove('sidebar-open');
        });
    });

    function showByHash(hash) {
        const wanted = (hash || '').replace(/^#/, '');
        if (!wanted) return false;
        const btn = tabButtons.find(b => keyFor(b) === wanted || b.dataset.bsTarget === `#${wanted}`);
        if (btn && window.bootstrap) {
            window.bootstrap.Tab.getOrCreateInstance(btn).show();
            return true;
        }
        return false;
    }

    window.DHHS = Object.assign(window.DHHS || {}, { showTab: showByHash });
    window.addEventListener('hashchange', () => showByHash(location.hash));
    showByHash(location.hash);

    // ----- Fullscreen -----
    document.getElementById('fullscreenBtn')?.addEventListener('click', () => {
        if (!document.fullscreenElement) document.documentElement.requestFullscreen?.();
        else document.exitFullscreen?.();
    });
})();
