import { initializeEmploymentFields, reviewField } from './hrm-employee-form.js';
import { datePickerValue, formatPickerValue } from './hrm-date-picker.js';
import { initializeStatutoryPolicy } from './hrm-statutory.js';
import { initializeShortcuts } from './hrm-shortcuts.js';

const recordViewCache = new Map();
const actionDisclosureSelector = 'details:is([data-action-popup], [data-employee-actions])';
const actionMenuSelector = ':is(.action-popup-menu, .employee-action-menu)';

function groupToolbarActions() {
    const template = document.querySelector('[data-toolbar-action-popup]');
    if (!template) return;

    const groups = document.querySelectorAll('.workspace-heading, .workspace-heading > .workspace-actions, .record-toolbar-actions, [data-page-action-group]');
    for (const group of groups) {
        const actions = [...group.querySelectorAll(':scope > a.button:not([hidden])')];
        if (actions.length < 2) continue;

        const primary = actions.find((action) => !action.classList.contains('quiet'));
        const popup = template.content.firstElementChild.cloneNode(true);
        const menu = popup.querySelector(actionMenuSelector);
        if (primary) primary.after(popup);
        else actions[0].before(popup);

        for (const action of actions) {
            if (action === primary) continue;
            const item = document.createElement('li');
            item.append(action);
            menu.append(item);
        }
    }
}

function initializeActionPopups(signal) {
    groupToolbarActions();
    if (typeof HTMLElement.prototype.showPopover !== 'function') return;

    let menuNumber = 0;
    for (const disclosure of document.querySelectorAll(actionDisclosureSelector)) {
        const summary = disclosure.querySelector('summary');
        const menu = disclosure.querySelector(actionMenuSelector);
        menu.id ||= `workspace-action-popup-${++menuNumber}`;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = summary.className;
        button.title = summary.title;
        button.setAttribute('aria-label', summary.getAttribute('aria-label'));
        button.setAttribute('aria-expanded', 'false');
        button.setAttribute('aria-controls', menu.id);
        button.setAttribute('popovertarget', menu.id);
        button.append(...summary.childNodes);
        menu.setAttribute('popover', 'auto');

        const wrapper = document.createElement('div');
        wrapper.className = disclosure.className;
        wrapper.append(button, menu);
        disclosure.replaceWith(wrapper);

        menu.addEventListener('toggle', (event) => {
            const isOpen = event.newState === 'open';
            button.setAttribute('aria-expanded', String(isOpen));
            if (!isOpen) return;

            // Keep the dropdown outside the table's scrolling container.
            const anchor = button.getBoundingClientRect();
            const gutter = 8;
            const gap = 4;
            const below = window.innerHeight - anchor.bottom - gutter - gap;
            const above = anchor.top - gutter - gap;
            const openAbove = menu.scrollHeight > below && above > below;
            menu.style.maxHeight = Math.max(0, openAbove ? above : below) + 'px';
            menu.style.left = Math.max(gutter, Math.min(anchor.right - menu.offsetWidth, window.innerWidth - menu.offsetWidth - gutter)) + 'px';
            menu.style.top = (openAbove ? anchor.top - menu.offsetHeight - gap : anchor.bottom + gap) + 'px';
        }, { signal });

        menu.addEventListener('click', (event) => {
            if (event.target.closest('a[target="_blank"]')) menu.hidePopover();
        }, { signal });
    }

    window.addEventListener('resize', () => {
        document.querySelector(`${actionMenuSelector}:popover-open`)?.hidePopover();
    }, { signal });
    window.addEventListener('scroll', (event) => {
        const menu = document.querySelector(`${actionMenuSelector}:popover-open`);
        if (menu && ! menu.contains(event.target)) menu.hidePopover();
    }, { capture: true, signal });
}

function initializeEmployeeProfileTabs(profile) {
    const tabList = profile.querySelector('[data-profile-tabs]');
    const content = profile.querySelector('[data-profile-tab-content]');
    const tabs = [...tabList.querySelectorAll('[role="tab"]')];
    const panels = tabs.map((tab) => document.getElementById(tab.getAttribute('aria-controls')));

    const select = (index) => {
        tabs.forEach((tab, position) => {
            const selected = position === index;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
            panels[position].hidden = !selected;
        });
        content.scrollTop = 0;
    };

    tabs.forEach((tab, index) => {
        const panel = panels[index];
        panel.setAttribute('role', 'tabpanel');
        panel.setAttribute('aria-labelledby', tab.id);
        panel.tabIndex = 0;
        tab.addEventListener('click', () => select(index));
        tab.addEventListener('keydown', (event) => {
            let next;
            switch (event.key) {
                case 'ArrowLeft': next = (index + tabs.length - 1) % tabs.length; break;
                case 'ArrowRight': next = (index + 1) % tabs.length; break;
                case 'Home': next = 0; break;
                case 'End': next = tabs.length - 1; break;
                default: return;
            }
            event.preventDefault();
            select(next);
            tabs[next].focus();
        });
    });
    select(0);
    tabList.hidden = false;
}

function initializeRolePermissionPicker(form, signal) {
    const search = form.querySelector('[data-role-permission-search]');
    const empty = form.querySelector('[data-role-permission-empty]');
    const total = form.querySelector('[data-role-selection-total]');
    const groups = [...form.querySelectorAll('.role-permission-group')].map((group) => ({
        element: group,
        count: group.querySelector('[data-role-permission-count]'),
        inputs: [...group.querySelectorAll('input[type="checkbox"]')],
        terms: [group.querySelector('summary > span').textContent, group.querySelector('.role-permission-options').textContent]
            .join(' ').toLowerCase().replace(/\s+/g, ' '),
    }));
    let expandedBeforeSearch;

    const updateSelection = () => {
        let selected = 0;
        for (const group of groups) {
            const count = group.inputs.filter((input) => input.checked).length;
            group.count.textContent = count + ' selected';
            group.count.hidden = count === 0;
            selected += count;
        }
        total.textContent = selected + ' selected';
    };
    const filterGroups = () => {
        const query = search.value.trim().toLowerCase().replace(/\s+/g, ' ');
        if (query && !expandedBeforeSearch) {
            expandedBeforeSearch = new Set(groups.filter((group) => group.element.open));
        }
        let matches = 0;
        for (const group of groups) {
            const visible = !query || group.terms.includes(query);
            group.element.hidden = !visible;
            if (query) group.element.open = visible;
            else if (expandedBeforeSearch) group.element.open = expandedBeforeSearch.has(group);
            if (visible) matches++;
        }
        if (!query) expandedBeforeSearch = undefined;
        empty.hidden = matches > 0;
    };
    form.addEventListener('change', (event) => {
        if (event.target.matches('input[name="permissions[]"]')) updateSelection();
    }, { signal });
    search.addEventListener('input', filterGroups, { signal });
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') event.preventDefault();
    }, { signal });
    search.closest('label').hidden = false;
    filterGroups();
    updateSelection();
}

function initializeMobileDrawer(menu, signal) {
    const drawer = menu.querySelector('.mobile-drawer');
    if (!drawer?.showModal) return;

    // Keep the ordinary disclosure usable without JS. Reuse its authorized links on each AJAX mount.
    const nav = menu.querySelector('.module-nav');
    if (nav.parentElement !== drawer) drawer.append(nav);
    const trigger = menu.querySelector('summary');
    trigger.setAttribute('aria-haspopup', 'dialog');
    const desktop = matchMedia('(min-width: 850px)');
    const close = () => {
        drawer.close();
        menu.open = false;
    };
    menu.addEventListener('toggle', () => {
        if (!menu.open || desktop.matches) return close();
        if (!drawer.open) drawer.showModal();
        revealActiveNavigation(nav);
    }, { signal });
    drawer.addEventListener('close', () => {
        if (drawer.open) return;
        menu.open = false;
        if (!desktop.matches) trigger.focus({ preventScroll: true });
    }, { signal });
    desktop.addEventListener('change', close, { signal });
    drawer.addEventListener('click', event => {
        const outside = event.target === drawer && event.clientX >= drawer.getBoundingClientRect().right;
        if (outside || event.target.closest('[data-drawer-close], a[href]')) close();
    }, { signal });

    // Only deliberate horizontal swipes dismiss the drawer. Vertical list scrolling stays native.
    let start;
    drawer.addEventListener('touchstart', event => {
        start = event.touches.length === 1 ? event.touches[0] : null;
    }, { passive: true, signal });
    drawer.addEventListener('touchend', event => {
        if (!start) return;
        const end = event.changedTouches[0];
        const distance = start.clientX - end.clientX;
        if (distance > 64 && distance > Math.abs(end.clientY - start.clientY) * 2) close();
        start = null;
    }, { passive: true, signal });
}

function revealActiveNavigation(scroller) {
    const nav = scroller?.querySelector('.workspace-nav');
    if (!nav || !scroller.clientHeight) return;

    const candidates = [
        nav.querySelector('[aria-current="page"]:not(.org-menu-group:not([open]) *)'),
        nav.querySelector('.org-menu-current > summary'),
    ];
    const active = candidates.find((candidate) => candidate?.getClientRects().length);
    if (!active) return;

    const viewport = scroller.getBoundingClientRect();
    const row = active.getBoundingClientRect();
    const inset = 8;
    if (row.bottom > viewport.bottom - inset) {
        scroller.scrollTop += row.bottom - viewport.bottom + inset;
    } else if (row.top < viewport.top + inset) {
        scroller.scrollTop -= viewport.top + inset - row.top;
    }
}

export function initializeSmtpProvider(provider, signal) {
    if (provider) {
        const { host, port, smtp_password: password } = provider.form.elements;
        const hint = provider.form.querySelector('#smtp-provider-help');
        const initialHint = 'Choose a provider to fill the server, port and encryption.';
        const originalHost = host.value;
        const originalPlaceholder = password.placeholder;
        const updateServer = () => {
            password.value = '';
            password.required = !originalHost || host.value.trim().toLowerCase() !== originalHost;
            password.placeholder = password.required ? '' : originalPlaceholder;
            hint.textContent = provider.selectedOptions[0].dataset.hint || initialHint;
        };
        provider.addEventListener('change', () => {
            const preset = provider.selectedOptions[0].dataset;
            host.value = preset.host || '';
            port.value = preset.port || '587';
            updateServer();
        }, { signal });
        host.addEventListener('input', () => {
            const server = host.value.trim().toLowerCase();
            const match = Array.from(host.list.options).find(option => option.value === server);
            provider.value = match?.dataset.provider || 'custom';
            if (provider.value !== 'custom') port.value = provider.selectedOptions[0].dataset.port;
            updateServer();
        }, { signal });
    }
}

// Mirror the server's two-decimal component check without rounding entered amounts.
export function salaryBreakdown(values, currency) {
    const minor = value => {
        const parts = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(value);
        return parts ? Number(parts[1]) * 100 + Number((parts[2] ?? '').padEnd(2, '0')) : null;
    };
    const money = amount => currency + ' ' + Math.floor(amount / 100) + '.' + String(amount % 100).padStart(2, '0');
    const [fixed, ...parts] = values.map(minor);
    if (fixed === null || parts.includes(null)) {
        return ['neutral', 'Monthly breakdown', 'Enter fixed pay and each component with up to two decimal places.'];
    }
    const sum = parts.reduce((a, b) => a + b, 0);
    const difference = fixed - sum;
    const detail = difference === 0 ? 'Matches monthly fixed pay'
        : money(Math.abs(difference)) + (difference > 0 ? ' still to allocate' : ' over fixed pay');
    return [difference === 0 ? 'success' : 'warning', 'Components · ' + money(sum), detail];
}

export function initializePayRules(root, signal) {
    for (const group of root.querySelectorAll('[data-pay-split]')) {
        const form = group.closest('form');
        const output = form.querySelector('[data-pay-split-check]');
        const comparison = form.querySelector('[data-salary-comparison]');
        const fields = ['monthly_salary', 'basic', 'housing', 'other'].map(name => form.elements.namedItem(name));
        const update = () => {
            const [tone, total, detail] = salaryBreakdown(fields.map(field => field.value), output.dataset.currency);
            output.dataset.tone = tone;
            output.querySelector('strong').textContent = total;
            output.querySelector('span').textContent = detail;
            if (comparison) {
                comparison.hidden = false;
                for (const row of comparison.querySelectorAll('[data-pay-component]')) {
                    const key = row.dataset.payComponent;
                    const value = form.elements.namedItem(key).value;
                    const before = row.cells[1].textContent;
                    const valid = s => /^\d{1,10}(?:\.\d{1,2})?$/.test(s);
                    row.cells[2].textContent = valid(value) ? value : '—';
                    row.cells[3].textContent = '—';
                    if (!valid(value) || !valid(before)) continue;
                    const cents = s => Number(s.split('.')[0]) * 100 + Number((s.split('.')[1] || '').padEnd(2,'0'));
                    const base = cents(before);
                    const change = cents(value) - base;
                    row.cells[3].textContent = (change > 0 ? '+' : '') + (change / 100).toFixed(2)
                        + (key === 'monthly_salary' && base ? ' (' + (100 * change / base).toFixed(2) + '%)' : '');
                }
            }
        };
        group.addEventListener('input', update, { signal });
        update();
    }
    for (const row of root.querySelectorAll('[data-rule-coverage]')) {
        const basis = row.querySelector('select');
        const coverage = row.dataset.ruleCoverage && basis.form.elements.namedItem(row.dataset.ruleCoverage);
        const amount = row.querySelector('[data-rule-value]');
        const name = row.querySelector('[name="deductions[other][name]"]');
        const validate = () => {
            const value = Number(amount.value);
            amount.setCustomValidity(basis.value !== 'fixed' && value > 100 ? 'Enter a rate up to 100%.' : '');
            if (name) name.required = !row.hidden && value > 0;
        };
        amount.addEventListener('input', validate, { signal });
        const updateRule = () => {
            const inherited = coverage && coverage.value === '' && coverage.selectedOptions[0]?.dataset.applies === 'yes';
            row.hidden = Boolean(coverage && !inherited && coverage.value !== 'yes');
            for (const field of row.querySelectorAll('input, select')) field.disabled = row.hidden;
            validate();
            row.querySelector('[data-rule-unit]').textContent = basis.value === 'fixed' ? 'Amount (INR)' : 'Rate (%)';
        };
        if (coverage) coverage.addEventListener('change', updateRule, { signal });
        basis.addEventListener('change', updateRule, { signal });
        basis.form.addEventListener('reset', () => queueMicrotask(updateRule), { signal });
        updateRule();
    }
    for (const panel of root.querySelectorAll('.payroll-submission')) {
        const state = panel.querySelector('[name="submission_state"]');
        const reason = panel.querySelector('[name="approval_reason"]');
        if (!state || !reason) continue;
        const updateReason = () => {
            reason.required = state.value === 'approved';
            reason.disabled = !reason.required;
            reason.closest('label').hidden = !reason.required;
        };
        state.addEventListener('change', updateReason, { signal });
        state.form?.addEventListener('reset', () => queueMicrotask(updateReason), { signal });
        updateReason();
    }
}

export function initializeWorkspace(signal, activeHash = location.hash) {
    const grid = document.querySelector('[data-adjustment-grid]');
    if (grid) {
        const search = grid.closest('[data-month-sheet]').querySelector('form[method="get" i]');
        search?.addEventListener('submit', event => {
            if (grid.querySelector('.pay-edited') && !confirm('Discard the unsaved adjustments on this page and filter employees?')) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }, {signal, capture: true});
        grid.addEventListener('input', event => {
            const row = event.target.closest('tr');
            if (!row) return;
            const fields = [...row.querySelectorAll('input[inputmode="decimal"]')];
            const dirty = fields.some(input => input.value !== '');
            row.classList.toggle('pay-edited', dirty);
            row.querySelector('input[maxlength]').required = dirty;
            const cents = fields.map(input => {
                const [whole, fraction = ''] = input.value.split('.');
                return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
            });
            row.querySelector('output').textContent = dirty && fields.every(field => field.validity.valid)
                ? ((cents[0] + cents[1] - cents[2]) / 100).toFixed(2) : '—';
        }, {signal});
    }
    initializeShortcuts(signal);
    const transfer = document.querySelector('#home-branch form');
    if (transfer && typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal) {
        for (const link of document.querySelectorAll('[data-transfer-employee]')) {
            link.setAttribute('href', '#home-branch');
            link.addEventListener('click', () => {
                const data = link.dataset;
                transfer.reset();
                transfer.elements.namedItem('employee_ids[]').value = data.transferEmployee;
                transfer.elements.namedItem('source_branch').value = data.sourceBranch;
                transfer.querySelector('[data-transfer-name]').textContent = data.employeeName;
                transfer.querySelector('[data-transfer-current]').textContent = data.branchName;
                for (const option of transfer.elements.namedItem('branch_id').options) {
                    option.disabled = option.hidden = option.value === data.sourceBranch;
                }
            }, {signal});
        }
    }
    initializeSmtpProvider(document.querySelector('[data-smtp-provider]'), signal);
    for (const toggle of document.querySelectorAll('[data-password-toggle]')) {
        const field = document.getElementById(toggle.getAttribute('aria-controls'));
        if (!field?.form) continue;

        const show = (visible) => {
            field.type = visible ? 'text' : 'password';
            toggle.textContent = visible ? 'Hide password' : 'Show password';
        };
        toggle.hidden = false;
        toggle.addEventListener('click', () => show(field.type === 'password'), { signal });
        field.form.addEventListener('submit', () => show(false), { signal });
    }
    for (const form of document.querySelectorAll('.role-editor')) {
        initializeRolePermissionPicker(form, signal);
    }
    for (const form of document.querySelectorAll('[data-correction-interval]')) {
        const type = form.elements.namedItem('request_type');
        const start = form.elements.namedItem('in_local');
        const end = form.elements.namedItem('out_local');
        const syncEndDate = () => {
            const startDate = datePickerValue(start).slice(0, 10);
            if (/^\d{4}-\d{2}-\d{2}$/.test(startDate)) {
                end.dataset.min = startDate + 'T00:00';
                end.dataset.max = startDate + 'T23:59';
            } else {
                delete end.dataset.min;
                delete end.dataset.max;
            }
            end.dispatchEvent(new Event('input'));
        };
        type.addEventListener('change', () => {
            if (type.value === 'missed_tap_out' && !start.value.trim() && form.dataset.openStart) {
                start.value = formatPickerValue(form.dataset.openStart, 'datetime-local');
                start.dispatchEvent(new Event('input'));
            }
        }, { signal });
        start.addEventListener('input', syncEndDate, { signal });
        form.addEventListener('reset', () => queueMicrotask(syncEndDate), { signal });
        syncEndDate();
    }
    for (const correction of document.querySelectorAll('[data-loan-correction]')) {
        const fields = correction.form.querySelectorAll('[data-loan-correction-field]');
        const updateCorrection = () => {
            for (const field of fields) {
                const applicable = field.dataset.loanCorrectionField.split(' ').includes(correction.value);
                const input = field.querySelector('input');
                field.hidden = !applicable;
                input.disabled = !applicable;
                input.required = applicable;
            }
        };
        correction.addEventListener('change', updateCorrection, { signal });
        updateCorrection();
    }
    const menus = document.querySelectorAll('.mobile-nav, .account-menu');
    document.addEventListener('click', (event) => {
        // The shared date picker is a separate dialog in the top layer.
        if (event.target.closest('.date-picker-dialog')) return;
        for (const panel of document.querySelectorAll('.record-toolbar .filter-panel[open]')) {
            if (!panel.contains(event.target)) panel.open = false;
        }
    }, { signal });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || event.target.closest('dialog')) return;
        const panel = event.target.closest('.record-toolbar .filter-panel[open]');
        if (!panel) return;
        panel.open = false;
        panel.querySelector('summary').focus();
        event.preventDefault();
    }, { signal });
    const bulkForm = document.querySelector('[data-employee-bulk-form]');
    if (bulkForm) {
        const workspace = bulkForm.closest('[data-employee-bulk]');
        const operation = bulkForm.elements.namedItem('operation');
        const fields = bulkForm.querySelectorAll('[data-bulk-operation]');
        const selectPage = workspace.querySelector('[data-bulk-select-page]');
        const all = selectPage?.querySelector('input');
        const employees = [...workspace.querySelectorAll('input[name="employee_ids[]"]')];
        const cards = [...workspace.querySelectorAll('[data-bulk-card-employee]')];
        const employeesById = new Map(employees.map(input => [input.value, input]));
        const countLabel = workspace.querySelector('[data-bulk-count]');
        const previewButton = workspace.querySelector('[data-bulk-preview]');
        const quickSave = bulkForm.querySelector('[data-quick-save]');
        const showOperation = () => {
            if (quickSave) {
                quickSave.textContent = ['department', 'designation', 'manager'].includes(operation.value)
                    ? 'Save changes' : 'Preview changes';
            }
            for (const field of fields) {
                const active = field.dataset.bulkOperation.split(' ').includes(operation.value);
                const input = field.querySelector('select, input');
                field.hidden = !active;
                input.disabled = !active;
                input.required = active;
            }
        };
        const updateSelection = () => {
            const count = employees.filter((employee) => employee.checked).length;
            all.checked = count === employees.length;
            all.indeterminate = count > 0 && count < employees.length;
            // Keep one submitted checkbox per employee. Cards mirror the associated form controls in List.
            for (const card of cards) card.checked = employeesById.get(card.value).checked;
            countLabel.textContent = count + ' selected';
            previewButton.disabled = count === 0 && !bulkForm.elements.namedItem('selection_xlsx')?.files.length;
        };
        operation.addEventListener('change', showOperation, { signal });
        workspace.addEventListener('change', (event) => {
            const input = event.target;
            if (input === all) {
                for (const employee of employees) employee.checked = all.checked;
            } else if (input.matches('[data-bulk-card-employee]')) {
                employeesById.get(input.value).checked = input.checked;
            } else if (! input.matches('input[name="employee_ids[]"], input[name="selection_xlsx"]')) {
                return;
            }
            updateSelection();
        }, { signal });
        showOperation();
        if (selectPage) {
            selectPage.hidden = false;
            countLabel.hidden = false;
            updateSelection();
        }
    }
    for (const panel of document.querySelectorAll('[data-employee-deductions]')) {
        const form = panel.querySelector('[data-deduction-preview]');
        if (!form) continue;

        const salaries = [...panel.querySelectorAll('[data-salary-version]')];
        const { first_month: firstMonth, months, percentage, salary_preview_version: version } = form.elements;
        const status = form.querySelector('[data-estimate-status]');
        const salarySetup = form.querySelector('[data-salary-setup-link]');
        const values = form.querySelector('[data-estimate-values]');
        const salaryValue = form.querySelector('[data-estimate-salary]');
        const monthlyValue = form.querySelector('[data-estimate-monthly]');
        const totalValue = form.querySelector('[data-estimate-total]');
        const totalLabel = form.querySelector('[data-estimate-total-label]');
        const submit = form.querySelector('button[type="submit"]');
        const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: form.dataset.currency });

        const update = () => {
            const startMonth = datePickerValue(firstMonth);
            const validMonth = /^[2-9]\d{3}-(?:0[1-9]|1[0-2])$/.test(startMonth)
                && startMonth >= (firstMonth.dataset.min ?? '');
            const salary = validMonth && salaries.find((item) => item.dataset.salaryMonth <= startMonth);
            const parts = /^(\d{1,3})(?:\.(\d{1,2}))?$/.exec(percentage.value);
            const basisPoints = parts ? Number(parts[1]) * 100 + Number((parts[2] ?? '').padEnd(2, '0')) : 0;
            const duration = Number(months.value);
            const validTerms = basisPoints >= 1 && basisPoints <= 10000
                && Number.isInteger(duration) && duration >= 1 && duration <= 120;
            const showEstimate = Boolean(salary && validTerms);

            values.hidden = !showEstimate;
            status.hidden = showEstimate;
            if (salarySetup) salarySetup.hidden = !validMonth || Boolean(salary);
            submit.disabled = !showEstimate;
            version.value = showEstimate ? salary.dataset.salaryVersion : '';

            if (!validMonth) {
                status.textContent = 'Choose the current or a future first payroll month.';
            } else if (!salary) {
                status.textContent = 'No salary is effective for the first payroll month. Choose a later month or add salary in Salary Structure.';
            } else if (!validTerms) {
                status.textContent = 'Enter a salary percentage and a duration from 1 to 120 months.';
            } else {
                const salaryMinor = Number(salary.dataset.salaryMinor);
                // Products stay within JS's safe integer range at the server's salary and percentage limits.
                const monthlyMinor = Math.floor((salaryMinor * basisPoints + 5000) / 10000);
                salaryValue.textContent = money.format(salaryMinor / 100);
                monthlyValue.textContent = money.format(monthlyMinor / 100);
                totalLabel.textContent = duration === 1 ? 'Total for 1 month' : `Total for ${duration} months`;
                totalValue.textContent = money.format(monthlyMinor * duration / 100);
            }
        };

        form.addEventListener('input', update);
        form.addEventListener('change', update);
        update();
    }

    // Keep native disclosures as the fallback for actions that open in centered dialogs.
    if (typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal) {
        document.querySelectorAll('details[data-editor-id]').forEach((details) => {
            const summary = details.querySelector(':scope > summary');
            const container = details.closest('.record-panel');
            if (!summary || !container) return;
            const panel = document.createElement('section');
            panel.id = details.dataset.editorId;
            panel.className = 'org-editor';
            panel.dataset.recordEditor = '';
            const title = document.createElement('h2');
            title.textContent = details.dataset.editorTitle ?? summary.textContent.trim();
            const link = document.createElement('a');
            link.href = '#' + panel.id;
            link.className = summary.className;
            link.dataset.editorTrigger = '';
            link.append(...summary.childNodes);
            link.setAttribute('aria-label', title.textContent);
            summary.remove();
            panel.append(title, ...details.childNodes);
            details.replaceWith(link);
            container.after(panel);
        });
    }
    for (const form of document.querySelectorAll('[data-statutory-policy]')) {
        initializeStatutoryPolicy(form, signal);
    }
    initializePayRules(document, signal);
    document.querySelectorAll('[data-employee-profile]').forEach(initializeEmployeeProfileTabs);
    initializeActionPopups(signal);
    for (const form of document.querySelectorAll('[data-user-invitation]')) {
        const role = form.elements.namedItem('role');
        const branch = form.elements.namedItem('branch_id');
        const branchField = form.querySelector('[data-invite-branch]');
        const scopeHelp = form.querySelector('[data-invite-scope-help]');
        const defaultHelp = scopeHelp.textContent;
        const blankBranch = branch.options[0];
        const organizationLabel = blankBranch.textContent;
        const updateScope = () => {
            const scope = role.selectedOptions[0]?.dataset.inviteScope;
            branch.required = scope === 'required';
            branch.disabled = scope === 'organization';
            branchField.hidden = branch.disabled;
            blankBranch.textContent = branch.required ? blankBranch.dataset.requiredLabel : organizationLabel;
            if (branch.disabled) branch.value = '';
            scopeHelp.textContent = {
                required: 'Choose the branch this manager will cover.',
                optional: 'Choose a branch or grant HR access across the organization.',
                organization: 'This custom role applies to the entire organization.',
            }[scope] ?? defaultHelp;
        };
        role.addEventListener('change', updateScope, { signal });
        updateScope();
    }
    const dialogOpeners = new WeakMap();
    const onboardingStepsByEditor = new WeakMap();
    const editorTriggers = new Map();
    const closeLabel = document.querySelector('meta[name="hrm-editor-close"]')?.content ?? 'Close';
    // List and Cards often have separate triggers for the same record dialog.
    for (const link of document.querySelectorAll('[data-hrm-shell] [data-editor-trigger][href^="#"]')) {
        const id = link.getAttribute('href').slice(1);
        if (!editorTriggers.has(id)) editorTriggers.set(id, []);
        editorTriggers.get(id).push(link);
    }
    for (const recordEditor of document.querySelectorAll('[data-hrm-shell] [data-record-editor]')) {
        if (typeof HTMLDialogElement === 'undefined' || typeof HTMLDialogElement.prototype.showModal !== 'function') break;
        const editorLinks = editorTriggers.get(recordEditor.id);
        if (!editorLinks) continue;
        const editorDate = recordEditor.querySelector('input[data-record-editor-date]');
        const title = recordEditor.querySelector('h2');
        if (!title) continue;
        const drawer = document.createElement('dialog');
        const header = document.createElement('header');
        const close = document.createElement('button');
        title.id = recordEditor.id + '-title';
        drawer.className = 'org-editor-drawer';
        if (recordEditor.hasAttribute('data-attendance-location-editor')) drawer.classList.add('attendance-location-dialog');
        if (recordEditor.querySelector('[data-onboarding-wizard]')) drawer.classList.add('onboarding-dialog');
        drawer.setAttribute('aria-labelledby', title.id);
        close.type = 'button';
        close.className = 'quiet action-button';
        close.textContent = closeLabel;
        header.append(title, close);
        recordEditor.before(drawer);
        drawer.append(header, recordEditor);
        close.addEventListener('click', () => drawer.close());
        for (const button of recordEditor.querySelectorAll('[data-record-editor-close]')) {
            button.addEventListener('click', () => drawer.close(), { signal });
        }
        drawer.addEventListener('close', () => dialogOpeners.get(drawer)?.focus({ preventScroll: true }));
        drawer.addEventListener('click', (event) => {
            if (event.target !== drawer) return;
            const bounds = drawer.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right
                || event.clientY < bounds.top || event.clientY > bounds.bottom) drawer.close();
        });
        for (const link of editorLinks) {
            link.setAttribute('aria-haspopup', 'dialog');
            link.addEventListener('click', (event) => {
                if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                if (drawer.open) return;
                const menu = link.closest('[popover]');
                const disclosure = link.closest(actionDisclosureSelector);
                const previous = link.closest('dialog[open]');
                let opener = menu?.parentElement.querySelector('button[popovertarget]') ?? disclosure?.querySelector('summary') ?? link;
                if (previous && previous !== drawer) {
                    // Transfer focus back to the directory when editing from the profile dialog.
                    opener = dialogOpeners.get(previous);
                    dialogOpeners.delete(previous);
                    previous.close();
                }
                menu?.hidePopover();
                if (disclosure) disclosure.open = false;
                if (editorDate) {
                    editorDate.value = link.dataset.editorDate
                        ? formatPickerValue(link.dataset.editorDate, 'date') : editorDate.defaultValue;
                    editorDate.dispatchEvent(new Event('input', { bubbles: true }));
                }
                if (link.dataset.editorOnboardingStep) {
                    onboardingStepsByEditor.get(recordEditor)?.(link.dataset.editorOnboardingStep);
                }
                dialogOpeners.set(drawer, opener);
                drawer.showModal();
            }, { signal });
        }
        if (activeHash === '#' + recordEditor.id) drawer.showModal();
    }

    for (const form of document.querySelectorAll('[data-onboarding-wizard]')) {
        const change = form.querySelector('[data-weekly-off-change]');
        if (change) {
            const weeklyOff = form.elements.namedItem('weekly_off_id');
            const effective = form.elements.namedItem('weekly_off_effective_date');
            const syncWeeklyOff = () => {
                const changed = (weeklyOff.value || '0') !== change.dataset.original;
                change.hidden = change.disabled = !changed;
                effective.required = changed;
            };
            weeklyOff.addEventListener('change', syncWeeklyOff, { signal });
            form.addEventListener('reset', () => queueMicrotask(syncWeeklyOff), { signal });
            syncWeeklyOff();
        }
        const steps = [...form.querySelectorAll('[data-onboarding-step]')];
        const progress = form.querySelector('.onboarding-steps');
        const markers = [...progress.querySelectorAll('.onboarding-step')];
        const next = form.querySelector('[data-onboarding-next]');
        const back = form.querySelector('[data-onboarding-back]');
        const save = form.querySelector('button[type="submit"]');
        const review = form.querySelector('.onboarding-review');
        const branch = form.querySelector('[data-onboarding-branch-field]');
        const email = form.elements.namedItem('email');
        const account = form.elements.namedItem('user_id');
        initializeEmploymentFields(form, signal);
        const editing = form.dataset.onboardingWizard === 'edit';
        const counter = form.querySelector('[data-onboarding-progress]');
        next.classList.toggle('quiet', editing);
        let step = 0;
        const visitedSteps = new Set();
        const tasks = form.elements.namedItem('tasks');
        const checklist = form.querySelector('[data-task-checklist]');
        const completed = new Set([...checklist.querySelectorAll(':checked')].map((field) => field.value));
        checklist.addEventListener('change', ({ target }) => {
            if (target.checked) completed.add(target.value);
            else completed.delete(target.value);
        });
        tasks.addEventListener('input', () => {
            checklist.replaceChildren();
            for (const task of new Set(tasks.value.split(/\r?\n/).map((line) => line.trim()).filter(Boolean))) {
                const label = document.createElement('label');
                label.className = 'onboarding-task';
                const box = document.createElement('input');
                box.type = 'checkbox';
                box.name = 'completed_tasks[]';
                box.value = task;
                box.checked = completed.has(task);
                label.append(box, task);
                checklist.append(label);
            }
        });

        if (email && account) {
            const requireEmail = () => {
                email.required = account.value === '';
                email.disabled = !email.required;
            };
            account.addEventListener('change', requireEmail);
            requireEmail();
        }
        const show = (index, focus = false) => {
            step = index;
            visitedSteps.add(step);
            steps.forEach((panel, number) => { panel.hidden = number !== step; });
            markers.forEach((marker, number) => {
                marker.classList.toggle('is-complete', number !== step && visitedSteps.has(number)
                    && ! steps[number].querySelector('input:invalid, select:invalid, textarea:invalid'));
                if (number === step) marker.setAttribute('aria-current', 'step');
                else marker.removeAttribute('aria-current');
            });
            back.hidden = step === 0;
            next.hidden = step === steps.length - 1;
            save.hidden = !editing && !next.hidden;
            counter.textContent = 'Step ' + (step + 1) + ' of ' + steps.length;
            if (next.hidden) {
                review.querySelector('[data-onboarding-name]').textContent = ['first_name', 'middle_name', 'last_name']
                    .map((field) => form.elements.namedItem(field).value.trim()).filter(Boolean).join(' ');
                review.querySelector('[data-onboarding-branch]').textContent = branch.selectedOptions[0]?.text ?? '';
                review.querySelectorAll('[data-review-extra]').forEach((row) => row.remove());
                for (const field of form.querySelectorAll('label input, label select, label textarea')) {
                    const item = reviewField(field);
                    if (!item) continue;
                    const row = document.createElement('div');
                    row.dataset.reviewExtra = '';
                    const label = document.createElement('dt');
                    label.textContent = item.label;
                    const value = document.createElement('dd');
                    value.textContent = item.value;
                    if (field === tasks) {
                        value.textContent = [...checklist.querySelectorAll('input')]
                            .map((box) => (box.checked ? 'Complete — ' : 'Open — ') + box.value).join('\n');
                    }
                    row.append(label, value);
                    review.append(row);
                }
            }
            if (focus) {
                const heading = steps[step].querySelector('h3');
                heading.tabIndex = -1;
                heading.focus({ preventScroll: true });
                const dialog = form.closest('dialog');
                if (dialog) dialog.scrollTop = 0;
            }
        };
        markers.forEach((marker, number) => {
            marker.addEventListener('click', () => show(number, true), { signal });
        });
        next.addEventListener('click', () => {
            const invalid = steps[step].querySelector('input:invalid, select:invalid, textarea:invalid');
            if (invalid) {
                invalid.reportValidity();
                return;
            }
            show(step + 1, true);
        });
        back.addEventListener('click', () => show(step - 1, true));
        form.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && event.target instanceof HTMLInputElement && step < steps.length - 1) {
                event.preventDefault();
                next.click();
            }
        });
        form.addEventListener('invalid', (event) => {
            const owner = steps.findIndex((panel) => panel.contains(event.target));
            if (owner >= 0 && event.target === form.querySelector('input:invalid, select:invalid, textarea:invalid')) {
                if (owner !== step) show(owner);
                let group = event.target.closest('details');
                while (group && form.contains(group)) {
                    group.open = true;
                    group = group.parentElement.closest('details');
                }
            }
        }, true);
        progress.hidden = false;
        const editor = form.closest('[data-record-editor]');
        if (editor && form.dataset.onboardingWizard === 'edit') {
            onboardingStepsByEditor.set(editor, (name) => {
                const target = steps.findIndex((panel) => panel.dataset.onboardingStep === name);
                if (target >= 0) show(target);
            });
        }
        show(0);
    }

    const recordViewKey = document.querySelector('[data-hrm-shell]')?.dataset.recordViewKey;
    const recordViews = [];
    const applyRecordView = (view) => {
        for (const { setView, defaultView } of recordViews) {
            setView(view === 'list' || view === 'cards' ? view : defaultView);
        }
    };
    const restoreRecordView = () => {
        let view = recordViewCache.get(recordViewKey);
        if (recordViewKey) {
            try { view = localStorage.getItem(recordViewKey) ?? view; } catch (_) {}
        }
        applyRecordView(view);
    };

    for (const list of document.querySelectorAll('[data-org-record-list]')) {
        const viewControls = list.querySelector('.org-view-controls');
        if (!viewControls) continue;
        const viewButtons = viewControls.querySelectorAll('[data-org-view]');
        const recordCards = list.querySelector('[data-record-cards]');
        const recordTable = list.querySelector('[data-record-table]');
        const filter = list.querySelector('[data-org-record-filter]');
        if (filter) {
            const rows = Array.from(list.querySelectorAll('[data-org-record]'), (row) => ({
                row, text: row.dataset.orgRecord.toLocaleLowerCase(), status: row.dataset.orgRecordStatus,
            }));
            const input = filter.querySelector('input');
            const status = filter.querySelector('[data-org-status]');
            const activeCount = filter.querySelector('[data-active-filter-count]');
            const reset = filter.querySelector('[data-org-reset-filters]');
            const resultCount = list.querySelector('[data-org-record-count]');
            const empty = list.querySelector('[data-org-no-match]');
            const update = () => {
                const query = input.value.trim().toLocaleLowerCase();
                const activeFilters = Number(query !== '') + Number(Boolean(status?.value));
                activeCount.textContent = (activeCount.dataset.countTemplate ?? '%count% active').replace('%count%', String(activeFilters));
                reset.hidden = !query && !status?.value;
                let shown = 0;
                const selectedStatus = status?.value;
                for (const entry of rows) {
                    const matches = (!selectedStatus || entry.status === selectedStatus) && entry.text.includes(query);
                    const hidden = !matches;
                    if (entry.row.hidden !== hidden) entry.row.hidden = hidden;
                    if (matches) shown++;
                }
                resultCount.textContent = activeFilters ? `${shown} of ${rows.length}` : `${rows.length} ${rows.length === 1 ? 'record' : 'records'}`;
                empty.hidden = shown !== 0;
            };
            filter.hidden = false;
            input.addEventListener('input', update, { signal });
            status?.addEventListener('change', update, { signal });
            reset.addEventListener('click', () => {
                input.value = '';
                if (status) status.value = '';
                update();
                input.focus();
            }, { signal });
            update();
        }
        const setView = (view) => {
            list.classList.toggle('org-record-cards', view === 'cards');
            if (recordTable && recordCards) {
                for (const menu of list.querySelectorAll(`${actionMenuSelector}[popover]`)) menu.hidePopover();
                for (const disclosure of list.querySelectorAll(`${actionDisclosureSelector}[open]`)) disclosure.open = false;
                const cardsSelected = view === 'cards';
                recordCards.hidden = !cardsSelected;
                recordTable.hidden = cardsSelected;
            }
            for (const option of viewButtons) option.setAttribute('aria-pressed', String(option.dataset.orgView === view));
        };
        recordViews.push({ setView, defaultView: list.dataset.orgDefaultView || 'list' });
        for (const button of viewButtons) {
            button.addEventListener('click', () => {
                const view = button.dataset.orgView;
                recordViewCache.set(recordViewKey, view);
                if (recordViewKey) {
                    try { localStorage.setItem(recordViewKey, view); } catch (_) {}
                }
                applyRecordView(view);
            }, { signal });
        }
        viewControls.hidden = false;
    }
    if (recordViews.length) {
        restoreRecordView();
        window.addEventListener('storage', (event) => {
            if (event.key === recordViewKey) {
                recordViewCache.delete(recordViewKey);
                restoreRecordView();
            }
        }, { signal });
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) restoreRecordView();
        }, { signal });
    }
    const frame = document.querySelector('.app-frame');
    const sidebarToggle = document.querySelector('.rail-toggle');

    for (const [index, nav] of [...document.querySelectorAll('.module-nav')].entries()) {
        for (const group of nav.querySelectorAll('.org-menu-group')) {
            group.name = 'org-menu-' + index;
        }
        nav.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            const group = event.target.closest('.org-menu-group[open]');
            if (!group) return;
            event.preventDefault();
            event.stopPropagation();
            group.open = false;
            group.querySelector('summary').focus();
        }, { signal });
    }

    if (sidebarToggle && frame) {
        const sidebarGroups = document.querySelectorAll('.rail .org-menu-group');
        const groupedNav = frame.querySelector('.rail .workspace-nav');
        const expandedStates = new Map();
        const updateSidebar = (collapsed) => {
            for (const group of sidebarGroups) {
                if (groupedNav?.contains(group)) continue;
                if (collapsed) {
                    expandedStates.set(group, { open: group.open, name: group.name });
                } else if (expandedStates.has(group)) {
                    const previous = expandedStates.get(group);
                    group.open = previous.open;
                    group.name = previous.name;
                }
            }
            if (collapsed) {
                for (const group of sidebarGroups) {
                    if (groupedNav?.contains(group)) continue;
                    group.removeAttribute('name');
                    group.open = true;
                }
            }
            frame.classList.toggle('sidebar-collapsed', collapsed);
            sidebarToggle.setAttribute('aria-expanded', String(!collapsed));
            const label = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
            sidebarToggle.setAttribute('aria-label', label);
            sidebarToggle.title = label;
        };
        try { updateSidebar(localStorage.getItem('hrm-sidebar-collapsed') === 'true'); } catch (_) {}
        const setSidebar = (collapsed) => {
            updateSidebar(collapsed);
            try { localStorage.setItem('hrm-sidebar-collapsed', String(collapsed)); } catch (_) {}
        };
        sidebarToggle.addEventListener('click', () => {
            const collapsed = !frame.classList.contains('sidebar-collapsed');
            setSidebar(collapsed);
            if (!collapsed) revealActiveNavigation(frame.querySelector('.rail'));
        }, { signal });
        groupedNav?.addEventListener('click', (event) => {
            const summary = event.target.closest('summary');
            if (!summary || !frame.classList.contains('sidebar-collapsed')) return;
            event.preventDefault();
            setSidebar(false);
            summary.parentElement.open = true;
        }, { signal });
    }

    const tabs = document.querySelector('[data-tabs]');
    if (tabs) {
        const links = [...tabs.querySelectorAll('a')];
        const panels = [...document.querySelectorAll('[data-tab]')];
        const selectTab = (hash) => {
            let selected = hash.slice(1);
            if (selected === 'company-form') selected = 'companies';
            if (selected === 'branch-form') selected = 'branches';
            if (!links.some((link) => link.hash === '#' + selected)) selected = links[0].hash.slice(1);
            for (const panel of panels) panel.hidden = panel.dataset.tab !== selected;
            for (const link of links) {
                if (link.hash === '#' + selected) link.setAttribute('aria-current', 'page');
                else link.removeAttribute('aria-current');
            }
            for (const group of document.querySelectorAll('.admin-columns > .admin-stack')) {
                group.hidden = !group.querySelector('[data-tab]:not([hidden])');
            }
            const columns = document.querySelector('.admin-columns');
            if (columns) columns.classList.toggle('single-column', [...columns.children].filter((child) => !child.hidden).length === 1);
        };
        tabs.hidden = false;
        selectTab(activeHash);
        window.addEventListener('hashchange', () => selectTab(location.hash), { signal });
    }

    for (const menu of menus) {
        if (menu.matches('.mobile-nav')) initializeMobileDrawer(menu, signal);
        menu.addEventListener('toggle', () => {
            if (!menu.open) return;
            for (const other of menus) {
                if (other !== menu) other.open = false;
            }
        }, { signal });
        menu.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && menu.open) {
                if (event.target.closest('.mobile-drawer')) return; // Native dialog cancellation restores focus.
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        }, { signal });
    }

    document.addEventListener('pointerdown', (event) => {
        for (const menu of menus) {
            if (menu.open && !menu.contains(event.target)) menu.open = false;
        }
    }, { signal });

    // Run after the shared AJAX renderer restores the previous sidebar scroll position.
    requestAnimationFrame(() => {
        if (!signal.aborted) revealActiveNavigation(frame?.querySelector('.rail'));
    });
}

