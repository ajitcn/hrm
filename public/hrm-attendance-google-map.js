let googleLoad;
let authenticationError;
const authenticationEvents = new EventTarget();

async function googleMaps(key) {
    if (authenticationError) throw authenticationError;
    if (!googleLoad) {
        googleLoad = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            const callback = 'initializeHrmGoogleMaps';
            const previousFailure = window.gm_authFailure;
            let settled = false;
            const timeout = setTimeout(() => finish(new Error('Google Maps timed out.')), 9000);

            function finish(error) {
                if (settled) return;
                settled = true;
                clearTimeout(timeout);
                delete window[callback];
                if (error) {
                    window.gm_authFailure = previousFailure;
                    script.remove();
                    reject(error);
                } else {
                    resolve(window.google.maps);
                }
            }

            window[callback] = () => finish();
            window.gm_authFailure = () => {
                authenticationError = new Error('Google Maps could not authenticate.');
                finish(authenticationError);
                authenticationEvents.dispatchEvent(new Event('failure'));
                previousFailure?.();
            };
            script.addEventListener('error', () => finish(new Error('Google Maps could not be loaded.')), { once: true });
            const params = new URLSearchParams({
                key, callback, loading: 'async', v: 'weekly', libraries: 'maps,marker', auth_referrer_policy: 'origin',
            });
            script.src = 'https://maps.googleapis.com/maps/api/js?' + params;
            script.async = true;
            script.referrerPolicy = 'strict-origin';
            document.head.append(script);
        });
    }
    return googleLoad;
}

export async function createGoogleAddressLookup(key) {
    const maps = await googleMaps(key);
    const { Geocoder } = await maps.importLibrary('geocoding');
    if (authenticationError) throw authenticationError;

    const geocoder = new Geocoder();
    const streetTypes = new Set(['street_address', 'subpremise', 'premise', 'intersection']);
    return async (location) => {
        if (authenticationError) throw authenticationError;
        const { results, plus_code: plusCode } = await geocoder.geocode({ location, fulfillOnZeroResults: true });
        const street = results.find((result) => result.formatted_address && result.types.some((type) => streetTypes.has(type)));
        const codeResult = results.find((result) => result.formatted_address && result.types.includes('plus_code'));
        const route = results.find((result) => result.formatted_address && result.types.includes('route'));

        return street?.formatted_address ?? plusCode?.compound_code ?? plusCode?.global_code
            ?? codeResult?.formatted_address ?? route?.formatted_address ?? null;
    };
}

export async function createGoogleAttendanceMap(area, centre, zoom, pick, signal, onAuthFailure) {
    const maps = await googleMaps(area.dataset.googleMapsKey.trim());
    const [{ Map, Circle }, { AdvancedMarkerElement }] = await Promise.all([
        maps.importLibrary('maps'), maps.importLibrary('marker'),
    ]);
    if (signal.aborted) return null;
    if (authenticationError) throw authenticationError;

    const coords = ([lat, lng]) => ({ lat, lng });
    const zoomLimit = Number(area.dataset.detailZoom);
    const map = new Map(area, {
        center: coords(centre), zoom, maxZoom: zoomLimit,
        mapId: area.dataset.googleMapsId || 'DEMO_MAP_ID',
        clickableIcons: false, fullscreenControl: false, mapTypeControl: false, streetViewControl: false,
        gestureHandling: 'cooperative',
    });
    if (authenticationError) throw authenticationError;

    const marker = new AdvancedMarkerElement({ title: 'Attendance centre', gmpDraggable: true });
    const circle = new Circle({
        clickable: false, strokeColor: '#dc2626', strokeOpacity: 1, strokeWeight: 3,
        fillColor: '#ef4444', fillOpacity: 0.15,
    });

    function report(point) {
        if (!point) return;
        const position = typeof point.toJSON === 'function' ? point.toJSON() : point;
        pick([position.lat, position.lng]);
    }

    const click = map.addListener('click', (event) => report(event.latLng));
    for (const name of ['gmp-drag', 'gmp-dragend']) {
        marker.addEventListener(name, () => report(marker.position), { signal });
    }
    if (onAuthFailure) {
        // Google can reject the key after its script callback, when the first map initializes.
        authenticationEvents.addEventListener('failure', onAuthFailure, { signal, once: true });
    }

    return {
        draw(point, metres, fit) {
            if (!point) {
                marker.map = null;
                circle.setMap(null);
                return;
            }
            const centre = coords(point);
            marker.position = centre;
            marker.map = map;
            circle.setMap(metres ? map : null);
            if (metres) {
                circle.setCenter(centre);
                circle.setRadius(metres);
            }
            if (fit) {
                const bounds = metres ? circle.getBounds() : null;
                if (bounds) map.fitBounds(bounds, 24);
                else {
                    map.setCenter(centre);
                    map.setZoom(Math.min(16, zoomLimit));
                }
            }
        },
        resize() {
            maps.event.trigger(map, 'resize');
        },
        remove() {
            click.remove();
            marker.map = null;
            circle.setMap(null);
            maps.event.clearInstanceListeners(map);
            area.replaceChildren();
        },
    };
}
