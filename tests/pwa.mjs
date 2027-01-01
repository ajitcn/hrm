import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const read = path => readFileSync(new URL('../public/' + path, import.meta.url));
const manifest = JSON.parse(read('manifest.webmanifest'));
const {version, modules} = JSON.parse(read('hrm-release.json'));
assert.equal(manifest.name, 'New Roots MyHr');
assert.equal(manifest.short_name, 'NR MYHR');
assert.equal(manifest.display, 'standalone');
assert.equal(manifest.start_url, './');
assert.equal(manifest.scope, './');
assert.equal(manifest.id, './');
assert.match(version, /^[a-f0-9]{24}$/);
assert(manifest.icons.some(icon => icon.purpose === 'maskable'));
for (const size of ['192x192', '512x512']) {
    assert(manifest.icons.some(icon => icon.sizes === size && !icon.purpose));
}
for (const {src, sizes} of [...manifest.icons, {src: 'icons/apple-touch-icon.png', sizes: '180x180'}]) {
    const image = read(src);
    assert.equal(image.toString('ascii', 1, 4), 'PNG');
    assert.equal(image.readUInt32BE(16) + 'x' + image.readUInt32BE(20), sizes);
}
for (const name of modules) {
    const source = read(name).toString();
    for (const [, imported] of source.matchAll(/['"]\.\/(hrm[\w-]*\.js[^'"]*)['"]/g)) {
        assert(modules.includes(imported), 'Import must be covered by the release map: ' + imported);
    }
}

// Exercise the actual worker in a subdirectory, alongside an unrelated site's cache.
const scope = 'https://example.test/myhr/';
const current = 'nr-myhr:' + scope + ':' + version;
const stores = new Map([['unrelated', new Map()], ['nr-myhr:' + scope + ':old', new Map()]]);
const handlers = {};
const self = {
    registration: {scope}, location: {href: scope + 'sw.js?v=' + version},
    addEventListener(name, handler) { handlers[name] = handler; },
    async skipWaiting() {}, clients: {async claim() {}},
};
const caches = {
    async open(name) {
        const entries = new Map();
        stores.set(name, entries);
        return {async put(url, response) { entries.set(url, response); }};
    },
    async keys() { return [...stores.keys()]; },
    async delete(name) { return stores.delete(name); },
    async match(url, {cacheName}) { return stores.get(cacheName)?.get(url)?.clone(); },
};
let online = true;
async function fetch(request, options) {
    if (!online) throw new TypeError('Offline');
    if (typeof request !== 'string') {
        assert.equal(options.cache, 'no-store');
        return new Response('private account', {status: 403});
    }
    assert.equal(options.credentials, 'omit');
    assert.equal(options.redirect, 'error');
    return new Response(read(request.slice(scope.length)), {
        headers: {'content-type': request.endsWith('.png') ? 'image/png' : 'text/html'},
    });
}
vm.runInNewContext(read('sw.js').toString(), {self, caches, fetch, URL, Response});
for (const event of ['install', 'activate']) {
    let task;
    handlers[event]({waitUntil(promise) { task = promise; }});
    await task;
}
assert.deepEqual([...stores.keys()], ['unrelated', current]);
function intercept(path, mode = 'navigate', method = 'GET') {
    let response;
    handlers.fetch({request: {method, mode, url: new URL(path, scope).href}, respondWith(value) { response = value; }});
    return response;
}
assert.equal((await intercept('account/password')).status, 403);
online = false;
for (const path of ['login', 'account/password', 'payroll', 'attendance']) {
    assert.equal(intercept(path, 'navigate', 'POST'), undefined);
    assert.equal(intercept(path, 'same-origin'), undefined);
    const fallback = await intercept(path);
    assert.equal(fallback.status, 503);
    assert.equal(fallback.headers.get('Cache-Control'), 'no-store');
    const html = await fallback.text();
    assert(html.includes('Unable to connect') && html.includes('/myhr/icons/icon-192.png'));
    assert(!html.includes('private account'));
}
assert.equal(intercept('/another-app/'), undefined);
assert.equal(intercept('https://other.example.test/'), undefined);
assert.deepEqual([...stores.get(current).keys()].sort(), [scope + 'icons/icon-192.png', scope + 'offline.html']);
console.log('Passed PWA branding, icon sizes, module coverage, offline isolation and scoped cache cleanup.');
