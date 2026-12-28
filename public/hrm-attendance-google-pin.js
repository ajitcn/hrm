const coordinatesPattern = /^\s*([+-]?(?:\d+(?:\.\d+)?|\.\d+))\s*[,，]\s*([+-]?(?:\d+(?:\.\d+)?|\.\d+))\s*$/;
const googleHost = /^(?:(?:www|maps)\.)?google\.(?:com(?:\.[a-z]{2})?|co\.[a-z]{2}|[a-z]{2})$/;
const embeddedPin = /!3d([+-]?\d+(?:\.\d+)?)!4d([+-]?\d+(?:\.\d+)?)(?=!|$)/g;
const shareLinkPattern = /^https:\/\/(?:maps\.app\.goo\.gl|goo\.gl\/maps)\/[A-Za-z0-9_-]{1,100}\/?(?:[?#][^\s]*)?$/i;

export function mapPinInput(text) {
    return coordinatesPattern.test(text) || /^(?:https?:\/\/|(?:www\.|maps\.)?google\.|goo\.gl\/maps\/)/i.test(text);
}

export function googleShareLink(text) {
    return text.length <= 4096 && shareLinkPattern.test(text);
}

function pinCoordinates(latitude, longitude) {
    const lat = Number(latitude);
    const lng = Number(longitude);
    return Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180
        ? [lat, lng] : null;
}

function coordinatePair(text) {
    const pair = text?.match(coordinatesPattern);
    if (!pair) return null;
    const point = pinCoordinates(pair[1], pair[2]);
    if (!point) throw new Error('Latitude must be between −90 and 90, and longitude between −180 and 180.');
    return point;
}

export function googlePin(text) {
    const input = text.trim();
    if (input.length > 4096) throw new Error('Copy the pin coordinates in Google Maps and paste them here.');
    const copied = coordinatePair(input);
    if (copied) return copied;

    let link;
    try {
        link = new URL(/^https?:\/\//i.test(input) ? input : 'https://' + input);
    } catch {
        throw new Error('Paste the copied coordinates or a full Google Maps pin link.');
    }
    const host = link.hostname.toLowerCase();
    if (googleShareLink(link.href)) {
        throw new Error('Open the short link in Google Maps, then copy and paste the pin coordinates.');
    }
    const mapsPath = link.pathname === '/maps' || link.pathname.startsWith('/maps/');
    if (!['https:', 'http:'].includes(link.protocol) || !googleHost.test(host) || link.username || link.password || link.port
        || (!mapsPath && host !== 'maps.google.com')) {
        throw new Error('Paste a Google Maps pin link or a copied coordinate pair.');
    }

    if (link.pathname.startsWith('/maps/dir')) {
        throw new Error('Open the place itself in Google Maps, then copy its pin coordinates.');
    }

    let path;
    try {
        path = decodeURIComponent(link.pathname);
    } catch {
        throw new Error('Copy the pin coordinates in Google Maps and paste them here.');
    }

    // A place link may contain both its marker and the current map viewport. Use only explicit pins.
    if (/^\/maps\/(?:place|search)\//.test(path)) {
        const pinMatches = [...(path + '!' + (link.searchParams.get('data') ?? '')).matchAll(embeddedPin)];
        const pins = new Map(pinMatches.map((pin) => {
            const point = pinCoordinates(pin[1], pin[2]);
            return [point?.join(','), point];
        }));
        if (pins.size === 1) {
            const point = pins.values().next().value;
            if (point) return point;
        } else if (pins.size > 1) {
            throw new Error('The link has multiple points. Copy the exact pin coordinates from Google Maps.');
        }

        const place = path.split('/')[3]?.replaceAll('+', ' ');
        const point = coordinatePair(place);
        if (point) return point;
    }

    for (const parameter of ['query', 'q']) {
        const point = coordinatePair(link.searchParams.get(parameter)?.replace(/^loc:/i, ''));
        if (point) return point;
    }
    throw new Error('This link does not identify a pin. Right-click the exact spot in Google Maps and copy its coordinates.');
}

export function googleAddressLink(address) {
    const url = new URL('https://www.google.com/maps/');
    const text = address.trim();
    if (text) {
        url.pathname += 'search/';
        url.searchParams.set('api', '1');
        url.searchParams.set('query', text);
    }
    return url.href;
}
