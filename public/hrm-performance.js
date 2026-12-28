import { datePickerValue } from './hrm-date-picker.js?v=3';

function basisPoints(input) {
    const match = /^(\d{1,3})(?:\.(\d{1,2}))?$/.exec(input);
    if (!match) return null;
    const value = Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
    return value <= 10000 ? value : null;
}

function updateAmounts(form, base, rate, money) {
    const increase = form.querySelector('[data-performance-increase]');
    if (!increase) return;
    const revised = form.querySelector('[data-performance-revised]');
    const amount = base == null || rate == null ? null : Math.floor((base * rate + 5000) / 10000);
    increase.textContent = amount === null ? (rate === 0 ? money.format(0) : '—') : money.format(amount / 100);
    revised.textContent = amount === null ? '—' : money.format((base + amount) / 100);
    return amount;
}

function suggestFixedComponents(basis, base, increase) {
    const denominator = BigInt(base);
    const shares = basis.map((component, index) => {
        const numerator = BigInt(component) * BigInt(increase);
        return { index, minor: Number(numerator / denominator), remainder: numerator % denominator };
    });
    let remaining = increase - shares.reduce((total, share) => total + share.minor, 0);
    // Allocate leftover minor units by largest remainder, using field order for ties.
    const rounded = [...shares].sort((left, right) => Number(right.remainder - left.remainder) || left.index - right.index);
    for (const share of rounded) {
        if (remaining === 0) break;
        share.minor++;
        remaining--;
    }
    return shares.map(({ index, minor }) => ((basis[index] + minor) / 100).toFixed(2));
}

function initializeDecision(form, money, signal) {
    const panel = form.querySelector('[data-performance-approval]');
    const components = form.querySelector('[data-performance-components]');
    const fields = [...(components?.querySelectorAll('[data-performance-component]') ?? [])];
    const suggest = components?.querySelector('[data-performance-suggest]');
    const basis = suggest ? fields.map(field => Number(field.dataset.baseComponent)) : [];
    const { decision, final_percentage: percentage } = form.elements;
    const base = form.dataset.baseMinor === '' ? null : Number(form.dataset.baseMinor);
    let useSuggestions = Boolean(suggest) && fields.every(field => field.value === '');
    let suggestedIncrease = null;

    const update = () => {
        const approving = decision.value === 'approve';
        const rate = percentage.value === '' ? Number(form.dataset.proposedBps) : basisPoints(percentage.value);
        const increase = updateAmounts(form, base, rate, money);
        panel.hidden = !approving;
        percentage.disabled = !approving;
        if (!components) return;

        const needsBreakdown = approving && increase > 0;
        components.hidden = !needsBreakdown;
        components.disabled = !needsBreakdown;
        for (const field of fields) field.required = needsBreakdown;
        if (needsBreakdown && useSuggestions && increase !== suggestedIncrease) {
            const values = suggestFixedComponents(basis, base, increase);
            fields.forEach((field, index) => { field.value = values[index]; });
            suggestedIncrease = increase;
        }
    };

    if (suggest) {
        suggest.hidden = false;
        for (const field of fields) {
            field.addEventListener('input', () => { useSuggestions = false; }, { signal });
        }
        suggest.addEventListener('click', () => {
            useSuggestions = true;
            suggestedIncrease = null;
            update();
        }, { signal });
    }
    form.addEventListener('input', update, { signal });
    form.addEventListener('change', update, { signal });
    update();
}

export function initializePerformance(signal) {
    for (const form of document.querySelectorAll('[data-performance-employee-picker]')) {
        initializeEmployeePicker(form, signal);
    }

    for (const workspace of document.querySelectorAll('[data-performance-workspace]')) {
        const bands = Object.entries(JSON.parse(workspace.dataset.performanceBands)).reverse();
        const salaries = JSON.parse(workspace.dataset.performanceSalaries ?? '[]');
        const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: workspace.dataset.performanceCurrency });
        for (const form of workspace.querySelectorAll('[data-performance-rating]')) {
            const marks = [...form.querySelectorAll('[data-performance-mark]')];
            const score = form.querySelector('[data-performance-score]');
            const recommendation = form.querySelector('[data-performance-recommended]');
            const { effective_month: month, override_percentage: override, override_note: note } = form.elements;
            const update = () => {
                const complete = marks.every(mark => mark.value !== '' && mark.validity.valid);
                const total = complete ? marks.reduce((sum, mark) => sum + Number(mark.value), 0) : null;
                const recommended = total === null ? null : bands.find(([minimum]) => total * 2 >= Number(minimum))[1];
                const rate = override?.value ? basisPoints(override.value) : recommended;
                const effective = datePickerValue(month);
                const base = /^\d{4}-(0[1-9]|1[0-2])$/.test(effective)
                    ? salaries.find(salary => salary.month < effective)?.minor : null;
                score.textContent = total === null ? '—' : total + ' / 50 · ' + total * 2 + '%';
                recommendation.textContent = recommended === null ? '—' : (recommended / 100).toFixed(2) + '%';
                if (note) note.required = Boolean(override.value && rate !== null && recommended !== null && rate !== recommended);
                updateAmounts(form, base, rate, money);
            };
            form.addEventListener('input', update, { signal });
            form.addEventListener('change', update, { signal });
            update();
        }
        for (const form of workspace.querySelectorAll('[data-performance-decision]')) {
            initializeDecision(form, money, signal);
        }
    }
}

function initializeEmployeePicker(form, signal) {
    const select = form.elements.employee;
    const picker = form.querySelector('[data-employee-picker]');
    const trigger = picker.querySelector('summary');
    const choice = picker.querySelector('[data-employee-choice]');
    const search = picker.querySelector('[data-employee-search]');
    const results = picker.querySelector('[data-employee-results]');
    const empty = picker.querySelector('[data-employee-no-results]');
    const submit = form.querySelector('[type="submit"]');
    const options = [...select.options].filter(option => option.value !== '').map(option => {
        const item = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'quiet';
        button.textContent = option.textContent;
        button.addEventListener('click', () => {
            select.value = option.value;
            choice.textContent = option.textContent;
            submit.disabled = false;
            picker.open = false;
            trigger.focus();
        }, { signal });
        item.append(button);
        results.append(item);
        return { item, text: option.textContent.toLocaleLowerCase() };
    });

    const filter = () => {
        const terms = search.value.trim().toLocaleLowerCase().split(/\s+/);
        for (const { item, text } of options) item.hidden = !terms.every(term => text.includes(term));
        empty.hidden = options.some(({ item }) => !item.hidden);
    };
    search.addEventListener('input', filter, { signal });
    picker.addEventListener('toggle', () => {
        if (!picker.open) return;
        search.value = '';
        filter();
        search.focus();
    }, { signal });
    picker.addEventListener('keydown', event => {
        if (event.key === 'Escape' && picker.open) {
            event.preventDefault();
            event.stopPropagation();
            picker.open = false;
            trigger.focus();
            return;
        }
        if (event.target === search && event.key === 'Enter') event.preventDefault();
        if (!picker.open || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
        if (event.target !== search && !results.contains(event.target)) return;
        event.preventDefault();
        const buttons = [search, ...results.querySelectorAll('li:not([hidden]) > button')];
        const position = buttons.indexOf(event.target);
        const delta = event.key === 'ArrowDown' ? 1 : -1;
        buttons[(position + delta + buttons.length) % buttons.length].focus();
    }, { signal });

    choice.textContent = select.selectedOptions[0].textContent;
    submit.disabled = select.value === '';
    form.querySelector('[data-employee-select]').hidden = true;
    picker.hidden = false;
}
