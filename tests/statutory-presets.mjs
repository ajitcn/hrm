import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { initializeStatutoryPolicy } from '../public/hrm-statutory.js';

const presets = readFileSync(new URL('../app/Modules/Payroll/Config/india-statutory-presets.json', import.meta.url), 'utf8');
const controls = {};
const field = name => controls[name] ??= Object.assign(new EventTarget(), { value: '' });
const parts = {
    '[data-pt-state]': Object.assign(field('schedule'), { dataset: {
        ptPresets: readFileSync(new URL('../app/Modules/Payroll/Config/india-pt-presets.json', import.meta.url), 'utf8'),
    } }),
    '[data-pt-picker]': {}, '[data-pt-editor]': {}, '[data-pt-message]': {}, '[data-pt-mode]': {},
    '[data-pt-actions]': {}, '[data-formula-editor]': {},
    '[data-pt-rows]': { replaceChildren() {}, append() {} },
    '[data-statutory-branch]': { querySelectorAll: () => ['branch_id', 'jurisdiction'].map(field) },
    '[data-statutory-contribution]': { querySelectorAll: () => ['employee_rate', 'employer_rate', 'wage_limit'].map(field) },
    '[data-india-presets]': { dataset: { indiaPresets: presets } },
    '[data-esi-limit]': {},
};
const jurisdictionLabel = {};
field('jurisdiction').closest = () => jurisdictionLabel;
const created = [];
globalThis.document = { createElement: tag => {
    const item = { tag, append() {} };
    created.push(item);
    return item;
} };
const change = (name, value) => {
    field(name).value = value;
    field(name).dispatchEvent(new Event('change'));
};
Object.assign(field('effective_month'), { dataset: { datePicker: 'month' }, value: '12-2026' });
initializeStatutoryPolicy({ elements: { namedItem: field }, querySelector: key => parts[key] }, new AbortController().signal);
change('scheme', 'pf');
assert.equal(field('coverage').value, 'configured');
assert.equal(field('wage_limit').value, '25000');
assert.equal(field('employee_rate').value, '12');
change('employee_rate', '10');
change('scheme', 'esi');
assert.equal(field('employee_rate').value, '0.75');
assert.equal(field('employer_rate').value, '3.25');
assert.equal(field('wage_limit').value, '');
change('coverage', 'not_applicable');
assert.equal(field('terms').value, '');
assert.ok(field('employee_rate').disabled);
change('scheme', 'pf');
assert.equal(field('employee_rate').value, '10');
change('effective_month', '09-2026');
assert.equal(field('wage_limit').value, '');
change('effective_month', '08-2026');
assert.equal(field('wage_limit').value, '15000');
change('scheme', 'tds');
assert.ok(field('source_reference').value.includes('392'));
assert.equal(field('formula').value, '');
change('scheme', 'pt');
assert.ok(field('branch_id').required && field('jurisdiction').required);
assert.equal(field('coverage').value, 'configured');
assert.equal(field('terms').value, '');
change('schedule', 'Karnataka');
assert.equal(field('jurisdiction').value, 'Karnataka');
assert.equal(JSON.parse(field('formula').value).bands[1].months[2], '300');
const february = created.filter(control => control.tag === 'input' && control.value === '300').at(-1);
february.value = '275';
february.oninput();
created.find(control => control.textContent === '+ Add slab').onclick();
assert.equal(JSON.parse(field('formula').value).bands.length, 3);
created.filter(control => control.textContent === 'Remove').at(-1).onclick();
assert.equal(JSON.parse(field('formula').value).bands.length, 2);
change('schedule', 'Maharashtra');
assert.equal(JSON.parse(field('formula').value).women_bands[0].to, '25000');
change('coverage', 'not_applicable');
assert.equal(field('formula').value, '');
change('coverage', 'configured');
assert.ok(JSON.parse(field('formula').value).women_bands);
change('schedule', 'Karnataka');
assert.equal(JSON.parse(field('formula').value).bands[1].months[2], '275');
change('effective_month', '03-2025');
assert.equal(field('formula').value, '');
change('schedule', '');
assert.equal(field('formula').value, '');
assert.equal(field('jurisdiction').value, '');
console.log('Passed statutory presets, dates, scheme switching and edit isolation.');
