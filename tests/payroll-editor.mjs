import assert from 'node:assert/strict';
import { initializePayRules, salaryBreakdown } from '../public/hrm.js';

assert.deepEqual(salaryBreakdown(['0.30','0.1','0.20','0'], 'INR'),
    ['success', 'Components · INR 0.30', 'Matches monthly fixed pay']);
assert.equal(salaryBreakdown(['100','99.99','0','0'], 'INR')[2], 'INR 0.01 still to allocate');
assert.equal(salaryBreakdown(['100','80','20','0.01'], 'BDT')[2], 'BDT 0.01 over fixed pay');
for (const invalid of ['', '-20', '1.234', '1e4']) {
    assert.equal(salaryBreakdown(['100', invalid, '0', '0'], 'INR')[0], 'neutral');
}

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
const root = { querySelectorAll: key => key === '.payroll-submission' ? [panel] : key === '[data-rule-coverage]' ? [row] : [] };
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
