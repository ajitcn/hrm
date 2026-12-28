import { createGoogleAttendanceMap } from './hrm-attendance-google-map.js?v=4';
import { googleAddressLink, googlePin, googleShareLink, mapPinInput } from './hrm-attendance-google-pin.js?v=2';
import { encodePlusCode, parsePlusCode, plusCodeCentre } from './hrm-attendance-plus-code.js?v=2';

let leafletLoad;

function loadAsset(element, url, integrity) {
    return new Promise((resolve, reject) => {
        element.integrity = integrity;
        element.crossOrigin = 'anonymous';
        element.addEventListener('load', resolve, { once: true });
        element.addEventListener('error', () => {
            element.remove();
            reject(new Error('The map library could not be loaded.'));
        }, { once: true });
        if (element instanceof HTMLLinkElement) element.href = url;
        else element.src = url;
        document.head.append(element);
    });
}

function leaflet() {
    if (!leafletLoad) {
        const stylesheet = document.createElement('link');
        stylesheet.rel = 'stylesheet';
        const script = document.createElement('script');
        const cdn = 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/';
        leafletLoad = Promise.all([
            loadAsset(stylesheet, cdn + 'leaflet.css', 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY='),
            loadAsset(script, cdn + 'leaflet.js', 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo='),
        ]).then(() => window.L).catch((error) => {
            stylesheet.remove();
            script.remove();
            leafletLoad = undefined;
            throw error;
        });
    }
    return leafletLoad;
}

function coordinates(latitude, longitude) {
    if (!latitude?.trim() || !longitude?.trim()) return null;
    const lat = Number(latitude);
    const lng = Number(longitude);
    return Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180
        ? [lat, lng] : null;
}

function writeCentre(form, [latitude, longitude]) {
    form.elements.namedItem('latitude').value = latitude.toFixed(6);
    form.elements.namedItem('longitude').value = longitude.toFixed(6);
}

function renderBranchChoice(element, branch, hasPin) {
    const title = document.createElement('strong');
    title.textContent = branch.label;
    const pin = document.createElement('span');
    pin.className = hasPin ? 'badge attendance-branch-pin-saved' : 'badge';
    pin.textContent = hasPin ? 'Saved pin' : 'No map pin saved';
    const header = document.createElement('span');
    header.className = 'attendance-branch-choice-heading';
    header.append(title, pin);

    const address = document.createElement('span');
    address.className = 'attendance-address-text attendance-branch-choice-address';
    address.textContent = branch.address || 'No branch address recorded';
    element.classList.add('attendance-branch-choice');
    element.append(header, address);
}

function connectPlaceSearch(area, lookup, signal) {
    const fields = area.closest('fieldset');
    const search = fields.querySelector('[data-attendance-map-search]');
    if (!search) return;
    const form = area.closest('form');
    const address = form.querySelector('[data-location-address]');
    const query = search.querySelector('[data-attendance-map-query]');
    const submit = search.querySelector('[data-attendance-map-submit]');
    const status = search.querySelector('[data-attendance-map-search-status]');
    const results = search.querySelector('[data-attendance-map-results]');
    const google = search.querySelector('[data-attendance-google-search]');
    const dialog = search.closest('dialog');
    const sources = search.querySelectorAll('[data-attendance-map-source]');
    const sourceSelect = search.querySelector('[data-attendance-map-source-select]');
    const setupQueryLabel = search.querySelector('[data-location-query-label]');
    const mapOptions = search.querySelector('[data-location-map-options]');
    const compactControls = fields.hasAttribute('data-compact-map-controls');
    const hints = search.querySelectorAll('[data-attendance-map-hint]');
    const refinement = search.querySelector('[data-attendance-address-refine]');
    const branchReference = fields.querySelector('[data-attendance-branch-reference]');
    const latitude = form.elements.namedItem('latitude');
    const longitude = form.elements.namedItem('longitude');
    const city = refinement?.querySelector('[data-map-search-city]');
    const postcode = refinement?.querySelector('[data-map-search-postcode]');
    const manualAddressSearch = search.dataset.attendanceManualAddress === '1';
    const plusReference = search.dataset.attendancePlusReference;
    let mode = search.dataset.attendanceMapMode;
    let placeQuery = '';
    let searchTimer;
    let searchVersion = 0;
    let inFlight;
    let branchPin;
    const placeholders = {
        pin: setupQueryLabel && !manualAddressSearch ? 'Paste a link or coordinates'
            : (compactControls ? 'Search or paste a pin' : 'Paste a map pin or enter the street address'),
        address: compactControls ? 'Street, city, postcode' : 'Enter street, city and postcode',
        public: compactControls ? 'City or landmark' : 'Enter a city or public landmark',
        branches: 'Branch name, address or postcode',
    };
    const setupLabels = {
        pin: manualAddressSearch ? 'Address or map pin' : 'Map pin or coordinates',
        address: 'Street address or shared pin',
        public: 'City or landmark',
        branches: 'Filter branches',
    };

    function showStatus(message) {
        status.hidden = !message;
        status.textContent = message;
    }

    function resetSearch() {
        clearTimeout(searchTimer);
        searchVersion++;
        results.replaceChildren();
        results.hidden = true;
        showStatus('');
    }

    function refreshActions() {
        const text = query.value.trim();
        const browsingBranches = mode === 'branches';
        const shortLink = googleShareLink(text);
        const pin = mapPinInput(text);
        query.placeholder = placeholders[mode];
        if (setupQueryLabel) setupQueryLabel.textContent = setupLabels[mode];
        if (pin || parsePlusCode(text) || (mode === 'pin' && !manualAddressSearch)) {
            submit.textContent = 'Set pin';
        } else {
            submit.textContent = browsingBranches ? 'Find branches' : (mode === 'pin' ? 'Find address' : 'Find on map');
        }
        google.href = shortLink ? text : googleAddressLink(pin ? '' : text);
        google.hidden = (browsingBranches || pin) && !shortLink;
        results.setAttribute('aria-label', browsingBranches ? 'Saved branches' : 'Location suggestions');
        const googleLabel = shortLink ? 'Open shared link in Google Maps'
            : (mode === 'pin' ? 'Search address in Google Maps' : 'Open Google Maps separately');
        if (setupQueryLabel) {
            google.textContent = shortLink ? googleLabel : 'Open Google Maps in a new tab';
        } else if (compactControls) {
            google.textContent = 'Google Maps';
            google.setAttribute('aria-label', googleLabel);
        } else {
            google.textContent = googleLabel;
        }
    }

    function placePin(point, approximate = false, branch = null) {
        writeCentre(form, point);
        form.dispatchEvent(new CustomEvent('attendance-map-centre', { detail: { approximate } }));
        if (branch) {
            if (setupQueryLabel && address && !address.value.trim() && branch.address) {
                address.value = branch.address.replace(/\s+/g, ' ').trim();
            }
            if (branchReference) {
                branchPin = coordinates(latitude.value, longitude.value);
                const [lat, lng] = point;
                const code = encodePlusCode(lat, lng);
                const link = branchReference.querySelector('[data-attendance-branch-pin-link]');
                branchReference.querySelector('[data-attendance-branch-name]').textContent = branch.label;
                branchReference.querySelector('[data-attendance-branch-address]').textContent = branch.address || 'No branch address recorded';
                link.href = googleAddressLink(`${lat},${lng}`);
                link.textContent = `${code} · Google Maps`;
                link.setAttribute('aria-label', `${code} (open ${branch.label}’s saved pin in Google Maps in a new tab)`);
                branchReference.hidden = false;
            }
            showStatus(`Pin set from ${branch.label}.`);
            return;
        }
        resetSearch();
        if (!setupQueryLabel) {
            showStatus(approximate ? 'Area match. Move the pin to the exact location before saving.' : 'Pin placed. Review the location settings before saving.');
        }
    }

    function clearMovedBranchReference() {
        if (!branchPin) return;
        const point = coordinates(latitude.value, longitude.value);
        if (point?.every((value, index) => value === branchPin[index])) return;
        branchReference.hidden = true;
        branchPin = null;
        showStatus('Pin moved from the selected branch.');
    }

    async function lookupPlace(parameters, plusCode = null) {
        const version = ++searchVersion;
        const isCurrent = () => !signal.aborted && version === searchVersion && (!dialog || dialog.open);
        // Each POST can rotate the session CSRF token. Let the last lookup finish before starting the next.
        if (inFlight) await inFlight.catch(() => {});
        if (!isCurrent()) return;

        const browsingBranches = parameters.source === 'branches';
        showStatus(browsingBranches ? 'Loading branches…'
            : (plusCode ? 'Finding the Plus Code’s locality…' : (parameters.pin_link ? 'Opening the shared pin…' : 'Searching…')));
        const request = lookup(search.dataset.attendanceMapSearch, parameters, signal);
        inFlight = request;
        try {
            const data = await request;
            if (!isCurrent()) return;
            if (parameters.pin_link) {
                placePin(googlePin(data.pinLink));
                return;
            }
            let matches = data.results;
            if (plusCode) {
                const candidates = new Map();
                for (const match of matches) {
                    const [latitude, longitude] = plusCodeCentre(plusCode, [match.latitude, match.longitude]);
                    const key = latitude.toFixed(6) + ',' + longitude.toFixed(6);
                    candidates.set(key, { label: match.label, latitude, longitude });
                }
                matches = [...candidates.values()];
                if (matches.length === 1) {
                    placePin([matches[0].latitude, matches[0].longitude]);
                    return;
                }
            }
            if (matches.length === 0) {
                showStatus(plusCode ? 'No locality matched this Plus Code. Try the full Plus Code or coordinates.' : browsingBranches
                    ? (parameters.q ? 'No branches match that name or address.' : 'No branches are available to you.')
                    : 'No matching places found. Try including the city or postcode.');
                return;
            }
            for (const match of matches) {
                const option = document.createElement('li');
                const hasPin = match.latitude !== null && match.longitude !== null;
                if (!hasPin) {
                    const unpinned = document.createElement('span');
                    unpinned.className = 'attendance-map-unpinned';
                    if (browsingBranches) renderBranchChoice(unpinned, match, false);
                    else unpinned.textContent = `${match.label} · No map pin saved`;
                    option.append(unpinned);
                    results.append(option);
                    continue;
                }
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'quiet';
                if (browsingBranches) renderBranchChoice(button, match, true);
                else button.textContent = match.approximate ? `${match.label} · Area match` : match.label;
                button.addEventListener('click', () => {
                    if (!browsingBranches && !plusCode && !match.approximate) query.value = match.label;
                    if (address && !plusCode && !match.approximate
                        && ['address', 'manual_address'].includes(parameters.source)
                        && match.label.length <= address.maxLength) {
                        address.value = match.label;
                    }
                    refreshActions();
                    placePin([match.latitude, match.longitude], match.approximate, browsingBranches ? match : null);
                    if (!browsingBranches) query.focus();
                }, { signal });
                option.append(button);
                results.append(option);
            }
            results.hidden = false;
            const single = matches.length === 1;
            const resultType = browsingBranches ? (single ? 'branch' : 'branches') : (single ? 'location' : 'locations');
            showStatus(plusCode ? 'Choose the locality for this Plus Code.'
                : `${matches.length} ${resultType} found.`);
        } catch (error) {
            if (isCurrent()) showStatus(error.message);
        } finally {
            if (inFlight === request) inFlight = undefined;
        }
    }

    function findPlace() {
        const text = query.value.trim();
        resetSearch();
        const plusCode = parsePlusCode(text);
        if (plusCode) {
            if (!plusCode.missingPairs) {
                placePin(plusCodeCentre(plusCode));
            } else if (!plusReference || (plusReference === 'postcode' && plusCode.missingPairs > 2)) {
                showStatus('Paste the full Plus Code or coordinates to place this pin.');
            } else if (!plusCode.locality) {
                showStatus('Include the locality and postcode after the short Plus Code.');
            } else {
                lookupPlace({ plus_locality: plusCode.locality }, plusCode);
            }
            return;
        }
        if (mapPinInput(text)) {
            if (googleShareLink(text)) {
                lookupPlace({ pin_link: text });
            } else {
                try {
                    placePin(googlePin(text));
                } catch (error) {
                    showStatus(error.message);
                }
            }
            return;
        }
        if (mode === 'pin' && !manualAddressSearch) {
            if (text) {
                showStatus(setupQueryLabel ? 'Open Google Maps, copy the exact pin and paste it here.'
                    : 'Choose Search address in Google Maps and paste the exact pin back here.');
                if (mapOptions) mapOptions.open = true;
                google.focus();
            } else {
                showStatus('Paste the employee’s shared map pin or coordinates.');
                query.focus();
            }
            return;
        }
        if ((mode !== 'branches' && text.length < 2) || text.length > 160) {
            showStatus(mode === 'branches'
                ? 'Enter a branch name or address up to 160 characters.'
                : 'Enter an address or place name between 2 and 160 characters.');
            query.focus();
            return;
        }
        lookupPlace(searchParameters(text));
    }

    function searchParameters(text) {
        const parameters = { q: text, source: mode === 'pin' ? 'manual_address' : mode };
        if (mode !== 'branches' && refinement) {
            parameters.city = city.value.trim();
            parameters.postcode = postcode.value.trim();
        }
        return parameters;
    }

    function suggestPlaces(event) {
        resetSearch();
        refreshActions();
        if (mode === 'pin' || event.isComposing) return;
        const text = query.value.trim();
        const publicPlaces = mode === 'public';
        const minimum = mode === 'branches' ? 0 : (publicPlaces ? 4 : 3);
        if (text.length < minimum || text.length > 160 || mapPinInput(text) || parsePlusCode(text)) return;
        // The public development endpoint has a lower request limit than a private search provider.
        searchTimer = setTimeout(() => lookupPlace(searchParameters(text)), publicPlaces ? 2100 : 450);
    }

    function browseBranches() {
        if (mode !== 'branches') return;
        query.value = '';
        refreshActions();
        lookupPlace({ q: '', source: 'branches' });
    }

    function changeMode(nextMode) {
        if (mode === nextMode) return;
        if (nextMode === 'branches') placeQuery = query.value;
        else if (mode === 'branches') query.value = placeQuery;
        mode = nextMode;
        resetSearch();
        for (const choice of sources) {
            choice.setAttribute('aria-pressed', String(choice.dataset.attendanceMapSource === mode));
        }
        for (const hint of hints) {
            hint.hidden = hint.dataset.attendanceMapHint !== mode;
        }
        if (refinement) refinement.hidden = mode === 'branches';
        if (mode === 'branches') browseBranches();
        else refreshActions();
    }

    for (const source of sources) {
        source.addEventListener('click', () => {
            changeMode(source.dataset.attendanceMapSource);
            query.focus();
        }, { signal });
    }
    sourceSelect?.addEventListener('change', () => changeMode(sourceSelect.value), { signal });

    refreshActions();
    if (!dialog || dialog.open) browseBranches();
    if (dialog) {
        const dialogObserver = new MutationObserver(() => {
            if (dialog.open) browseBranches();
            else resetSearch();
        });
        dialogObserver.observe(dialog, { attributes: true, attributeFilter: ['open'] });
        signal.addEventListener('abort', () => dialogObserver.disconnect(), { once: true });
    }
    for (const field of [city, postcode]) {
        field?.addEventListener('input', resetSearch, { signal });
        field?.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' || event.isComposing) return;
            event.preventDefault();
            findPlace();
        }, { signal });
    }
    for (const field of [latitude, longitude]) {
        field.addEventListener('input', clearMovedBranchReference, { signal });
    }
    form.addEventListener('attendance-map-centre', clearMovedBranchReference, { signal });
    query.addEventListener('input', suggestPlaces, { signal });
    query.addEventListener('compositionend', suggestPlaces, { signal });
    query.addEventListener('paste', (event) => {
        const text = event.clipboardData?.getData('text')?.trim() ?? '';
        const plusCode = parsePlusCode(text);
        if (plusCode ? plusCode.missingPairs : (!mapPinInput(text) || googleShareLink(text))) return;
        try {
            const point = plusCode ? plusCodeCentre(plusCode) : googlePin(text);
            event.preventDefault();
            query.value = text;
            refreshActions();
            placePin(point);
        } catch {
            // Keep an incomplete or invalid link in the input so it can be corrected.
        }
    }, { signal });
    google.addEventListener('click', () => {
        showStatus('In Google Maps, right-click or touch and hold the exact spot. Copy its coordinates and paste them here.');
    }, { signal });
    submit.addEventListener('click', findPlace, { signal });
    const branchMapLink = search.querySelector('[data-attendance-branch-map-link]');
    branchMapLink?.addEventListener('click', () => {
        query.value = branchMapLink.dataset.attendanceBranchMapLink;
        refreshActions();
        findPlace();
    }, { signal });
    signal.addEventListener('abort', () => clearTimeout(searchTimer), { once: true });

    function dismissResults(event) {
        if (event.key !== 'Escape' || (results.hidden && !inFlight)) return;
        event.preventDefault();
        event.stopPropagation();
        resetSearch();
        query.focus();
    }

    query.addEventListener('keydown', (event) => {
        if (event.isComposing) return;
        dismissResults(event);
        if (event.key === 'ArrowDown' && !results.hidden) {
            event.preventDefault();
            results.querySelector('button')?.focus();
        }
        if (event.key === 'Enter') {
            event.preventDefault();
            if (!results.hidden) results.querySelector('button')?.focus();
            else findPlace();
        }
    }, { signal });
    results.addEventListener('keydown', (event) => {
        dismissResults(event);
        if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
        event.preventDefault();
        const buttons = [...results.querySelectorAll('button')];
        const index = buttons.indexOf(event.target);
        const next = buttons[index + (event.key === 'ArrowDown' ? 1 : -1)];
        if (next) next.focus();
        else if (event.key === 'ArrowUp') query.focus();
    }, { signal });
}

function connectLocationPinStatus(area, signal) {
    const status = area.closest('fieldset').querySelector('[data-location-pin-status]');
    if (!status) return;

    const form = area.closest('form');
    const latitude = form.elements.namedItem('latitude');
    const longitude = form.elements.namedItem('longitude');
    const hasPin = () => coordinates(latitude.value, longitude.value) !== null;

    function updatePin(event) {
        const state = hasPin() ? (event?.detail?.approximate ? 'approximate' : 'selected') : 'pending';
        if (status.dataset.pinState === state) return;
        status.dataset.pinState = state;
        status.textContent = {
            pending: 'Click the map or search to set a pin.',
            approximate: 'Approximate pin. Move it to the exact spot.',
            selected: 'Pin set.',
        }[state];
    }

    for (const field of [latitude, longitude]) {
        field.addEventListener('input', updatePin, { signal });
    }
    form.addEventListener('attendance-map-centre', updatePin, { signal });
    form.addEventListener('submit', (event) => {
        if (hasPin()) return;
        event.preventDefault();
        status.dataset.pinState = 'missing';
        status.textContent = 'Set a pin before saving.';
        status.focus();
    }, { signal });
    updatePin();
}

function connectLocationAvailability(form, signal) {
    const summary = form.querySelector('[data-location-availability-status]');
    if (!summary) return;

    const { enabled, starts_on: start, ends_on: end } = form.elements;
    function updateSummary() {
        const status = enabled.value === '1' ? 'Active' : 'Disabled';
        const dates = start.value && end.value ? 'Date range' : (start.value || end.value ? 'Incomplete dates' : 'Ongoing');
        summary.textContent = status + ' · ' + dates;
    }

    for (const field of [enabled, start, end]) {
        field.addEventListener('change', updateSummary, { signal });
    }
    updateSummary();
}

function radiusMetres(value) {
    // Match the server's accepted decimal forms and convert exactly to whole metres.
    const match = /^([0-9]{1,5})?(?:[.,]([0-9]{1,3}))?$/.exec(value.trim());
    if (!match) return 0;
    const metres = Number(match[1] ?? '') * 1000 + Number((match[2] ?? '').padEnd(3, '0'));
    return metres >= 1 && metres <= 20000000 ? metres : 0;
}

function connectRadiusPresets(group, signal) {
    const radius = group.closest('form').elements.namedItem('radius_km');
    if (!radius) return;
    const presets = group.querySelectorAll('[data-attendance-radius]');
    function updateSelection() {
        const metres = radiusMetres(radius.value);
        for (const preset of presets) {
            preset.setAttribute('aria-pressed', String(metres === radiusMetres(preset.dataset.attendanceRadius)));
        }
    }

    for (const preset of presets) {
        preset.addEventListener('click', () => {
            radius.value = preset.dataset.attendanceRadius;
            radius.dispatchEvent(new Event('change'));
        }, { signal });
    }
    radius.addEventListener('input', updateSelection, { signal });
    radius.addEventListener('change', updateSelection, { signal });
    updateSelection();
}

function leafletMap(L, area, centre, zoom, pick, tileError) {
    const map = L.map(area, { scrollWheelZoom: false, worldCopyJump: true });
    const tileUrl = area.dataset.tileUrl;
    const tileZoom = Number(area.dataset.detailZoom);
    const attribution = document.createElement('span');
    attribution.textContent = area.dataset.tileAttribution;
    const source = tileUrl === 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'
        ? '<a href="https://www.openstreetmap.org/copyright" referrerpolicy="strict-origin">© OpenStreetMap contributors</a>'
        : attribution.outerHTML;
    const tiles = L.tileLayer(tileUrl, {
        maxNativeZoom: tileZoom,
        maxZoom: tileZoom > 14 ? 19 : 18,
        referrerPolicy: 'strict-origin',
        attribution: source,
    });
    tiles.on('tileerror', tileError);

    const marker = L.marker([0, 0], {
        alt: 'Attendance centre', draggable: true,
        icon: L.divIcon({ className: 'attendance-map-pin', iconSize: [18, 18] }),
    });
    const circle = L.circle([0, 0], { radius: 0, color: '#dc2626', weight: 3, fillColor: '#ef4444', fillOpacity: 0.15, interactive: false });
    function report(point) {
        const normalized = point.wrap();
        pick([normalized.lat, normalized.lng]);
    }

    map.setView(centre, zoom);
    tiles.addTo(map);
    map.on('click', (event) => report(event.latlng));
    marker.on('drag', () => report(marker.getLatLng()));
    return {
        draw(point, metres, fit) {
            if (!point) {
                marker.remove();
                circle.remove();
                return;
            }
            marker.setLatLng(point).addTo(map);
            if (metres) circle.setLatLng(point).setRadius(metres).addTo(map);
            else circle.remove();
            if (fit) {
                if (metres) map.fitBounds(circle.getBounds(), { padding: [24, 24], maxZoom: 17, animate: false });
                else map.setView(point, 16, { animate: false });
            }
        },
        resize: () => map.invalidateSize({ pan: false }),
        remove: () => map.remove(),
    };
}

async function mapEditor(area, signal) {
    const form = area.closest('form');
    const latitude = form.elements.namedItem('latitude');
    const longitude = form.elements.namedItem('longitude');
    const radius = form.elements.namedItem('radius_km');
    const fields = area.closest('fieldset');
    const coordinateEditor = fields.querySelector('[data-attendance-map-coordinates]');
    const feedback = fields.querySelector('[data-attendance-map-status]');
    const googleOnly = area.dataset.mapProvider === 'google';
    const googleKey = area.dataset.googleMapsKey?.trim();
    const saved = () => coordinates(latitude.value, longitude.value);
    const initialCentre = saved() ?? coordinates(area.dataset.initialLatitude, area.dataset.initialLongitude);
    const centre = initialCentre ?? [22.5, 79];
    const zoom = initialCentre ? 13 : 5;
    let map;
    let fallback = false;

    function draw(fit) {
        map?.draw(saved(), radiusMetres(radius?.value ?? ''), fit);
    }

    function pick(point) {
        writeCentre(form, point);
        latitude.dispatchEvent(new Event('input'));
        draw(false);
    }

    function showGoogleUnavailable(message) {
        map?.remove();
        map = null;
        area.replaceChildren();
        area.hidden = true;
        const adjustment = fields.querySelector('.attendance-map-adjustment');
        if (adjustment) adjustment.hidden = true;
        feedback.hidden = false;
        feedback.textContent = message + ' Search for a place, paste a pin, or enter coordinates.';
        const mapOptions = coordinateEditor.closest('[data-location-map-options]');
        if (mapOptions) mapOptions.open = true;
        coordinateEditor.open = true;
    }

    const googleUnavailable = () => showGoogleUnavailable('Google Maps could not load. Check the Maps JavaScript API key and allowed website.');
    if (googleOnly && !googleKey) {
        showGoogleUnavailable('Google Maps needs a Maps JavaScript API browser key.');
        return null;
    }

    if (googleKey) {
        try {
            map = await createGoogleAttendanceMap(area, centre, zoom, pick, signal, googleOnly ? googleUnavailable : undefined);
        } catch {
            if (signal.aborted) return null;
            if (googleOnly) {
                googleUnavailable();
                return null;
            }
            fallback = true;
            area.replaceChildren();
        }
    }
    if (signal.aborted) return null;
    if (!map) {
        const L = await leaflet();
        if (signal.aborted) return null;
        map = leafletMap(L, area, centre, zoom, pick, () => {
            feedback.hidden = false;
            feedback.textContent = 'Map tiles are unavailable. You can search for a place or enter coordinates.';
            coordinateEditor.open = true;
        });
    }
    if (fallback) {
        feedback.hidden = false;
        feedback.textContent = 'Google Maps is unavailable. The alternate map is active.';
    } else {
        feedback.hidden = true;
    }
    draw(true);
    for (const field of [latitude, longitude]) {
        field.addEventListener('change', () => draw(true), { signal });
    }
    radius?.addEventListener('input', () => draw(false), { signal });
    radius?.addEventListener('change', () => draw(true), { signal });
    form.addEventListener('attendance-map-centre', () => draw(true), { signal });
    signal.addEventListener('abort', () => map?.remove(), { once: true });
    return map;
}

export function initializeAttendanceMaps(signal, lookup) {
    for (const group of document.querySelectorAll('[data-attendance-radius-presets]')) {
        connectRadiusPresets(group, signal);
    }
    for (const area of document.querySelectorAll('[data-attendance-map]')) {
        connectPlaceSearch(area, lookup, signal);
        connectLocationPinStatus(area, signal);
        connectLocationAvailability(area.closest('form'), signal);
        let map;
        let loading = false;
        const observer = new ResizeObserver(async ([entry]) => {
            if (!entry.contentRect.width || !entry.contentRect.height || loading || signal.aborted) return;
            if (map) {
                map.resize();
                return;
            }
            loading = true;
            try {
                map = await mapEditor(area, signal);
            } catch {
                if (signal.aborted) return;
                const fields = area.closest('fieldset');
                const feedback = fields.querySelector('[data-attendance-map-status]');
                feedback.hidden = false;
                feedback.textContent = 'The live map could not load. Search for a place or enter coordinates.';
                fields.querySelector('[data-attendance-map-coordinates]').open = true;
            } finally {
                loading = false;
            }
        });
        signal.addEventListener('abort', () => observer.disconnect(), { once: true });
        observer.observe(area);
    }
}
