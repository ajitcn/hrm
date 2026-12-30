// The ordinary statutory form still submits one versioned formula to the server validator.
export function professionalTax(form, signal) {
    const find = key => form.querySelector('[data-pt-' + key + ']');
    const state = find('state');
    const schedules = JSON.parse(state.dataset.ptPresets);
    const jurisdiction = form.elements.namedItem('jurisdiction');
    const formula = form.elements.namedItem('formula');
    const editor = find('editor');
    const mode = find('mode');
    const advanced = form.querySelector('[data-formula-editor]');
    const rows = find('rows');
    let customState = jurisdiction.value;
    if (Object.hasOwn(schedules, customState)) {
        state.value = customState;
        customState = '';
    }
    find('picker').hidden = false;
    state.addEventListener('change', () => {
        if (!jurisdiction.closest('label').hidden) customState = jurisdiction.value;
        jurisdiction.value = state.value || customState;
    }, { signal });

    function preset(month) {
        const source = schedules[state.value];
        if (!source || !month || month < source.from) return null;
        const { bands, women_bands, source_reference, from } = source;
        return {
            from, source_reference,
            terms: state.value + ' · Monthly gross pay in INR for covered employees. Apply the approved slabs and month exceptions.'
                + (women_bands ? ' Use separate schedules for men and women.' : ''),
            formula: JSON.stringify({ automatic: true, rounding: 'paise', basis: 'gross', bands, women_bands, examples: [] }),
        };
    }

    function node(parent, tag, text = '') {
        const element = document.createElement(tag);
        element.textContent = text;
        parent.append(element);
        return element;
    }

    function render(active, month, source) {
        jurisdiction.closest('label').hidden = !!state.value;
        find('actions').hidden = !active;
        find('message').textContent = !active ? '' : source
            ? 'Editable reference schedule. Confirm the latest rates, local authority and exceptions.'
            : 'No preset for this jurisdiction and month. Enter verified slabs or reconcile manually.';
        let rule;
        try { rule = JSON.parse(formula.value || 'null'); } catch { rule = null; }
        const visible = active && rule?.automatic === true && Array.isArray(rule.bands)
            && Array.isArray(rule.examples) && rule.examples.every(example => example?.inputs);
        advanced.hidden = visible;
        editor.disabled = editor.hidden = !visible;
        mode.textContent = visible ? 'Use manual reconciliation' : 'Set up monthly slabs';
        mode.disabled = !visible && !!formula.value;
        mode.onclick = () => {
            formula.value = visible ? '' : JSON.stringify({
                automatic: true, rounding: 'paise', basis: 'gross',
                bands: [{ to: null, charge: '' }], examples: [],
            });
            render(active, month, source);
        };
        rows.replaceChildren();
        if (!visible) return;

        const sync = () => { formula.value = JSON.stringify(rule); };
        function amount(parent, title, object, key, optional = false) {
            const input = node(node(parent, 'label', title), 'input');
            input.inputMode = 'decimal';
            input.required = !optional;
            input.pattern = '[0-9]{1,9}([.][0-9]{1,2})?';
            input.maxLength = 12;
            input.value = object[key] ?? '';
            input.oninput = () => {
                if (optional && !input.value) delete object[key];
                else object[key] = input.value;
                sync();
            };
        }
        function button(parent, title, action) {
            const control = node(parent, 'button', title);
            control.type = 'button';
            control.className = 'quiet';
            control.onclick = () => {
                action();
                sync();
                render(active, month, source);
            };
            return control;
        }
        function schedule(bands, group, title) {
            node(rows, 'strong', title);
            bands.forEach((band, index) => {
                const line = node(rows, 'div');
                line.className = 'pt-slab';
                if (band.to === null) node(line, 'strong', index ? 'Above last limit' : 'All salaries');
                else amount(line, 'Gross up to ₹', band, 'to');
                amount(line, 'Monthly PT ₹', band, 'charge');
                band.months ??= {};
                amount(line, 'February ₹', band.months, '2', true);
                if (band.to !== null) button(line, 'Remove', () => bands.splice(index, 1));
            });
            const actions = node(rows, 'div');
            actions.className = 'workspace-actions';
            button(actions, '+ Add slab', () => bands.splice(-1, 0, { to: '', charge: '' })).disabled = bands.length >= 32;
            let examples = rule.examples.filter(example => !group || example.inputs.pt_group === group);
            if (!examples.length) {
                const example = { month, inputs: { gross: '', pt_group: group }, employee: '', employer: '0' };
                rule.examples.push(example);
                examples = [example];
            }
            for (const example of examples) {
                const check = node(rows, 'div');
                check.className = 'field-pair';
                const period = String(example.month).split('-').reverse().join('-');
                amount(check, 'Check gross ₹ · ' + period, example.inputs, 'gross');
                amount(check, 'Expected PT ₹', example, 'employee');
            }
        }
        schedule(rule.bands, rule.women_bands ? 'men' : undefined, rule.women_bands ? 'Men' : 'Salary slabs');
        if (rule.women_bands) schedule(rule.women_bands, 'women', 'Women');
        sync();
    }
    return { state, preset, render };
}
