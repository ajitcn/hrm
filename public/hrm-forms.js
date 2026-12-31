import { initializeWorkspace, initializePayRules } from './hrm.js?v=74';
import { initializeDatePickers } from './hrm-date-picker.js?v=4';
import { attachAttendanceLocation } from './hrm-attendance-location.js?v=4';
import { initializeOrganizationSettings } from './hrm-organization-settings.js?v=3';
import { initializePerformance } from './hrm-performance.js?v=4';

const shellSelector = '[data-hrm-shell]';
const tokenField = document.querySelector('meta[name="hrm-csrf-field"]').content;
const tokenMeta = document.querySelector('meta[name="hrm-csrf-token"]');
const feedbackMeta = document.querySelector('meta[name="hrm-form-feedback"]');
const editorCloseMeta = document.querySelector('meta[name="hrm-editor-close"]');
const signInUrl = new URL(document.querySelector('meta[name="hrm-sign-in-url"]').content, document.baseURI);
let feedbackMessages = JSON.parse(feedbackMeta.content);
let workspace;
let pending = false;
let postQueue = Promise.resolve();
let displayedPage = new URL(location.href);
const privateRecordViews = new WeakMap();

function initializePayEditor(signal) {
    const dialog = document.querySelector('[data-pay-editor]');
    if (!dialog) return;
    const panel = dialog.querySelector('section');
    const title = dialog.querySelector('h2');
    let session;
    const clear = () => {
        session?.abort();
        panel.replaceChildren();
    };
    signal.addEventListener('abort', clear, { once: true });
    dialog.querySelector('header button').addEventListener('click', () => dialog.close(), { signal });
    dialog.addEventListener('close', clear, { signal });

    // Menus can be repositioned outside the table when opened.
    document.addEventListener('click', async (event) => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const url = new URL(link.href);
        if (!inWorkspace(url) || !/\/(?:employees\/(?:\d+\/payroll|onboarding\/\d+)|payroll\/(?:statutory|inputs))$/.test(url.pathname)
            || !/^#(?:edit-salary-structure|salary-structure|statutory-\d+|statutory-defaults|starting-salary|new-payroll-input)$/.test(url.hash)) return;
        event.preventDefault();
        const popup = link.closest('[popover]');
        if (popup?.matches(':popover-open')) popup.hidePopover();
        const disclosure = link.closest('details');
        if (disclosure) disclosure.open = false;
        clear();
        session = new AbortController();
        const local = session.signal;
        title.textContent = link.textContent.trim();
        panel.textContent = 'Loading salary settings…';
        dialog.showModal();
        try {
            const response = await fetch(url, { signal: local, mode: 'same-origin', cache: 'no-store', redirect: 'error' });
            if (!response.ok) throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (local.aborted) return;
            const shell = page.querySelector(shellSelector);
            if (!shell || shell.dataset.workspaceScope !== document.querySelector(shellSelector).dataset.workspaceScope) throw new Error();
            const source = shell.querySelector(url.hash + '[data-record-editor]');
            const form = source?.querySelector('form[method="post" i]');
            if (!source || !form) {
                panel.textContent = source?.querySelector('p')?.textContent || 'This salary cannot be edited here. Check the effective month, payroll lock and access.';
                return;
            }
            const profile = form.elements.namedItem('correction_profile');
            if (profile && url.hash === '#edit-salary-structure') {
                const expected = url.searchParams.get('profile');
                if (expected && profile.value !== expected) {
                    panel.textContent = 'Only the latest salary structure can be corrected. Choose its effective month or revise salary.';
                    return;
                }
            }
            if (url.hash === '#new-payroll-input') {
                const employee = form.elements.namedItem('employee_id');
                employee.value = url.searchParams.get('employee_id');
                if (!employee.value) {
                    panel.textContent = 'This employee is unavailable for a payroll adjustment.';
                    return;
                }
                form.dataset.payAdjustment = 'true';
            }
            form.querySelector('[data-record-editor-close]')?.addEventListener('click', () => dialog.close(), { signal: local });
            const heading = source.querySelector('h2');
            title.textContent = heading?.textContent || title.textContent;
            heading?.remove();
            form.dataset.payReturn = url.pathname;
            panel.replaceChildren(...source.childNodes);
            initializePayRules(panel, local);
            initializeDatePickers(local, panel);
        } catch {
            if (!local.aborted) panel.textContent = 'Unable to load this salary. Check your access and try again.';
        }
    }, { signal });
}

function mountWorkspace(hash = location.hash) {
    workspace?.abort();
    workspace = new AbortController();
    initializeWorkspace(workspace.signal, hash);
    initializeDatePickers(workspace.signal);
    initializePayEditor(workspace.signal);
    initializePerformance(workspace.signal);
    initializePrivateRecordViews(workspace.signal);
    initializeOrganizationSettings(workspace.signal);
    if (document.querySelector('[data-attendance-map], [data-location-pin-editor], [data-attendance-radius-test], [data-attendance-radius-presets]')) {
        mountLocationTools(workspace.signal);
    }
}

async function mountLocationTools(signal) {
    try {
        const [maps, pins, radius] = await Promise.all([
            import('./hrm-attendance-map.js?v=28'),
            import('./hrm-attendance-pin-links.js'),
            import('./hrm-attendance-radius-test.js'),
        ]);
        // A filter or form submission may already have replaced this workspace.
        if (signal.aborted) return;
        maps.initializeAttendanceMaps(signal, searchAttendanceMap);
        pins.initializeAttendancePinLinks(signal);
        for (const editor of document.querySelectorAll('[data-attendance-radius-test]')) {
            radius.connectAttendanceRadiusTest(editor, testAttendanceRadius, signal);
        }
    } catch {
        if (signal.aborted) return;
        for (const message of document.querySelectorAll('[data-attendance-map-status]')) {
            message.hidden = false;
            message.textContent = 'Map tools unavailable. Reload to retry or enter coordinates manually.';
        }
        for (const panel of document.querySelectorAll('[data-attendance-map-coordinates]')) panel.open = true;
    }
}

function inWorkspace(url, shell = document.querySelector(shellSelector)) {
    const roots = JSON.parse(shell?.dataset.workspaceRoots ?? '[]');
    return roots.some((entry) => {
        const root = new URL(entry);
        if (url.origin !== root.origin) return false;
        if (!root.pathname.endsWith('/')) return url.pathname === root.pathname;
        return url.pathname === root.pathname.slice(0, -1) || url.pathname.startsWith(root.pathname);
    });
}

function updateToken(token) {
    if (!token || token === tokenMeta.content) return;
    tokenMeta.content = token;
    document.querySelectorAll(`input[type="hidden"][name="${CSS.escape(tokenField)}"]`).forEach((field) => {
        field.value = token;
        field.defaultValue = token;
    });
}

function submission(form, submitter) {
    if (form.hasAttribute('data-native-submit') || submitter?.hasAttribute('data-native-submit')) return null;

    // Named controls, such as action, can shadow the form's DOM properties.
    const attribute = (name) => submitter?.getAttribute('form' + name) ?? Element.prototype.getAttribute.call(form, name);
    const target = attribute('target') ?? document.querySelector('base[target]')?.getAttribute('target');
    const method = (attribute('method') || 'get').toUpperCase();
    const action = attribute('action');
    const url = action ? new URL(action, document.baseURI) : new URL(location.href);
    if ((target && target !== '_self') || !['GET', 'POST'].includes(method) || url.origin !== location.origin) return null;

    const data = new FormData(form, submitter ?? undefined);
    const encoding = (attribute('enctype') || 'application/x-www-form-urlencoded').toLowerCase();
    if (method === 'POST' && encoding === 'multipart/form-data') return { url, method, body: data };
    const params = new URLSearchParams();
    for (const [key, value] of data) {
        params.append(key, typeof value === 'string' ? value : value.name);
    }
    if (method === 'GET') {
        url.search = params.toString();
        return { url, method };
    }
    if (encoding === 'application/x-www-form-urlencoded') return { url, method, body: params };
    return null;
}

function showError(form, message, offerSignIn = false) {
    form.closest('.admin-main')?.querySelectorAll(':scope > .feedback').forEach((notice) => notice.remove());
    for (const field of form.querySelectorAll('input[type="password"], input[autocomplete$="-password"]')) {
        field.value = '';
    }
    let feedback = form.querySelector('[data-form-feedback]');
    if (!feedback) {
        feedback = document.createElement('p');
        feedback.className = 'feedback error form-feedback';
        feedback.dataset.formFeedback = '';
        feedback.setAttribute('role', 'alert');
        feedback.tabIndex = -1;
        form.prepend(feedback);
    }
    feedback.textContent = message;
    if (offerSignIn && signInUrl.origin === location.origin) {
        const link = document.createElement('a');
        link.href = signInUrl.href;
        link.textContent = feedbackMessages.signIn;
        feedback.append(' ', link);
    }
    feedback.focus();
}

function checkResponse(response, method) {
    if (response.ok) return;
    throw new Error(feedbackMessages[response.status] ?? feedbackMessages[method === 'POST' ? 'unconfirmed' : 'loadFailed']);
}

function postForm(url, body, signal) {
    // Map suggestions and form saves share one session and can each rotate its CSRF token.
    const request = postQueue.then(async () => {
        signal?.throwIfAborted();
        if (body.has(tokenField)) body.set(tokenField, tokenMeta.content);
        const result = await fetch(url, {
            mode: 'same-origin',
            credentials: 'same-origin',
            cache: 'no-store',
            method: 'POST',
            body,
            signal,
            redirect: 'error',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-HRM-Form': '1' },
        });
        updateToken(result.headers.get('X-HRM-CSRF'));
        return result;
    });
    postQueue = request.catch(() => {});
    return request;
}

function initializePrivateRecordViews(signal) {
    for (const form of document.querySelectorAll('[data-private-reveal]')) {
        const result = form.nextElementSibling;
        const fields = [...result.querySelectorAll('[data-private-field]')];
        const dialog = form.closest('dialog');
        const view = { result, fields, dialog, revision: 0 };
        privateRecordViews.set(form, view);

        const clear = () => {
            view.revision++;
            result.hidden = true;
            fields.forEach((field) => { field.textContent = ''; });
            form.reset();
            form.querySelector('[data-form-feedback]')?.remove();
            form.hidden = false;
        };
        dialog?.addEventListener('close', clear, { signal });
        window.addEventListener('pagehide', () => {
            clear();
            dialog?.close();
        }, { signal });
        result.querySelector('[data-private-reveal-hide]').addEventListener('click', () => {
            clear();
            form.querySelector('select').focus();
        }, { signal });
    }
}

async function showPrivateRecord(request, form) {
    const view = privateRecordViews.get(form);
    const revision = view.revision;
    const stillOpen = () => form.isConnected && view.revision === revision && (!view.dialog || view.dialog.open);
    try {
        // Let the request finish rotating CSRF even if the viewer dismisses the dialog.
        const response = await postForm(request.url, request.body);
        if (!stillOpen()) return;
        const result = (response.headers.get('Content-Type') ?? '').includes('application/json') ? await response.json() : {};
        if (!stillOpen()) return;
        if (typeof result.error === 'string') throw new Error(result.error);
        checkResponse(response, request.method);
        if (typeof result.values !== 'object' || result.values === null) throw new Error(feedbackMessages.unexpectedPage);

        for (const field of view.fields) {
            const value = result.values[field.dataset.privateField];
            field.textContent = typeof value === 'string' && value !== '' ? value : 'Not recorded';
        }
        form.hidden = true;
        view.result.hidden = false;
        view.result.querySelector('h3').focus();
    } catch (error) {
        if (stillOpen()) throw error;
    }
}

async function requestAttendanceMap(url, fields, signal) {
    if (pending) throw new Error('Wait for the current form to finish.');
    try {
        const body = new URLSearchParams({ ...fields, [tokenField]: tokenMeta.content });
        const response = await postForm(url, body, signal);
        if (!(response.headers.get('Content-Type') ?? '').includes('application/json')) {
            checkResponse(response, 'POST');
            throw new Error('The map search service returned an unexpected response.');
        }
        const data = await response.json();
        if (data.location) throw new Error('Sign in again before searching the map.');
        if (typeof data.error === 'string') throw new Error(data.error);
        checkResponse(response, 'POST');
        return data;
    } catch (error) {
        if (error instanceof TypeError) throw new Error('The map search could not be reached. Try again.');
        throw error;
    }
}

async function searchAttendanceMap(url, fields, signal) {
    const data = await requestAttendanceMap(url, fields, signal);
    const valid = fields.pin_link ? typeof data.pinLink === 'string' : Array.isArray(data.results);
    if (!valid) throw new Error('The map search service returned an unexpected response.');
    return data;
}

async function testAttendanceRadius(url, fields, signal) {
    const { preview } = await requestAttendanceMap(url, fields, signal);
    if (!preview || !['inside', 'boundary', 'outside'].includes(preview.status)) {
        throw new Error('The radius test returned an unexpected response.');
    }
    return preview;
}

async function requestPage(request, form) {
    const { url, method, body } = request;
    const options = { mode: 'same-origin', credentials: 'same-origin', cache: 'no-store' };
    if (method === 'GET') return fetch(url, options);

    const result = await postForm(url, body);
    checkResponse(result, method);

    if (!(result.headers.get('Content-Type') ?? '').includes('application/json')) return result;
    const { location: redirect } = await result.json();
    if (typeof redirect !== 'string' || !redirect) throw new Error(feedbackMessages.noPage);
    const destination = new URL(redirect, url);
    if (destination.origin !== location.origin) throw new Error(feedbackMessages.wrongDestination);
    // Consume the existing CI redirect notice on the filtered list, retaining the employee context.
    const savedAdjustment = form.dataset.payAdjustment && destination.pathname.startsWith(form.dataset.payReturn + '/')
        && /^\d+$/.test(destination.pathname.slice(form.dataset.payReturn.length + 1));
    if (form.closest('[data-pay-editor]') && (destination.pathname === form.dataset.payReturn || savedAdjustment)) {
        request.redirectHash = '';
        return fetch(displayedPage, options);
    }
    request.redirectHash = destination.hash;
    if (destination.pathname === displayedPage.pathname && !destination.search && !destination.hash) {
        for (const search of document.querySelectorAll('form[data-record-search]')) {
            if (new URL(search.getAttribute('action') || location.href, document.baseURI).pathname !== destination.pathname) continue;
            // Only carry applied values for this page's filters, ignoring unsaved edits and unrelated URL parameters.
            const filters = new Set(Array.from(search.elements, (field) => field.name));
            for (const [name, value] of displayedPage.searchParams) {
                if (name && name !== tokenField && name !== 'page' && filters.has(name)) {
                    destination.searchParams.append(name, value);
                }
            }
            break;
        }
    }
    const page = await fetch(destination, options);
    const signInLanding = form.dataset.signInLanding;
    if (signInLanding && [403, 404].includes(page.status)) {
        const landing = new URL(signInLanding, document.baseURI);
        if (landing.origin === location.origin && destination.pathname !== landing.pathname) {
            // Shield can restore a link from before sign-in that this account cannot open.
            request.redirectHash = '';
            return fetch(landing, options);
        }
    }
    return page;
}

async function renderPage(response, request, form) {
    checkResponse(response, request.method);
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const shell = page.querySelector(shellSelector);
    if (!shell) throw new Error(feedbackMessages.unexpectedPage);

    const currentShell = document.querySelector(shellSelector);
    const url = new URL(response.url);
    const withinWorkspace = inWorkspace(request.url, currentShell);
    const protectedSubmission = currentShell?.hasAttribute('data-workspace-scope')
        && (withinWorkspace || (request.method === 'POST' && !form.hasAttribute('data-hrm-sign-out')));
    if (protectedSubmission && !shell.hasAttribute('data-workspace-scope')
        && url.origin === signInUrl.origin && url.pathname === signInUrl.pathname) {
        showError(form, feedbackMessages.sessionExpired, true);
        return;
    }
    if (withinWorkspace && (!inWorkspace(url, currentShell) || shell.dataset.workspaceScope !== currentShell.dataset.workspaceScope)) {
        throw new Error(feedbackMessages.workspaceUnavailable);
    }
    if (withinWorkspace) url.hash = request.method === 'GET' ? request.url.hash : request.redirectHash ?? '';
    const sameSection = url.pathname === displayedPage.pathname;
    const resultsHeading = request.method === 'GET' && sameSection
        ? form.closest('.record-toolbar')?.querySelector('h2') : null;
    const error = shell.querySelector('.feedback.error[role="alert"]');
    updateToken(page.querySelector('meta[name="hrm-csrf-token"]')?.content);
    // File reviews must replace stale rows and confirmation controls even on validation errors.
    if (sameSection && error && request.method === 'POST' && !form.hasAttribute('data-page-feedback')) {
        showError(form, error.textContent);
        return;
    }

    // Language changes refresh the workspace through AJAX, including labels initialized outside the page body.
    document.documentElement.lang = page.documentElement.lang || document.documentElement.lang;
    const pageFeedback = page.querySelector('meta[name="hrm-form-feedback"]');
    if (pageFeedback) feedbackMessages = JSON.parse(pageFeedback.content);
    const pageEditorClose = page.querySelector('meta[name="hrm-editor-close"]');
    if (pageEditorClose) editorCloseMeta.content = pageEditorClose.content;

    // Preserve the selected platform tab when a save returns to the same route.
    const currentTab = location.hash || displayedPage.hash;
    if (sameSection && !url.hash && request.method === 'POST'
        && [...shell.querySelectorAll('[data-tabs] a')].some((link) => link.hash === currentTab)) {
        url.hash = currentTab;
    }

    if (withinWorkspace) {
        if (url.href !== location.href) {
            if (request.method === 'POST') history.replaceState(null, '', url);
            else history.pushState(null, '', url);
        }
        displayWorkspacePanel(currentShell, shell, page.title, url, resultsHeading);
        return;
    }

    const current = new URL(location.href);
    if (url.href !== current.href) {
        if (request.method === 'POST' && sameSection) history.replaceState(null, '', url);
        else history.pushState(null, '', url);
    }
    displayedPage = url;
    document.title = page.title;
    document.body.className = page.body.className;
    document.querySelector(shellSelector).replaceWith(shell);
    document.dispatchEvent(new Event('hrm:shell-replaced'));
    mountWorkspace();

    focusUpdatedWorkspace(shell.querySelector('#main-content'), resultsHeading, url.hash);
}

function focusUpdatedWorkspace(main, previousHeading, hash) {
    if (!main || main.querySelector('dialog[open]')) return;

    let target = main.querySelector('.feedback');
    if (!target && hash.length > 1) {
        // AJAX history updates do not follow fragments the way a normal navigation does.
        let id = hash.slice(1);
        try {
            id = decodeURIComponent(id);
        } catch {
            // A literal percent sign can be part of an element ID.
        }
        const linkedSection = main.ownerDocument.getElementById(id);
        if (main.contains(linkedSection) && !linkedSection.closest('[hidden], dialog:not([open])')) {
            target = linkedSection;
        }
    }
    if (!target && previousHeading) {
        target = [...main.querySelectorAll('.record-toolbar h2')].find((heading) =>
            previousHeading.id ? heading.id === previousHeading.id : heading.textContent === previousHeading.textContent,
        );
    }
    target ??= main;
    if (target.tabIndex < 0) target.tabIndex = -1;
    target.focus();
}

function displayWorkspacePanel(current, next, title, url, resultsHeading) {
    const rail = current.querySelector('.rail');
    const scroll = rail.scrollTop;
    const oldMenus = current.querySelectorAll('.module-nav');
    const newMenus = next.querySelectorAll('.module-nav');
    oldMenus.forEach((menu, index) => menu.replaceWith(newMenus[index]));
    current.querySelector('.mobile-nav').open = false;
    current.querySelector('.account-menu').open = false;
    current.querySelector('.topbar-context strong').textContent = next.querySelector('.topbar-context strong').textContent;
    const main = next.querySelector('#main-content');
    current.querySelector('#main-content').replaceWith(main);
    displayedPage = url;
    document.title = title;
    mountWorkspace(url.hash);
    rail.scrollTop = scroll;
    focusUpdatedWorkspace(main, resultsHeading, url.hash);
}

async function submitForm(request, form, button) {
    if (pending) return;

    pending = true;
    form.querySelector('[data-form-feedback]')?.remove();
    form.setAttribute('aria-busy', 'true');
    if (button) {
        button.disabled = true;
        button.setAttribute('data-submitting', '');
    }

    try {
        if (privateRecordViews.has(form)) {
            await showPrivateRecord(request, form);
        } else {
            await attachAttendanceLocation(form, request.body);
            await renderPage(await requestPage(request, form), request, form);
        }
    } catch (error) {
        const message = error instanceof TypeError
            ? feedbackMessages[request.method === 'POST' ? 'unconfirmed' : 'unreachable']
            : error.message;
        showError(form, message);
    } finally {
        if (button) {
            button.disabled = false;
            button.removeAttribute('data-submitting');
        }
        form.removeAttribute('aria-busy');
        pending = false;
    }
}

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;

    const button = event.submitter;
    const request = submission(form, button);
    if (!request) return;
    event.preventDefault();
    submitForm(request, form, button);
});

mountWorkspace();
window.addEventListener('pagehide', (event) => {
    const shell = document.querySelector(shellSelector);
    if (event.persisted && shell?.hasAttribute('data-workspace-scope')) shell.hidden = true;
});
window.addEventListener('pageshow', (event) => {
    const shell = document.querySelector(shellSelector);
    if (event.persisted && shell?.hasAttribute('data-workspace-scope')) location.reload();
});
window.addEventListener('popstate', () => {
    if (document.querySelector(shellSelector)?.hidden) return;
    const url = new URL(location.href);
    // AJAX filters can add history entries without loading a new document.
    if (url.pathname !== displayedPage.pathname || url.search !== displayedPage.search) {
        location.reload();
    }
});
