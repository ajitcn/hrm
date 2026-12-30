export function initializeEmploymentFields(form, signal) {
    const field = name => form.elements.namedItem(name);
    const unit = field('probation_unit');
    const length = field('probation_length');
    const start = field('start_date');
    if (unit && unit.type !== 'hidden' && length && !length.readOnly) {
        const update = () => {
            const enabled = unit.value !== '';
            length.disabled = !enabled;
            length.required = enabled;
            start.required = enabled;
            length.max = unit.value === 'months' ? '24' : '730';
            length.placeholder = enabled ? '1–' + length.max + ' ' + unit.value : 'No probation';
        };
        unit.addEventListener('change', update, { signal });
        form.addEventListener('reset', () => queueMicrotask(update), { signal });
        update();
    }

    const salary = field('monthly_salary');
    const month = field('salary_month');
    if (!salary || !month) return;
    const components = ['basic', 'housing', 'other'].map(field).filter(Boolean);
    const hint = form.querySelector('[data-salary-balance]');
    const currency = hint?.dataset.salaryBalance;
    const money = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const minor = value => {
        const [whole, fraction = ''] = value.split('.');
        return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
    };
    const updateSalary = () => {
        const split = components.some(input => input.value !== '') || Boolean(field('annual_ctc')?.value)
            || [...form.querySelectorAll('.starting-payroll input[name$="[value]"], [name="pt_amount"], .starting-payroll > .field-pair select')]
                .some(input => !input.disabled && input.value !== '');
        salary.required = month.value !== '' || split;
        month.required = salary.value !== '' || split;
        if (!hint) return;
        const basic = field('basic');
        basic.required = split;
        basic.setCustomValidity('');
        hint.hidden = !split || !salary.value || !salary.validity.valid || components.some(input => input.validity.patternMismatch);
        if (hint.hidden) return;
        const difference = minor(salary.value) - components.reduce((sum, input) => sum + minor(input.value), 0);
        hint.dataset.balanced = String(difference === 0);
        hint.textContent = difference === 0 ? 'Salary split matches monthly pay.'
            : (difference > 0 ? 'Remaining to allocate · ' : 'Over monthly pay · ') + currency + ' ' + money.format(Math.abs(difference) / 100);
        if (difference && basic.value) basic.setCustomValidity(hint.textContent);
    };
    form.addEventListener('input', updateSalary, { signal });
    form.addEventListener('change', updateSalary, { signal });
    form.addEventListener('reset', () => queueMicrotask(updateSalary), { signal });
    updateSalary();
}

export function reviewField(field) {
    if (!field.name || field.type === 'hidden' || field.matches(':disabled') || !field.value.trim()
        || ['first_name', 'middle_name', 'last_name', 'branch_id', 'completed_tasks[]'].includes(field.name)
        || field.matches('[data-rule-coverage] select')) return null;
    if (field.type === 'checkbox' || field.type === 'radio') {
        if (!field.checked) return null;
    }
    const caption = field.closest('label');
    const label = field.name === 'user_id' ? 'Linked account'
        : field.getAttribute('aria-label') || [...caption.childNodes].filter(node => node.nodeType === 3)
            .map(node => node.textContent.trim()).join(' ').trim();
    const basis = field.closest('[data-rule-coverage]')?.querySelector('select');
    let value = field.selectedOptions?.[0]?.text ?? field.value.trim();
    if (basis && field.name !== 'deductions[other][name]') value += ' · ' + basis.selectedOptions[0].text;
    if (field.type === 'checkbox') value = 'Yes';
    return { label, value };
}
