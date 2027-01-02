import { datePickerValue } from './hrm-date-picker.js';

// Derive destinations from the server-rendered menu, including after AJAX navigation.
export function initializeShortcuts(signal) {
    const shell = document.querySelector('[data-workspace-scope]');
    const dialog = shell?.querySelector('[data-finder]');
    if (!dialog) return;
    const listen = (node, event, fn) => node?.addEventListener(event, fn, {signal});
    const links = [...shell.querySelectorAll('#desktop-sidebar a.module-link[title]')];
    const page = suffix => links.find(a => new URL(a.href).pathname.endsWith('/' + suffix));
    const employees = page('employees');
    const org = location.pathname.match(/\/organization\/\d+(?=\/|$)/)?.[0] || '';
    const scope = shell.dataset.recordViewKey + ':' + shell.dataset.workspaceScope + org;
    const key = name => scope + ':' + name;
    function read(name) {
        try { const rows = JSON.parse(localStorage.getItem(key(name))); return Array.isArray(rows) ? rows : []; }
        catch { return []; }
    }
    function save(name, rows) {
        try { localStorage.setItem(key(name), JSON.stringify(rows)); } catch { /* Private browsing */ }
    }
    const element = (tag, text, css) => {
        const node = document.createElement(tag);
        node.textContent = text;
        if (css) node.className = css;
        return node;
    };
    const current = links.find(a => new URL(a.href).pathname === location.pathname);
    if (current) save('recent', [current.pathname, ...read('recent').filter(path => path !== current.pathname)].slice(0, 5));
    const trigger = shell.querySelector('[data-find-trigger]');
    const input = dialog.querySelector('input');
    const results = dialog.querySelector('[data-find-results]');
    trigger.hidden = false;
    function render() {
        results.replaceChildren();
        const term = input.value.trim();
        const pins = read('pins');
        const seen = new Set();
        const add = (label, url, pin = false) => {
            const row = element('div', '', 'finder-row');
            const a = element('a', label);
            a.href = url;
            row.append(a);
            if (pin) {
                const pinned = pins.includes(a.pathname);
                const star = element('button', pinned ? '★' : '☆', 'quiet');
                star.type = 'button';
                star.setAttribute('aria-label', (pinned ? 'Unpin ' : 'Pin ') + label);
                listen(star, 'click', () => {
                    save('pins', pinned ? pins.filter(path => path !== a.pathname) : [...pins, a.pathname]);
                    render();
                });
                row.append(star);
            }
            results.append(row);
        };
        if (employees && term) {
            const url = new URL(employees.href);
            url.searchParams.set('q', term);
            add('Search employees for “' + term + '”', url);
        }
        function group(title, items) {
            let first = true;
            for (const a of items) {
                if (!a || seen.has(a.href) || !a.title.toLowerCase().includes(term.toLowerCase())) continue;
                seen.add(a.href);
                if (first) results.append(element('h3', title));
                first = false;
                add(a.title, a.href, true);
            }
        }
        const resolve = path => links.find(a => a.pathname === path);
        group('Favorites', pins.map(resolve));
        group('Recent pages', read('recent').map(resolve));
        group('All pages', links);
        if (!results.children.length) results.append(element('p', 'No matching pages.'));
    }
    function open() {
        if (document.querySelector('dialog[open]')) return;
        input.value = '';
        render();
        dialog.showModal();
        input.focus();
    }
    listen(trigger, 'click', open);
    listen(dialog.querySelector('[data-find-close]'), 'click', () => dialog.close());
    listen(input, 'input', render);
    listen(input, 'keydown', e => {
        if (e.key === 'Enter') results.querySelector('a')?.click();
    });
    listen(document, 'keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); open(); }
    });
    const main = shell.querySelector('main');
    signal.addEventListener('abort', () => {
        dialog.close();
        results.replaceChildren();
        shell.querySelectorAll('.phone-dock,.notification-shortcut,.network-hint').forEach(node => node.remove());
    }, {once: true});
    const hint = element('div', 'Offline · Reconnect before saving', 'network-hint');
    hint.setAttribute('role', 'status');
    shell.append(hint);
    const connectivity = () => { hint.hidden = navigator.onLine; };
    listen(window, 'online', connectivity);
    listen(window, 'offline', connectivity);
    connectivity();
    const start = main.querySelector('.attendance-session-start time[datetime]');
    if (start && main.querySelector('[data-clock-action="out"]') && Number.isFinite(Date.parse(start.dateTime))) {
        const clock = element('strong', '', 'session-clock');
        start.after(clock);
        const tick = () => {
            const seconds = Math.max(0, Math.floor((Date.now() - Date.parse(start.dateTime)) / 1000));
            clock.textContent = ' · Elapsed ' + [Math.floor(seconds / 3600), Math.floor(seconds / 60) % 60, seconds % 60]
                .map(n => String(n).padStart(2, '0')).join(':');
        };
        tick();
        const timer = setInterval(tick, 1000);
        signal.addEventListener('abort', () => clearInterval(timer), {once: true});
    }
    const overview = main.querySelector('.org-dashboard');
    const payroll = main.querySelector('.payroll-workspace');
    if (overview || payroll) {
        const shortcuts = element('nav', '', 'work-links');
        shortcuts.setAttribute('aria-label', overview ? 'Frequent actions' : 'Payroll guide');
        const options = overview
            ? [['employees','Employees'], ['attendance/register','Monthly grid','grid'], ['attendance/register','Open sessions','open'],
                ['approvals','Approvals'], ['leave','Leave'], ['payroll/preparation','Process payroll'], ['reports','Reports']]
            : [['payroll/dashboard','Payroll overview'], ['payroll/preparation','Process payroll'],
                ['payroll/salaries','Salaries'], ['payroll/final','Review and publish']];
        for (const [suffix, label, filter] of options) {
            const source = page(suffix);
            if (!source) continue;
            const url = new URL(source.href);
            if (filter) url.searchParams.set(filter === 'grid' ? 'view' : 'status', filter);
            const link = element('a', label);
            link.href = url;
            if (source.pathname === location.pathname) link.setAttribute('aria-current','page');
            shortcuts.append(link);
        }
        if (shortcuts.children.length) (overview || payroll).prepend(shortcuts);
    }
    const dirty = new Set();
    listen(document, 'input', event => {
        const form = event.target.form;
        if (event.isTrusted && form?.method === 'post' && form.closest('main,dialog')) dirty.add(form);
    });
    const changed = () => [...dirty].some(form => form.isConnected);
    listen(window, 'beforeunload', event => {
        if (changed()) { event.preventDefault(); event.returnValue = true; }
    });
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || !changed() || link.hash && link.pathname === location.pathname && link.search === location.search
            || link.target || link.download || event.ctrlKey || event.metaKey) return;
        if (!confirm('Leave this page and discard unsaved changes?')) {
            event.preventDefault();
            event.stopImmediatePropagation();
        } else dirty.clear();
    }, {capture:true, signal});
    listen(document, 'submit', event => {
        if (event.target.hasAttribute('data-native-submit')) dirty.delete(event.target);
    });
    let pull = null;
    listen(main, 'touchstart', e => {
        pull = !scrollY && !main.scrollTop && e.touches.length === 1 && !e.target.closest('input,button,a,textarea,select,dialog,form,.table-wrap,.month-scroll')
            ? e.touches[0] : null;
    });
    listen(main, 'touchend', e => {
        const point = e.changedTouches[0];
        if (pull && point.clientY - pull.clientY > 130 && Math.abs(point.clientX - pull.clientX) < 45
            && !changed() && navigator.onLine && !document.querySelector('dialog[open], form[aria-busy="true"]')
            && matchMedia('(display-mode: standalone)').matches) location.reload();
        pull = null;
    });
    for (const table of main.querySelectorAll('[data-record-table] table')) {
        if (table.closest('[data-adjustment-grid]')) continue;
        const wrapper = table.closest('[data-record-table]');
        const headers = [...table.querySelectorAll('thead tr:first-child > th')];
        const rows = [...table.tBodies[0]?.rows || []];
        if (headers.length < 4 || !rows.length || rows.some(r => r.cells.length !== headers.length)) continue;
        const storage = 'columns:' + location.pathname + ':' + headers.map(h => h.textContent.trim()).join('|');
        const hidden = new Set(read(storage));
        const picker = element('details', '', 'column-picker');
        picker.append(element('summary', 'Columns'));
        headers.forEach((header, index) => {
            if (!index || header.classList.contains('record-action-column') || header.querySelector('input,button')) return;
            const label = element('label', header.textContent.trim());
            const box = document.createElement('input');
            box.type = 'checkbox';
            box.checked = !hidden.has(index);
            const apply = () => {
                header.hidden = !box.checked;
                for (const row of rows) row.cells[index].hidden = !box.checked;
            };
            listen(box, 'change', () => {
                if (box.checked) hidden.delete(index); else hidden.add(index);
                save(storage, [...hidden]);
                apply();
            });
            apply();
            label.prepend(box);
            picker.append(label);
        });
        wrapper.prepend(picker);
    }
    const heading = main?.querySelector('.workspace-heading');
    const template = main.querySelector('[data-job-template]');
    listen(template, 'change', () => {
        const fields = JSON.parse(template.value || '{}');
        for (const name of ['branch_id', 'department_id', 'designation_id']) {
            template.form.elements.namedItem(name).value = fields[name] ?? '';
        }
    });
    const operation = main.querySelector('#quick-job select[name="operation"]');
    for (const link of main.querySelectorAll('[data-quick-field]')) {
        listen(link, 'click', () => {
            if (!operation) return;
            operation.value = link.dataset.quickField;
            operation.dispatchEvent(new Event('change'));
        });
    }
    const branch = main?.querySelector('form[method="get" i] select[name="branch"]');
    if (branch && heading && branch.options.length > 1) {
        const switcher = branch.cloneNode(true);
        switcher.removeAttribute('id');
        switcher.removeAttribute('name');
        switcher.className = 'branch-switcher';
        switcher.value = branch.value;
        switcher.setAttribute('aria-label', 'Filter this page by branch');
        listen(switcher, 'change', () => {
            branch.value = switcher.value;
            branch.form.requestSubmit();
        });
        heading.append(switcher);
    }
    // Restore filters only on request so a bookmarked URL always wins.
    for (const form of main.querySelectorAll('form[method="get" i]')) {
        const controls = [...form.elements].filter(c => ['month','branch','from','to'].includes(c.name));
        if (!controls.length || !form.closest('.filter-panel')) continue;
        const name = 'filters:' + new URL(form.action).pathname;
        const saved = read(name);
        const restore = element('button', 'Use last filters', 'quiet');
        restore.type = 'button';
        const valid = (field, value) => field.tagName === 'SELECT'
            ? [...field.options].some(option => option.value === value)
            : /^\d{4}-\d\d(-\d\d)?$/.test(value);
        if (controls.some(c => saved.some(pair => pair?.[0] === c.name && valid(c, pair[1]) && datePickerValue(c) !== pair[1]))) {
            form.append(restore);
            listen(restore, 'click', () => {
                const url = new URL(form.action);
                for (const c of form.querySelectorAll('input[type=hidden][name="view"]')) url.searchParams.set(c.name, c.value);
                for (const c of controls) {
                    const value = saved.find(pair => pair?.[0] === c.name)?.[1];
                    if (valid(c, value)) url.searchParams.set(c.name, value);
                }
                location.assign(url);
            });
        }
        form.addEventListener('submit', () => save(name, controls.map(c => [c.name, datePickerValue(c)])), {capture:true, signal});
    }
    const notifications = page('my-notifications');
    if (notifications) {
        const bell = element('a', '', 'notification-shortcut');
        bell.setAttribute('aria-label', 'Notifications');
        bell.append(notifications.querySelector('svg')?.cloneNode(true) || '🔔');
        bell.href = notifications.href;
        bell.title = notifications.title;
        trigger.after(bell);
    }
    const home = page('my-attendance');
    if (home && !org) {
        const bar = element('nav', '', 'phone-dock');
        bar.setAttribute('aria-label', 'Employee shortcuts');
        for (const [label, link] of [['Home', home], ['Attendance', page('my-attendance/history')], ['Leave', page('my-leave')], ['Payslips', page('my-payslips')]]) {
            if (!link) continue;
            const a = element('a', label);
            a.href = link.href;
            const icon = link.querySelector('svg') || links.find(l => l.title === link.title)?.querySelector('svg');
            if (icon) a.prepend(icon.cloneNode(true));
            if (link.pathname === location.pathname) a.setAttribute('aria-current','page');
            bar.append(a);
        }
        const more = element('button', 'More', 'quiet');
        more.type = 'button';
        listen(more, 'click', () => shell.querySelector('.mobile-nav summary')?.click());
        bar.append(more);
        shell.append(bar);
    }
}
