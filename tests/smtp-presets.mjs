import assert from 'node:assert/strict';
import { initializeSmtpProvider } from '../public/hrm.js';

const presets = {
    hostinger: { host: 'smtp.hostinger.com', port: '465' },
    gmail: { host: 'smtp.gmail.com', port: '587' },
    zoho: { host: 'smtp.zoho.com', port: '465' },
    outlook: { host: 'smtp.office365.com', port: '587' },
    custom: { host: '', port: '587' },
};
const host = Object.assign(new EventTarget(), { value: 'smtp.zoho.in' });
const port = { value: '587' };
const password = { value: '', placeholder: 'Keep existing password' };
const hint = {};
const provider = Object.assign(new EventTarget(), {
    value: 'zoho',
    form: { elements: { host, port, smtp_password: password }, querySelector: () => hint },
});
Object.defineProperty(provider, 'selectedOptions', { get: () => [{ dataset: presets[provider.value] }] });
const controller = new AbortController();
initializeSmtpProvider(provider, controller.signal);
assert.equal(host.value, 'smtp.zoho.in');
assert.equal(port.value, '587');
for (const [key, preset] of Object.entries(presets)) {
    password.value = 'unsaved';
    provider.value = key;
    provider.dispatchEvent(new Event('change'));
    assert.equal(host.value, preset.host);
    assert.equal(port.value, preset.port);
    assert.equal(password.value, '');
    assert.equal(password.required, true);
}
host.list = { options: [
    { value: 'smtp.hostinger.com', dataset: { provider: 'hostinger' } },
    { value: 'smtp.zoho.in', dataset: { provider: 'zoho' } },
] };
host.value = ' SMTP.HOSTINGER.COM ';
host.dispatchEvent(new Event('input'));
assert.equal(provider.value, 'hostinger');
assert.equal(port.value, '465');
password.value = 'unsaved';
host.value = 'relay.example.test';
host.dispatchEvent(new Event('input'));
assert.equal(provider.value, 'custom');
assert.equal(password.value, '');
assert.equal(password.required, true);
host.value = 'smtp.zoho.in';
host.dispatchEvent(new Event('input'));
assert.equal(provider.value, 'zoho');
assert.equal(password.required, false);
controller.abort();
provider.value = 'gmail';
provider.dispatchEvent(new Event('change'));
assert.equal(host.value, 'smtp.zoho.in');
console.log('Passed SMTP provider switching, existing overrides, password clearing and AJAX cleanup.');
