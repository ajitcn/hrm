import { datePickerValue } from './hrm-date-picker.js?v=3';
import { professionalTax } from './hrm-pt.js?v=1';

export function initializeStatutoryPolicy(form, signal) {
    const field = name => form.elements.namedItem(name);
    const scheme = field('scheme');
    const coverage = field('coverage');
    const month = field('effective_month');
    const branch = form.querySelector('[data-statutory-branch]');
    const contribution = form.querySelector('[data-statutory-contribution]');
    const hint = form.querySelector('[data-india-presets]');
    const presets = hint ? JSON.parse(hint.dataset.indiaPresets) : {};
    const fields = ['source_reference', 'terms', 'employee_rate', 'employer_rate', 'wage_limit', 'formula'];
    const drafts = new Map();
    let previousKey;
    let previousScheme = scheme.value;
    const pt = professionalTax(form, signal);

    function update() {
        const selected = scheme.value;
        const effective = datePickerValue(month);
        const state = selected === 'pt' ? pt.state.value : '';
        const preset = selected === 'pt' ? pt.preset(effective) :
            presets[selected]?.find(item => effective >= item.from && effective <= item.through);
        if (previousScheme !== selected) {
            coverage.value = preset || selected === 'pt' ? 'configured' : '';
            previousScheme = selected;
        }

        // Isolate unsaved edits by scheme, statutory period and treatment, including custom formulas.
        const key = [selected, state, preset?.from ?? 'manual', coverage.value].join('/');
        if (previousKey !== undefined && key !== previousKey) {
            drafts.set(previousKey, Object.fromEntries(fields.map(name => [name, field(name).value])));
            const values = drafts.get(key) ?? (coverage.value === 'configured' ? preset : null);
            for (const name of fields) field(name).value = values?.[name] ?? '';
        }
        previousKey = key;
        branch.hidden = branch.disabled = selected !== 'pt';
        field('branch_id').required = field('jurisdiction').required = !branch.hidden;
        pt.render(selected === 'pt' && coverage.value === 'configured', effective, preset);
        contribution.hidden = !['pf', 'esi'].includes(selected) || coverage.value !== 'configured';
        for (const input of contribution.querySelectorAll('input')) input.disabled = contribution.hidden;
        if (!contribution.hidden && preset) contribution.open = true;
        form.querySelector('[data-esi-limit]').hidden = selected !== 'esi';
        field('formula').disabled = coverage.value !== 'configured';

        if (!hint) return;
        if (!selected) {
            hint.textContent = 'Choose a scheme to see editable India defaults.';
        } else if (selected === 'pt') {
            hint.textContent = 'Choose the branch and its state. Review the current notification before approval.';
        } else if (coverage.value === 'not_applicable') {
            hint.textContent = 'Provide the official basis and reason for excluding this scheme.';
        } else if (!preset) {
            hint.textContent = selected === 'pf' && effective === '2026-09'
                ? 'The PF ceiling changed during September 2026. Verify the transition rules and enter reviewed terms manually.'
                : 'No preset for this month. Enter the verified terms manually.';
        } else {
            hint.textContent = 'Editable India defaults available. Confirm coverage and terms before submitting. Leave the formula blank for manual reconciliation.';
        }
    }

    for (const control of [scheme, coverage, month, pt.state]) control.addEventListener('change', update, { signal });
    update();
}
