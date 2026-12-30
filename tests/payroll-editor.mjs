import assert from 'node:assert/strict';
import { initializePayRules } from '../public/hrm.js';

const control = value => Object.assign(new EventTarget(), { value });
const coverage = control('');
coverage.selectedOptions = [{ dataset: { applies: 'yes' } }];
const basis = control('fixed');
basis.form = Object.assign(new EventTarget(), { elements: { namedItem: () => coverage } });
const amount = control('200');
const unit = {};
const other = {};
amount.setCustomValidity = message => { amount.error = message; };
const row = {
    dataset: { ruleCoverage: 'pt' },
    querySelector: selector => selector === 'select' ? basis :
        selector === '[data-rule-value]' ? amount : selector === '[data-rule-unit]' ? unit : other,
    querySelectorAll: () => [basis, amount],
};
const choice = control('draft');
const reason = control('');
const label = {};
reason.closest = () => label;
const panel = { querySelector: key => key.includes('submission_state') ? choice : reason };
const root = { querySelectorAll: key => key === '.payroll-submission' ? [panel] : [row] };
const controller = new AbortController();
initializePayRules(root, controller.signal);
assert.equal(row.hidden, false);
assert.equal(amount.disabled, false);
assert.equal(unit.textContent, 'Amount (INR)');
assert.equal(reason.disabled, true);
coverage.value = 'no';
coverage.dispatchEvent(new Event('change'));
assert.equal(row.hidden, true);
assert.equal(amount.disabled, true);
coverage.value = 'yes';
coverage.dispatchEvent(new Event('change'));
basis.value = 'gross';
basis.dispatchEvent(new Event('change'));
assert.equal(unit.textContent, 'Rate (%)');
assert.equal(amount.disabled, false);
assert.match(amount.error, /100%/);
amount.value = '5.5';
amount.dispatchEvent(new Event('input'));
assert.equal(amount.error, '');
assert.equal(other.required, true);
amount.value = '';
amount.dispatchEvent(new Event('input'));
assert.equal(other.required, false);
choice.value = 'approved';
choice.dispatchEvent(new Event('change'));
assert.equal(reason.required, true);
assert.equal(label.hidden, false);
controller.abort();
console.log('Passed pay editor coverage, deduction units and approval reason checks.');
