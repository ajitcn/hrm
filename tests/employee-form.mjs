import assert from 'node:assert/strict';
import { initializeEmploymentFields, reviewField } from '../public/hrm-employee-form.js';

const fields = {};
for (const name of ['probation_unit', 'probation_length', 'start_date', 'monthly_salary', 'salary_month', 'basic', 'housing', 'other']) {
    fields[name] = Object.assign(new EventTarget(), {
        value: '',
        validity: { valid: true },
        setCustomValidity(message) { this.error = message; },
    });
}
const hint = { dataset: { salaryBalance: 'INR' } };
const form = Object.assign(new EventTarget(), {
    elements: { namedItem: name => fields[name] },
    querySelector: () => hint,
    querySelectorAll: () => [],
});
initializeEmploymentFields(form);
assert.equal(fields.probation_length.disabled, true);
for (const [unit, limit] of [['months', '24'], ['days', '730'], ['', '730']]) {
    fields.probation_unit.value = unit;
    fields.probation_unit.dispatchEvent(new Event('change'));
    assert.equal(fields.probation_length.max, limit);
    assert.equal(fields.probation_length.required, Boolean(unit));
    assert.equal(fields.start_date.required, Boolean(unit));
}
fields.monthly_salary.value = '35000.15';
form.dispatchEvent(new Event('input'));
assert.equal(fields.salary_month.required, true);
assert.equal(fields.basic.required, false);
fields.basic.value = '25000.10';
fields.housing.value = '10000';
form.dispatchEvent(new Event('input'));
assert.match(fields.basic.error, /Remaining.*0\.05/);
fields.other.value = '0.06';
form.dispatchEvent(new Event('input'));
assert.match(fields.basic.error, /Over.*0\.01/);
fields.other.value = '0.05';
form.dispatchEvent(new Event('input'));
assert.equal(fields.basic.error, '');
assert.equal(hint.dataset.balanced, 'true');
assert.equal(reviewField({ name: 'version', type: 'hidden' }), null);
assert.equal(reviewField({ name: 'weekly_off_effective_date', matches: selector => selector === ':disabled' }), null);
assert.deepEqual(reviewField({
    name: 'designation_id', value: '3', matches: () => false,
    getAttribute: () => 'Designation', closest: () => null, selectedOptions: [{ text: 'Designer' }],
}), { label: 'Designation', value: 'Designer' });
console.log('Passed probation, salary pairing, split validation and employee review checks.');
