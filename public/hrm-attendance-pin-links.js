import { createGoogleAddressLookup } from './hrm-attendance-google-map.js?v=4';
import { googleAddressLink } from './hrm-attendance-google-pin.js?v=2';
import { encodePlusCode } from './hrm-attendance-plus-code.js?v=2';

function savedPin(editor) {
    const form = editor?.querySelector('form');
    const map = editor?.querySelector('[data-attendance-map]');
    const key = map?.dataset.googleMapsKey?.trim();
    const latitude = form?.elements.namedItem('latitude')?.defaultValue.trim();
    const longitude = form?.elements.namedItem('longitude')?.defaultValue.trim();
    if (!latitude || !longitude) return null;

    const lat = Number(latitude);
    const lng = Number(longitude);
    if (!Number.isFinite(lat) || Math.abs(lat) > 90 || !Number.isFinite(lng) || Math.abs(lng) > 180) return null;
    return {
        key,
        location: { lat, lng },
        plusCode: encodePlusCode(lat, lng),
        url: googleAddressLink(`${lat},${lng}`),
    };
}

function labelPinLink(link, text) {
    link.textContent = text;
    link.setAttribute('aria-label', `${text} (${link.title})`);
}

function showPinLink(node, url, plusCode) {
    const link = document.createElement('a');
    link.href = url;
    link.target = '_blank';
    link.rel = 'noopener noreferrer';
    link.title = 'Open saved pin in Google Maps in a new tab';
    labelPinLink(link, plusCode);

    const attribution = document.createElement('span');
    attribution.className = 'attendance-pin-attribution';
    attribution.setAttribute('translate', 'no');
    attribution.textContent = 'Plus Code from saved pin';
    node.classList.add('attendance-pin-address');
    node.replaceChildren(link, attribution);
    node.hidden = false;
    return { link, attribution };
}

export function initializeAttendancePinLinks(signal, createLookup = createGoogleAddressLookup) {
    if (signal.aborted) return;

    const groups = new Map();
    const byNode = new Map();
    for (const node of document.querySelectorAll('[data-location-pin-editor]')) {
        const id = node.dataset.locationPinEditor;
        let group = groups.get(id);
        if (!group) {
            const pin = savedPin(document.getElementById(id));
            if (!pin) continue;
            group = { ...pin, results: new Map(), visible: new Set(), queued: false };
            groups.set(id, group);
        }
        const output = node.querySelector('[data-location-pin-address]');
        const result = showPinLink(output, group.url, group.plusCode);
        // Only the saved employee directory uses automatic Google geocoding.
        if (!group.key || !node.hasAttribute('data-location-address-lookup')) continue;
        group.results.set(node, result);
        byNode.set(node, group);
    }
    if (byNode.size === 0 || typeof IntersectionObserver === 'undefined') return;

    let lookup;
    let queue = Promise.resolve();
    const observer = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            const group = byNode.get(entry.target);
            if (!group) continue;
            if (!entry.isIntersecting) {
                group.visible.delete(entry.target);
                continue;
            }

            group.visible.add(entry.target);
            if (group.queued) continue;
            group.queued = true;
            queue = queue.then(async () => {
                if (signal.aborted) return;
                if (group.visible.size === 0) {
                    group.queued = false;
                    return;
                }

                // The list and card share a single lookup for the saved pin.
                for (const node of group.results.keys()) {
                    observer.unobserve(node);
                    byNode.delete(node);
                }

                try {
                    lookup ??= createLookup(group.key);
                    const resolveAddress = await lookup;
                    if (signal.aborted) return;
                    const address = await resolveAddress(group.location);
                    if (signal.aborted || !address) return;
                    // Keep the exact saved target and the focused link when the lookup returns.
                    for (const { link, attribution } of group.results.values()) {
                        labelPinLink(link, address);
                        attribution.textContent = 'Google Maps';
                    }
                } catch {
                    // The local Plus Code already gives the admin a usable reference for the pin.
                }
            });
        }
    });
    signal.addEventListener('abort', () => observer.disconnect(), { once: true });

    for (const node of byNode.keys()) observer.observe(node);
}
