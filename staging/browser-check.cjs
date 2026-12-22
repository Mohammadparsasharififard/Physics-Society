'use strict';

// Run on the local, synthetic-data staging server after starting serve.py.
const fs = require('node:fs/promises');
const path = require('node:path');
const { chromium } = require(process.env.QCAT_PLAYWRIGHT || 'playwright');

const widths = [320, 360, 390, 768, 1024, 1440];
const routes = ['/', '/events', '/paradox', '/register', '/lab', '/education', '/library', '/about', '/account'];
const base = new URL(process.env.QCAT_BASE || 'http://127.0.0.1:8765');
const reportDirectory = process.argv[2];
if (base.origin !== 'http://127.0.0.1:' + base.port || base.username || base.password || !reportDirectory) {
    throw new Error('Use loopback HTTP staging and supply an evidence directory as the first argument.');
}

async function inspect(context, width, route, out) {
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.name + ': ' + error.message));
    try {
        const response = await page.goto(new URL(route, base).href, { waitUntil: 'load', timeout: 25000 });
        await page.evaluate(async () => {
            await document.fonts.ready;
            await new Promise(done => requestAnimationFrame(() => requestAnimationFrame(done)));
        });
        const data = await page.evaluate(() => ({
            title: document.title,
            rtl: document.documentElement.dir === 'rtl',
            main: !!document.querySelector('main h1'),
            overflow: Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth),
            brokenImages: Array.from(document.images).filter(image =>
                image.loading !== 'lazy' && image.complete && image.naturalWidth === 0
            ).map(image => new URL(image.src, location.href).pathname),
            reducedMotion: matchMedia('(prefers-reduced-motion: reduce)').matches,
            cssFontFamilies: Array.from(document.fonts).filter(face => face.status === 'loaded').map(face => face.family),
            localLcpMs: window.qcMeasure.lcp,
            localCls: window.qcMeasure.cls,
            resourceEncodingBytes: performance.getEntriesByType('resource').reduce((n, r) => n + r.encodedBodySize, 0),
            navigationEncodingBytes: performance.getEntriesByType('navigation')[0]?.encodedBodySize ?? null
        }));
        if ((width === 1440 || width === 390) && route !== '/account') {
            const name = (route.slice(1) || 'home') + '-' + width + '.png';
            await page.screenshot({ path: path.join(out, name), animations: 'disabled' });
            data.screenshot = name;
        }
        const success = response?.status() === 200 && data.rtl && data.main &&
            data.overflow === 0 && data.brokenImages.length === 0 && errors.length === 0;
        return { width, route, status: success ? 'PASS' : 'FAIL', http: response?.status(), ...data, errors };
    } catch (error) {
        return { width, route, status: 'FAIL', error: error.message, errors };
    } finally {
        await page.close();
    }
}

async function run() {
    // Refuse unreachable staging before generating any screenshot evidence.
    const ping = await fetch(base, { redirect: 'error' });
    if (!ping.ok) throw new Error('Staging returned HTTP ' + ping.status);
    const browser = await chromium.launch({ executablePath: process.env.QCAT_CHROME || undefined, headless: true });
    const out = path.resolve(reportDirectory);
    const results = [];
    try {
        await fs.mkdir(out, { recursive: true });
        for (const width of widths) {
            const context = await browser.newContext({
                viewport: { width, height: width < 768 ? 844 : 900 }, locale: 'fa-IR',
                reducedMotion: width === 360 ? 'reduce' : 'no-preference'
            });
            await context.addInitScript(() => {
                window.qcMeasure = { lcp: null, cls: 0 };
                new PerformanceObserver(list => {
                    for (const entry of list.getEntries()) window.qcMeasure.lcp = entry.startTime;
                }).observe({ type: 'largest-contentful-paint', buffered: true });
                new PerformanceObserver(list => {
                    for (const entry of list.getEntries()) if (!entry.hadRecentInput) window.qcMeasure.cls += entry.value;
                }).observe({ type: 'layout-shift', buffered: true });
            });
            for (const route of routes) results.push(await inspect(context, width, route, out));
            await context.close();
        }
        const report = {
            createdUtc: new Date().toISOString(), browser: browser.version(), deviceScale: 1,
            conditions: 'Local PHP server, desktop Chromium viewport emulation, no throttling. Encoded response bodies may be uncompressed locally. LCP and CLS sampled after load plus fonts and two frames. No field INP measurement.',
            results
        };
        await fs.writeFile(path.join(out, 'browser-results.json'), JSON.stringify(report, null, 2));
        console.log(results.filter(r => r.status === 'PASS').length + '/' + results.length + ' passed.');
        if (results.some(r => r.status === 'FAIL')) process.exitCode = 1;
    } finally {
        await browser.close();
    }
}

run().catch(error => {
    console.error('Browser QA unavailable or failed: ' + error.message);
    process.exitCode = 1;
});
