const formats = {
    date: 'DD-MM-YYYY',
    month: 'MM-YYYY',
    'datetime-local': 'DD-MM-YYYY HH:mm',
};
const monthNames = Array.from({ length: 12 }, (_, month) =>
    new Intl.DateTimeFormat('en', { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, month, 1))),
);
const dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

function calendarDate(year, month, day) {
    const date = new Date(0);
    date.setUTCFullYear(year, month - 1, day);
    return date;
}

function monthKey(year, month) {
    return String(year).padStart(4, '0') + '-' + String(month).padStart(2, '0');
}

function dateKey(date) {
    return monthKey(date.getUTCFullYear(), date.getUTCMonth() + 1) + '-' + String(date.getUTCDate()).padStart(2, '0');
}

function validValue(value, mode) {
    const match = /^(\d{4})-(\d{2})(?:-(\d{2})(?:T([01]\d|2[0-3]):([0-5]\d))?)?$/.exec(value);
    if (!match || value.length !== formats[mode].length) return false;
    const [, year, month, day = '01'] = match;
    if (+year < 1 || +month < 1 || +month > 12 || +day < 1) return false;
    return dateKey(calendarDate(+year, +month, +day)) === year + '-' + month + '-' + day;
}

export function formatPickerValue(value, mode) {
    if (!validValue(value, mode)) return value;
    const [year, month, day] = value.slice(0, 10).split('-');
    if (mode === 'month') return month + '-' + year;
    return day + '-' + month + '-' + year + (mode === 'datetime-local' ? ' ' + value.slice(11) : '');
}

export function datePickerValue(field) {
    const value = field.value;
    const mode = field.dataset.datePicker;
    if (mode === 'month') {
        const match = /^(\d{2})-(\d{4})$/.exec(value);
        return match ? match[2] + '-' + match[1] : value;
    }
    const match = /^(\d{2})-(\d{2})-(\d{4})(?: (\d{2}:\d{2}))?$/.exec(value);
    return match ? match[3] + '-' + match[2] + '-' + match[1] + (match[4] ? 'T' + match[4] : '') : value;
}

function pickerTemplate() {
    const dialog = document.createElement('dialog');
    dialog.className = 'date-picker-dialog';
    dialog.setAttribute('aria-labelledby', 'hrm-date-picker-heading');
    dialog.id = 'hrm-date-picker-dialog';
    dialog.innerHTML = `
        <header><h2 id="hrm-date-picker-heading"></h2><button type="button" class="quiet" data-close-picker>Close</button></header>
        <div class="date-picker-content">
            <div class="date-picker-navigation">
                <button type="button" class="quiet" data-move="-1">‹</button>
                <label data-calendar-month>Month<select>${monthNames.map((name, index) => '<option value="' + (index + 1) + '">' + name + '</option>').join('')}</select></label>
                <label>Year<input type="number" min="1" max="9999" step="1"></label>
                <button type="button" class="quiet" data-move="1">›</button>
            </div>
            <div class="date-picker-weekdays" aria-hidden="true">${dayNames.map((day) => '<span>' + day + '</span>').join('')}</div>
            <div class="date-picker-days" role="group" aria-label="Calendar dates"></div>
            <div class="date-picker-time" hidden>
                <label>Time<input type="time" required></label>
                <button type="button" data-apply-time>Apply</button>
            </div>
            <p class="date-picker-error" role="status" hidden></p>
        </div>`;
    return dialog;
}

export function initializeDatePickers(signal, root = document) {
    const fields = [...root.querySelectorAll('input[data-date-picker]')].filter((input) =>
        // A field always keeps its editable text control as the fallback.
        Object.hasOwn(formats, input.dataset.datePicker) && input.closest('label'),
    );
    if (!fields.length || typeof HTMLDialogElement === 'undefined'
        || typeof HTMLDialogElement.prototype.showModal !== 'function') return;

    const dialog = pickerTemplate();
    document.body.append(dialog);
    signal.addEventListener('abort', () => dialog.remove(), { once: true });
    const title = dialog.querySelector('h2');
    const monthField = dialog.querySelector('select');
    const yearField = dialog.querySelector('input[type="number"]');
    const days = dialog.querySelector('.date-picker-days');
    const weekdays = dialog.querySelector('.date-picker-weekdays');
    const timeField = dialog.querySelector('input[type="time"]');
    const error = dialog.querySelector('.date-picker-error');
    const navigation = [...dialog.querySelectorAll('[data-move]')];
    let input, trigger, mode, year, month, selected;

    const withinLimits = (field, value, size = value.length) => {
        const { min, max } = field.dataset;
        return (!min || value >= min.slice(0, size)) && (!max || value <= max.slice(0, size));
    };

    function validationMessage(field) {
        const value = datePickerValue(field);
        if (value === '' || field.readOnly || field.disabled) return '';
        if (!validValue(value, field.dataset.datePicker)) return 'Enter a valid value in ' + formats[field.dataset.datePicker] + ' format.';
        if (!withinLimits(field, value)) return 'Choose a value within the allowed range.';
        return '';
    }

    function commit(value) {
        input.value = formatPickerValue(value, mode);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        dialog.close();
    }

    function cell(value, label, accessibleLabel) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        button.dataset.value = value;
        button.disabled = !withinLimits(input, value);
        button.tabIndex = -1;
        button.setAttribute('aria-label', accessibleLabel);
        button.setAttribute('aria-pressed', String(selected === value));
        return button;
    }

    function render(focusValue = selected) {
        yearField.value = year;
        monthField.value = month;
        days.replaceChildren();
        error.hidden = true;
        if (mode === 'month') {
            for (let index = 1; index <= 12; index++) {
                const name = monthNames[index - 1];
                days.append(cell(monthKey(year, index), name.slice(0, 3), name + ' ' + year));
            }
        } else {
            const first = calendarDate(year, month, 1);
            const total = calendarDate(year, month + 1, 0).getUTCDate();
            for (let index = 0; index < first.getUTCDay(); index++) days.append(document.createElement('span'));
            for (let day = 1; day <= total; day++) {
                const value = dateKey(calendarDate(year, month, day));
                days.append(cell(value, day, formatPickerValue(value, 'date')));
            }
        }
        const active = [...days.querySelectorAll('button:not(:disabled)')].find((button) => button.dataset.value === focusValue)
            ?? days.querySelector('button:not(:disabled)');
        if (active) active.tabIndex = 0;
        for (const button of navigation) {
            const offset = Number(button.dataset.move);
            const period = mode === 'month' ? 'year' : 'month';
            button.disabled = mode === 'month' ? year + offset < 1 || year + offset > 9999
                : !validValue(monthKeyForOffset(offset), 'month');
            button.setAttribute('aria-label', (offset < 0 ? 'Previous ' : 'Next ') + period);
        }
        return active;
    }

    function monthKeyForOffset(offset) {
        const next = calendarDate(year, month + offset, 1);
        return monthKey(next.getUTCFullYear(), next.getUTCMonth() + 1);
    }

    function openPicker(field, button) {
        input = field;
        trigger = button;
        mode = field.dataset.datePicker;
        const length = mode === 'month' ? 7 : 10;
        const value = datePickerValue(field);
        const saved = validValue(value, mode);
        selected = saved ? value.slice(0, length) : '';
        const today = new Date();
        const { min, max } = field.dataset;
        let start = selected || dateKey(calendarDate(today.getFullYear(), today.getMonth() + 1, today.getDate())).slice(0, length);
        if (min && start < min.slice(0, length)) start = min.slice(0, length);
        if (max && start > max.slice(0, length)) start = max.slice(0, length);
        [year, month] = start.split('-').map(Number);
        title.textContent = mode === 'month' ? 'Choose month' : mode === 'date' ? 'Choose date' : 'Choose date and time';
        dialog.querySelector('[data-calendar-month]').hidden = mode === 'month';
        weekdays.hidden = mode === 'month';
        days.classList.toggle('date-picker-months', mode === 'month');
        dialog.querySelector('.date-picker-time').hidden = mode !== 'datetime-local';
        if (mode === 'datetime-local') {
            if (saved) {
                timeField.value = value.slice(11);
            } else {
                selected = start;
                const currentTime = [today.getHours(), today.getMinutes()].map((part) => String(part).padStart(2, '0')).join(':');
                let initial = selected + 'T' + currentTime;
                if (min && validValue(min, mode) && initial < min) initial = min;
                if (max && validValue(max, mode) && initial > max) initial = max;
                timeField.value = initial.slice(11);
            }
        }
        const active = render(selected || start);
        dialog.showModal();
        (active ?? yearField).focus();
    }

    const forms = new Map();
    for (const field of fields) {
        const label = field.closest('label');
        const wrapper = label.parentElement.matches('.date-picker-field') ? label.parentElement : document.createElement('div');
        if (!wrapper.isConnected) {
            wrapper.className = 'date-picker-field';
            label.before(wrapper);
            wrapper.append(label);
        }
        let button = wrapper.querySelector('.date-picker-trigger');
        if (!button) {
            button = document.createElement('button');
            button.type = 'button';
            button.className = 'date-picker-trigger quiet';
            button.setAttribute('aria-haspopup', 'dialog');
            button.setAttribute('aria-controls', dialog.id);
            const labelText = label.textContent.trim().replace(/\s+/g, ' ');
            button.setAttribute('aria-label', 'Open calendar for ' + labelText);
            wrapper.append(button);
        }
        const fieldMode = field.dataset.datePicker;
        field.placeholder = formats[fieldMode];
        field.autocomplete = 'off';
        field.defaultValue = formatPickerValue(field.defaultValue, fieldMode);
        field.value = formatPickerValue(field.value, fieldMode);
        const validate = () => {
            field.setCustomValidity(validationMessage(field));
        };
        field.addEventListener('input', validate, { signal });
        field.addEventListener('change', () => {
            field.value = formatPickerValue(datePickerValue(field), fieldMode);
            validate();
        }, { signal });
        field.form?.addEventListener('reset', () => field.setCustomValidity(''), { signal });
        if (field.form) {
            if (!forms.has(field.form)) forms.set(field.form, []);
            forms.get(field.form).push(field);
        }
        button.addEventListener('click', () => {
            if (!field.readOnly && !field.disabled) openPicker(field, button);
        }, { signal });
    }
    for (const [form, controls] of forms) {
        form.addEventListener('formdata', ({ formData }) => {
            // Both AJAX and ordinary browser submissions retain the server's ISO contract.
            for (const field of controls) {
                if (!field.matches(':disabled') && formData.has(field.name)) {
                    formData.set(field.name, datePickerValue(field));
                }
            }
        }, { signal });
    }

    dialog.addEventListener('close', () => trigger?.focus());
    dialog.querySelector('[data-close-picker]').addEventListener('click', () => dialog.close());
    for (const button of navigation) {
        button.addEventListener('click', () => {
            const offset = Number(button.dataset.move);
            if (mode === 'month') year += offset;
            else [year, month] = monthKeyForOffset(offset).split('-').map(Number);
            render();
            if (button.disabled) yearField.focus();
        });
    }
    yearField.addEventListener('change', () => {
        if (yearField.value && yearField.validity.valid) year = Number(yearField.value);
        render();
    });
    monthField.addEventListener('change', () => {
        month = Number(monthField.value);
        render();
    });
    days.addEventListener('click', (event) => {
        const button = event.target.closest('[data-value]');
        if (!button) return;
        if (mode !== 'datetime-local') {
            commit(button.dataset.value);
            return;
        }
        selected = button.dataset.value;
        render();
        timeField.focus();
    });
    days.addEventListener('keydown', (event) => {
        const button = event.target.closest('[data-value]');
        const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: mode === 'month' ? -3 : -7, ArrowDown: mode === 'month' ? 3 : 7 }[event.key];
        if (!button || step === undefined) return;
        event.preventDefault();
        const [activeYear, activeMonth, activeDay = 1] = button.dataset.value.split('-').map(Number);
        const next = mode === 'month' ? calendarDate(activeYear, activeMonth + step, 1)
            : calendarDate(activeYear, activeMonth, activeDay + step);
        const value = dateKey(next).slice(0, mode === 'month' ? 7 : 10);
        if (!validValue(value, mode === 'month' ? 'month' : 'date') || !withinLimits(input, value)) return;
        year = next.getUTCFullYear();
        month = next.getUTCMonth() + 1;
        render(value)?.focus();
    });
    dialog.querySelector('[data-apply-time]').addEventListener('click', () => {
        if (!timeField.reportValidity()) return;
        if (selected && withinLimits(input, selected + 'T' + timeField.value)) {
            commit(selected + 'T' + timeField.value);
            return;
        }
        error.textContent = selected ? 'Choose a date and time within the allowed range.' : 'Choose a day first.';
        error.hidden = false;
    });
}
