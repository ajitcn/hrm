const alphabet = '23456789CFGHJMPQRVWX';
const inputPattern = /^([23456789CFGHJMPQRVWX]{0,8}\+[23456789CFGHJMPQRVWX]{2,7})(?:[,\s]+(.+))?$/is;
const pairSizes = [20, 1, 0.05, 0.0025, 0.000125];

// An 11-digit full Open Location Code includes one 5-by-4 grid refinement.
export function encodePlusCode(latitude, longitude) {
    const latitudeUnits = Math.min(Math.floor(((latitude + 90) * 40000).toFixed(7)), 180 * 40000 - 1);
    const longitudeUnits = Math.floor((((longitude === 180 ? -180 : longitude) + 180) * 32000).toFixed(7));
    let latitudePairs = Math.floor(latitudeUnits / 5);
    let longitudePairs = Math.floor(longitudeUnits / 4);
    let pairs = '';

    for (const size of pairSizes) {
        const cells = Math.round(size / pairSizes[4]);
        pairs += alphabet[Math.floor(latitudePairs / cells)] + alphabet[Math.floor(longitudePairs / cells)];
        latitudePairs %= cells;
        longitudePairs %= cells;
    }

    const grid = alphabet[(latitudeUnits % 5) * 4 + (longitudeUnits % 4)];
    return `${pairs.slice(0, 8)}+${pairs.slice(8)}${grid}`;
}

export function parsePlusCode(text) {
    const match = inputPattern.exec(text.trim());
    if (!match) return null;

    const code = match[1].toUpperCase();
    const separator = code.indexOf('+');
    if (separator % 2 !== 0) return null;
    if (separator === 8 && (alphabet.indexOf(code[0]) >= 9 || alphabet.indexOf(code[1]) >= 18)) return null;

    return { code, missingPairs: (8 - separator) / 2, locality: match[2]?.trim() ?? '' };
}

export function plusCodeCentre({ code, missingPairs }, reference) {
    let latitude = -90;
    let longitude = -180;
    const repeatDistance = pairSizes[missingPairs - 1];
    if (missingPairs) {
        if (!reference) throw new Error('Include the locality and postcode, or paste the full Plus Code.');
        // A shortened code repeats on a grid. Begin with the reference cell and choose its nearest copy.
        latitude += Math.floor((Math.min(reference[0], 89.999999999) + 90) / repeatDistance) * repeatDistance;
        longitude += Math.floor((normalizeLongitude(reference[1]) + 180) / repeatDistance) * repeatDistance;
    }

    const digits = [...code.replace('+', '')].map((character) => alphabet.indexOf(character));
    let index = 0;
    for (const size of pairSizes.slice(missingPairs)) {
        latitude += digits[index++] * size;
        longitude += digits[index++] * size;
    }

    let latitudeSize = pairSizes[4];
    let longitudeSize = latitudeSize;
    for (const digit of digits.slice(index)) {
        latitudeSize /= 5;
        longitudeSize /= 4;
        latitude += Math.floor(digit / 4) * latitudeSize;
        longitude += (digit % 4) * longitudeSize;
    }
    latitude += latitudeSize / 2;
    longitude += longitudeSize / 2;

    if (missingPairs) {
        const half = repeatDistance / 2;
        if (latitude - reference[0] > half && latitude - repeatDistance >= -90) latitude -= repeatDistance;
        if (reference[0] - latitude > half && latitude + repeatDistance <= 90) latitude += repeatDistance;
        const difference = longitude - normalizeLongitude(reference[1]);
        if (difference > half) longitude -= repeatDistance;
        if (difference < -half) longitude += repeatDistance;
    }
    return [latitude, normalizeLongitude(longitude)];
}

function normalizeLongitude(longitude) {
    return ((longitude + 180) % 360 + 360) % 360 - 180;
}
