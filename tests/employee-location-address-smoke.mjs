// Run with node tests/employee-location-address-smoke.mjs.
import assert from 'node:assert/strict';
import { createGoogleAddressLookup } from '../public/hrm-attendance-google-map.js?v=4';
import { encodePlusCode } from '../public/hrm-attendance-plus-code.js?v=2';
import { initializeAttendancePinLinks } from '../public/hrm-attendance-pin-links.js';

const observers = [];
globalThis.IntersectionObserver = class {
    constructor(callback) {
        this.callback = callback;
        this.targets = new Set();
        observers.push(this);
    }

    observe(node) { this.targets.add(node); }
    unobserve(node) { this.targets.delete(node); }
    disconnect() { this.targets.clear(); }
    show(node) { this.callback([{ target: node, isIntersecting: true }]); }
};

function placeholder(id, savedAddress = '', lookupAddress = true) {
    const output = {
        hidden: savedAddress !== '',
        textContent: savedAddress ? '' : 'Address not recorded',
        classList: new Set(),
        replaceChildren(...children) { this.children = children; },
    };
    return {
        dataset: { locationPinEditor: id },
        savedAddress,
        output,
        hasAttribute: (name) => name === 'data-location-address-lookup' && lookupAddress,
        querySelector(selector) {
            assert.equal(selector, '[data-location-pin-address]');
            return output;
        },
    };
}

function editor(latitude, longitude, key = 'test-key') {
    return {
        querySelector(selector) {
            return selector === 'form'
                ? { elements: { namedItem: (name) => ({ defaultValue: name === 'latitude' ? latitude : longitude, value: '1' }) } }
                : { dataset: { googleMapsKey: key } };
        },
    };
}

const list = placeholder('one', 'Entered address');
const card = placeholder('one', 'Entered address');
const legacy = placeholder('two');
const unavailable = placeholder('no-match');
const savedUnavailable = placeholder('no-match', 'Another entered address');
const noKey = placeholder('no-key');
const invalid = placeholder('invalid');
const branch = placeholder('branch', '', false);
const branchDialog = placeholder('branch', '', false);
const review = placeholder('review', '', false);
const reviewDialog = placeholder('review', '', false);
const editors = {
    one: editor('28.100000', '78.700000'),
    two: editor('30', '77'),
    'no-match': editor('0', '0'),
    'no-key': editor('29', '78', ''),
    invalid: editor('', '78'),
    branch: editor('19.076258', '72.877120'),
    review: editor('25.175940', '83.563126'),
};
let placeholders = [list, card, legacy, unavailable, savedUnavailable, noKey, invalid, branch, branchDialog, review, reviewDialog];
globalThis.document = {
    querySelectorAll: () => placeholders,
    getElementById: (id) => editors[id],
    createElement: (tagName) => ({ tagName, setAttribute(name, value) { this[name] = value; } }),
};

function assertPinLink(row, text, coordinates) {
    const link = row.output.children[0];
    const url = new URL(link.href);
    assert.equal(link.tagName, 'a');
    assert.equal(link.textContent, text);
    assert.match(link['aria-label'], /Google Maps in a new tab/);
    assert.equal(url.origin, 'https://www.google.com');
    assert.equal(url.pathname, '/maps/search/');
    assert.equal(url.searchParams.get('api'), '1');
    assert.equal(url.searchParams.get('query'), coordinates);
    assert.equal(link.target, '_blank');
    assert.equal(link.rel, 'noopener noreferrer');
}

const requests = [];
const controller = new AbortController();
initializeAttendancePinLinks(controller.signal, async (key) => {
    assert.equal(key, 'test-key');
    return async (pin) => {
        requests.push(pin);
        if (pin.lat === 28.1) return '9G8F+5W Example City';
        if (pin.lat === 30) return '7 Synthetic Lane';
        return null;
    };
});
const observer = observers.at(-1);
assert.deepEqual([...observer.targets], [list, card, legacy, unavailable, savedUnavailable]);
for (const row of [branch, branchDialog]) {
    assertPinLink(row, encodePlusCode(19.076258, 72.877120), '19.076258,72.87712');
}
for (const row of [review, reviewDialog]) {
    assertPinLink(row, encodePlusCode(25.175940, 83.563126), '25.17594,83.563126');
}
assert.equal(invalid.output.children, undefined, 'Missing pins have no Maps link');
assert.equal(requests.length, 0, 'No lookup runs before a location is visible');
observer.show(list);
observer.show(card);
observer.show(legacy);
observer.show(unavailable);
await new Promise(setImmediate);
assert.deepEqual(requests, [{ lat: 28.1, lng: 78.7 }, { lat: 30, lng: 77 }, { lat: 0, lng: 0 }]);
for (const row of [list, card]) {
    assert.equal(row.savedAddress, 'Entered address');
    assert.equal(row.output.hidden, false);
    assertPinLink(row, '9G8F+5W Example City', '28.1,78.7');
    assert.equal(row.output.children[1].textContent, 'Google Maps');
}
assertPinLink(legacy, '7 Synthetic Lane', '30,77');
assertPinLink(unavailable, '6FG22222+222', '0,0');
assert.equal(unavailable.output.children[1].textContent, 'Plus Code from saved pin');
assert.equal(savedUnavailable.savedAddress, 'Another entered address');
assert.equal(savedUnavailable.output.hidden, false);
assertPinLink(savedUnavailable, '6FG22222+222', '0,0');
assertPinLink(noKey, encodePlusCode(29, 78), '29,78');
controller.abort();
assert.equal(observer.targets.size, 0);

const failure = placeholder('one');
placeholders = [failure];
initializeAttendancePinLinks(new AbortController().signal, async () => {
    throw new Error('Geocoding is disabled');
});
observers.at(-1).show(failure);
await new Promise(setImmediate);
assertPinLink(failure, encodePlusCode(28.1, 78.7), '28.1,78.7');
assert.equal(failure.output.children[1].textContent, 'Plus Code from saved pin');

// Reference vectors from the Open Location Code project.
assert.equal(encodePlusCode(20.3701125, 2.782234375), '7FG49QCJ+2VX');
assert.equal(encodePlusCode(-90, -145.371), '232P2J2H+2J2');
assert.equal(encodePlusCode(-77.54, 110.22), '2PJGF66C+222');
assert.equal(encodePlusCode(1, 180), encodePlusCode(1, -180));
assert.ok(encodePlusCode(90, 1).startsWith('CFX3X2X2+X2'));

const location = { lat: 0, lng: 0 };
const plusCode = { compound_code: '9G8F+5W Example City', global_code: '8FVC9G8F+5W' };
let response;
class Geocoder {
    async geocode(request) {
        assert.deepEqual(request, { location, fulfillOnZeroResults: true });
        return response;
    }
}
globalThis.window = { google: { maps: {
    async importLibrary(name) {
        assert.equal(name, 'geocoding');
        return { Geocoder };
    },
} } };
document.createElement = () => ({ addEventListener() {} });
document.head = { append() { window.initializeHrmGoogleMaps(); } };

const resolveAddress = await createGoogleAddressLookup('test-key');
response = { results: [{ formatted_address: '7 Synthetic Lane', types: ['street_address'] }], plus_code: plusCode };
assert.equal(await resolveAddress(location), '7 Synthetic Lane');
response = { results: [], plus_code: plusCode };
assert.equal(await resolveAddress(location), plusCode.compound_code);
response = { results: [], plus_code: { global_code: plusCode.global_code } };
assert.equal(await resolveAddress(location), plusCode.global_code);
response = { results: [{ formatted_address: plusCode.compound_code, types: ['plus_code'] }] };
assert.equal(await resolveAddress(location), plusCode.compound_code);
response = { results: [] };
assert.equal(await resolveAddress(location), null);

console.log('Passed exact saved pin links for employees, branches and reviews, scope of Google lookups, Plus Code fallback, and attribution.');
