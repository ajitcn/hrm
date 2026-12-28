export function initializeOrganizationSettings(signal) {
    for (const fields of document.querySelectorAll('[data-hours-fields]')) {
        const mode = fields.closest('fieldset').querySelector('[name="hours_mode"]');
        const sync = () => {
            fields.hidden = mode.value !== fields.dataset.hoursFields;
            for (const input of fields.querySelectorAll('input')) {
                input.disabled = fields.hidden;
                input.required = !fields.hidden;
            }
        };
        mode.addEventListener('change', sync, { signal });
        sync();
    }
    for (const list of document.querySelectorAll('[data-settings-option-list]')) {
        const source = list.querySelector('textarea');
        const fallback = list.querySelector('[data-settings-option-fallback]');
        const editor = list.querySelector('[data-settings-option-editor]');
        const rows = list.querySelector('[data-settings-option-rows]');
        const template = list.querySelector('template');
        const add = list.querySelector('[data-settings-option-add]');
        const empty = list.querySelector('[data-settings-option-empty]');

        const sync = () => {
            const values = [...rows.children].map((row, index) => {
                const label = list.dataset.itemLabel + ' ' + (index + 1);
                const input = row.querySelector('input');
                input.setAttribute('aria-label', label);
                row.querySelector('button').setAttribute('aria-label', 'Remove ' + label);
                return input.value.trim();
            });
            // The named textarea remains the submission field, including when the editor is enhanced.
            source.value = values.filter(Boolean).join('\n');
            add.disabled = values.length >= 25;
            empty.hidden = values.length > 0;
        };

        const appendRow = (value) => {
            const row = template.content.firstElementChild.cloneNode(true);
            const input = row.querySelector('input');
            input.value = value;
            rows.append(row);
            return input;
        };

        source.value.split(/\r\n|\r|\n/).map((value) => value.trim()).filter(Boolean).forEach(appendRow);
        rows.addEventListener('input', sync, { signal });
        rows.addEventListener('click', (event) => {
            const button = event.target.closest('[data-settings-option-remove]');
            if (!button) return;
            const row = button.closest('li');
            const adjacent = row.nextElementSibling ?? row.previousElementSibling;
            row.remove();
            sync();
            (adjacent?.querySelector('input') ?? add).focus();
        }, { signal });
        add.addEventListener('click', () => {
            const input = appendRow('');
            sync();
            input.focus();
        }, { signal });
        sync();
        fallback.hidden = true;
        editor.hidden = false;
    }
}
