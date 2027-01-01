(() => {
    'use strict';
    if (!window.isSecureContext || !('serviceWorker' in navigator)) return;
    const base = new URL('.', document.currentScript.src);
    if (base.origin !== location.origin) return;
    const release = document.querySelector('meta[name="hrm-release"]').content;
    const notice = document.querySelector('[data-pwa-update]');
    const offline = document.querySelector('[data-pwa-offline]');
    const message = document.querySelector('[data-pwa-message]');
    const guide = document.querySelector('.pwa-guide');
    const standalone = matchMedia('(display-mode: standalone)');
    let installed = false;
    let prompt = null;
    let dismissed = '';
    let messageTimer;
    let lastCheck = 0;
    let checking = false;

    function notify(text) {
        clearTimeout(messageTimer);
        message.textContent = text;
        message.hidden = false;
        messageTimer = setTimeout(() => { message.hidden = true; }, 6000);
    }

    function showActions() {
        for (const group of document.querySelectorAll('.pwa-actions')) {
            group.hidden = false;
            group.querySelector('[data-pwa-install]').hidden = installed || standalone.matches || navigator.standalone === true;
        }
    }

    window.addEventListener('beforeinstallprompt', event => {
        event.preventDefault();
        prompt = event;
        showActions();
    });
    window.addEventListener('appinstalled', () => {
        installed = true;
        prompt = null;
        showActions();
        notify('New Roots MyHr installed.');
    });
    standalone.addEventListener('change', showActions);
    document.addEventListener('hrm:shell-replaced', showActions);
    showActions();

    function showGuide() {
        const appleMobile = /iPad|iPhone|iPod/.test(navigator.userAgent)
            || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        guide.querySelector('[data-pwa-guide]').textContent = appleMobile
            ? 'In Safari, open Share, choose Add to Home Screen, then tap Add. Enable Open as Web App if offered.'
            : 'Open your browser menu and choose Install app or Add to Home screen. In Safari on Mac, choose File → Add to Dock. If no install option appears, open this site in Chrome or Edge or check your installed apps.';
        guide.showModal();
    }

    async function check(manual = false) {
        if (!navigator.onLine) {
            if (manual) notify('Reconnect to check for updates.');
            return;
        }
        if (checking) {
            if (manual) notify('Checking for updates…');
            return;
        }
        if (!manual && (document.hidden || Date.now() - lastCheck < 30000)) return;
        checking = true;
        lastCheck = Date.now();
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 12000);
        try {
            // A static, anonymous check must not renew an idle login or rotate a remember cookie.
            const response = await fetch(new URL('hrm-release.json', base), {
                cache: 'no-store', credentials: 'omit', redirect: 'error', signal: controller.signal,
            });
            if (!response.ok) throw new Error();
            const {version} = await response.json();
            if (!/^[a-f0-9]{24}$/.test(version)) throw new Error();
            notice.dataset.version = version;
            notice.hidden = version === release || (!manual && version === dismissed);
            if (manual && version === release) notify('New Roots MyHr is up to date.');
        } catch {
            if (manual) notify('Unable to check for updates. Please try again.');
        } finally {
            clearTimeout(timer);
            checking = false;
        }
    }

    function connection() {
        offline.hidden = navigator.onLine;
        notice.querySelector('[data-pwa-refresh]').disabled = !navigator.onLine;
    }
    window.addEventListener('offline', connection);
    window.addEventListener('online', () => {
        connection();
        notify('Back online. Check any unconfirmed changes before retrying.');
        lastCheck = 0;
        check();
    });
    connection();

    document.addEventListener('click', async event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.matches('[data-pwa-close]')) guide.close();
        if (button.matches('[data-pwa-install]')) {
            if (!prompt) return showGuide();
            const current = prompt;
            prompt = null;
            try {
                await current.prompt();
            } catch {
                showGuide();
            }
        }
        if (button.matches('[data-pwa-check]')) {
            const menu = button.closest('details');
            if (menu) menu.open = false;
            await check(true);
        }
        if (button.matches('[data-pwa-later]')) {
            dismissed = notice.dataset.version;
            notice.hidden = true;
        }
        if (button.matches('[data-pwa-refresh]')) {
            if (document.querySelector('form[aria-busy="true"], [data-submitting], dialog[open]')) {
                return notify('Finish your current action before updating.');
            }
            if (navigator.onLine && window.confirm('Refresh New Roots MyHr now? Any unsaved entries will be lost.')) {
                // Navigate with GET even when a page was originally served by a POST.
                if (location.hash) history.replaceState(history.state, '', location.pathname + location.search);
                location.replace(location.href);
            }
        }
    });

    navigator.serviceWorker.register(new URL('sw.js?v=' + release, base), {
        scope: base.href, updateViaCache: 'none',
    }).catch(() => {
        notify('App installation and the offline screen are unavailable. You can continue online.');
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
    window.addEventListener('pageshow', () => check());
    setInterval(() => check(), 15 * 60 * 1000);
    check();
})();
