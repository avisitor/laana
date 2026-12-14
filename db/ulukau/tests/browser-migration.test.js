const { test } = require('node:test');
const assert = require('node:assert/strict');
const { spawn, execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const http = require('node:http');
const { startFixture } = require('./fixture-server');

const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 ' +
    '(KHTML, like Gecko) Chrome/115.0.0.0 Safari/537.36';

function runCli(args, extraEnv = {}) {
    return new Promise((resolve, reject) => {
        const env = { ...process.env };
        delete env.ULUKAU_BASE_URL;
        Object.assign(env, { ULUKAU_TEST_CHROME_ARGS: '--ignore-certificate-errors' }, extraEnv);
        const child = spawn(process.execPath, ['ulukau-doc.js', ...args], {
            cwd: path.join(__dirname, '..'), env
        });
        let out = '';
        let err = '';
        child.stdout.on('data', d => { out += d; });
        child.stderr.on('data', d => { err += d; });
        const timer = setTimeout(() => child.kill(), 90000);
        child.on('error', reject);
        child.on('close', code => {
            clearTimeout(timer);
            resolve({ code, out, err });
        });
    });
}

function assertScrape(result, outputDir) {
    assert.equal(result.code, 0, `CLI failed: ${result.err}`);
    const data = JSON.parse(result.out);
    assert.match(data.text, /Fixture text for page p1/);
    assert.match(data.text, /Fixture text for page p2/);
    assert.match(data.html, /class="ulukaupagetextview"/);
    assert.ok(fs.existsSync(path.join(outputDir, 'TESTOID.txt')));
    assert.ok(fs.existsSync(path.join(outputDir, 'TESTOID.html')));
}

test('scrapes fixture document via generated URL', async () => {
    const fixture = await startFixture();
    const outputDir = fs.mkdtempSync(path.join(os.tmpdir(), 'ulukau-fixture-'));
    try {
        const result = await runCli(
            ['--oid=TESTOID', '--json=true', `--output=${outputDir}`],
            { ULUKAU_BASE_URL: fixture.base }
        );
        assertScrape(result, outputDir);
        assert.equal(
            fixture.requests[0].url,
            '/ulukau-books/?a=d&d=TESTOID&e=-------en-20--1--txt-txPT-----------'
        );
    } finally {
        await fixture.close();
    }
});

test('scrapes fixture document via explicit URL', async () => {
    const fixture = await startFixture();
    const outputDir = fs.mkdtempSync(path.join(os.tmpdir(), 'ulukau-fixture-'));
    try {
        const result = await runCli(
            ['--oid=TESTOID', '--json=true', `--output=${outputDir}`, `--url=${fixture.url}`],
            { ULUKAU_BASE_URL: fixture.base }
        );
        assertScrape(result, outputDir);
    } finally {
        await fixture.close();
    }
});

test('waitForFunction honours previousText and its timeout', async () => {
    const fixture = await startFixture();
    const outputDir = fs.mkdtempSync(path.join(os.tmpdir(), 'ulukau-fixture-'));
    try {
        const started = Date.now();
        const result = await runCli(
            ['--oid=TESTOID', '--json=true', `--output=${outputDir}`],
            { ULUKAU_BASE_URL: fixture.base }
        );
        const elapsed = Date.now() - started;
        assert.equal(result.code, 0, `CLI failed: ${result.err}`);
        // p3 repeats p2's text: the 2s fast-path timeout plus the 1s loading
        // fallback must be honoured (a dropped previousText argument skips both).
        assert.ok(elapsed >= 3500, `wait fallbacks not honoured (scrape took ${elapsed}ms)`);
    } finally {
        await fixture.close();
    }
});

test('normalizes ULUKAU_BASE_URL without a trailing slash', async () => {
    const fixture = await startFixture();
    const outputDir = fs.mkdtempSync(path.join(os.tmpdir(), 'ulukau-fixture-'));
    try {
        const result = await runCli(
            ['--oid=TESTOID', '--json=true', `--output=${outputDir}`],
            { ULUKAU_BASE_URL: fixture.base.replace(/\/$/, '') }
        );
        assert.equal(result.code, 0, `CLI failed: ${result.err}`);
        assert.equal(
            fixture.requests[0].url,
            '/ulukau-books/?a=d&d=TESTOID&e=-------en-20--1--txt-txPT-----------'
        );
    } finally {
        await fixture.close();
    }
});

test('fixture certificate is long-lived', () => {
    const end = execFileSync('openssl', [
        'x509', '-in', path.join(__dirname, 'cert.pem'), '-noout', '-enddate'
    ], { encoding: 'utf8' }).split('=')[1].trim();
    assert.ok(new Date(end) > new Date(Date.now() + 365 * 24 * 3600 * 1000),
        `fixture cert expires too soon: ${end}`);
});

test('rejects a URL outside the configured base', async () => {
    const result = await runCli(['--url=https://evil.example/ulukau-books/?d=X', '--json=true']);
    assert.match(result.err, /400 URL must start with https:\/\/puke\.ulukau\.org\/ulukau-books\//);
});

test('serves the Express doc route', async () => {
    const fixture = await startFixture();
    process.env.ULUKAU_BASE_URL = fixture.base;
    process.env.ULUKAU_TEST_CHROME_ARGS = '--ignore-certificate-errors';
    const app = require('../service.js');
    const server = app.listen(0, '127.0.0.1');
    try {
        await new Promise(resolve => server.once('listening', resolve));
        const port = server.address().port;
        const url = `http://127.0.0.1:${port}/doc?oid=TESTOID&json=true&url=${encodeURIComponent(fixture.url)}`;
        const body = await new Promise((resolve, reject) => {
            http.get(url, res => {
                let text = '';
                res.on('data', d => { text += d; });
                res.on('end', () => resolve({ status: res.statusCode, text }));
            }).on('error', reject);
        });
        assert.equal(body.status, 200);
        assert.match(JSON.parse(body.text).text, /Fixture text for page p1/);
    } finally {
        await new Promise(resolve => server.close(resolve));
        delete process.env.ULUKAU_BASE_URL;
        delete process.env.ULUKAU_TEST_CHROME_ARGS;
        for (const ext of ['.txt', '.html']) {
            const out = path.join(__dirname, '..', 'output', `TESTOID${ext}`);
            if (fs.existsSync(out)) fs.unlinkSync(out);
        }
        await fixture.close();
    }
});

test('applies the configured user agent and headers', async () => {
    const fixture = await startFixture();
    const outputDir = fs.mkdtempSync(path.join(os.tmpdir(), 'ulukau-fixture-'));
    try {
        const result = await runCli(
            ['--oid=TESTOID', '--json=true', `--output=${outputDir}`],
            { ULUKAU_BASE_URL: fixture.base }
        );
        assert.equal(result.code, 0, `CLI failed: ${result.err}`);
        const request = fixture.requests[0];
        assert.ok(request, 'fixture received no request');
        assert.equal(request.headers['user-agent'], UA);
        assert.equal(request.headers['accept-language'], 'en-US,en;q=0.9');
        assert.equal(request.headers['referer'], 'https://google.com/');
    } finally {
        await fixture.close();
    }
});

test('stealth is active on the shared browser', async () => {
    const { chromium } = require('playwright-extra');
    const stealth = require('puppeteer-extra-plugin-stealth')();
    stealth.enabledEvasions.delete('user-agent-override');
    chromium.use(stealth);
    const UserAgentOverride = require('puppeteer-extra-plugin-stealth/evasions/user-agent-override');
    chromium.use(UserAgentOverride({
        userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 ' +
            '(KHTML, like Gecko) Chrome/115.0.0.0 Safari/537.36',
        locale: 'en-US,en'
    }));
    const fixture = await startFixture();
    const browser = await chromium.launch({
        headless: true,
        executablePath: '/usr/bin/chromium-browser',
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage', '--ignore-certificate-errors']
    });
    try {
        const context = await browser.newContext({ ignoreHTTPSErrors: true });
        const page = await context.newPage();
        await page.goto(fixture.url, { waitUntil: 'networkidle' });
        assert.notEqual(await page.evaluate(() => navigator.webdriver), true);
        assert.match(await page.evaluate(() => navigator.userAgent), /Chrome\/115\.0\.0\.0/);
        assert.equal(await page.evaluate(() => navigator.platform), 'Win32');
    } finally {
        await browser.close();
        await fixture.close();
    }
});
