'use strict';

// Two unauthenticated GETs only. Never send cookies, follow redirects or print response data.
const http = require('node:http');
const https = require('node:https');
const fs = require('node:fs');
const assert = require('node:assert/strict');

function get(url) {
    return new Promise((resolve, reject) => {
        const secure = url.protocol === 'https:';
        const request = (secure ? https : http).get(url, {
            agent: false,
            // Trust a disposable certificate only for this loopback HTTPS request.
            ca: secure && url.hostname === '127.0.0.1' && process.env.HRM_LOOPBACK_CERT
                ? fs.readFileSync(process.env.HRM_LOOPBACK_CERT) : undefined,
            rejectUnauthorized: true,
            minVersion: 'TLSv1.2',
            signal: AbortSignal.timeout(15000),
        }, response => {
            response.resume();
            resolve({ status: response.statusCode, headers: response.headers });
        });
        request.on('error', reject);
    });
}

async function check() {
    const target = new URL(process.env.HRM_STAGING_URL);
    assert(target.protocol === 'https:' && !target.username && !target.password &&
        !target.search && !target.hash && target.pathname.endsWith('/'), 'Use an HTTPS base URL ending in /');
    const login = new URL('login', target);
    const plain = new URL(login);
    plain.protocol = 'http:';
    const port = process.env.HRM_STAGING_HTTP_PORT || '80';
    assert(/^\d+$/.test(port) && Number(port) > 0 && Number(port) <= 65535, 'Invalid HTTP port');
    plain.port = port;

    const redirect = await get(plain);
    assert([301, 302, 307, 308].includes(redirect.status) &&
        redirect.headers.location === login.href, 'Expected a direct redirect to the configured HTTPS login');
    const { status, headers } = await get(login);
    assert(status === 200 && /^text\/html\b/i.test(headers['content-type'] || ''), 'Expected an HTML login page');
    assert(/(?:^|,)\s*no-store\s*(?:,|$)/i.test(headers['cache-control'] || ''), 'Missing no-store');
    const age = /(?:^|;)\s*max-age=(\d+)\s*(?:;|$)/i.exec(headers['strict-transport-security'] || '');
    assert(age && Number(age[1]) > 0, 'Missing positive HSTS max-age');
    const cookies = (headers['set-cookie'] || []).filter(value => /^ci_session=[^;]+;/.test(value));
    assert(cookies.length > 0 && cookies.every(value => {
        const flags = value.toLowerCase().split(';').slice(1).map(flag => flag.trim());
        return flags.includes('secure') && flags.includes('httponly') &&
            (flags.includes('samesite=lax') || flags.includes('samesite=strict'));
    }), 'Missing or unsuitable session cookie flags');
    console.log('Passed login redirect, TLS, HSTS, cache policy and session cookie checks.');
}

check().catch(error => {
    console.error('Staging HTTPS check failed.', error.code === 'ERR_ASSERTION' ? error.message : error.code || 'Invalid configuration');
    process.exitCode = 1;
});
