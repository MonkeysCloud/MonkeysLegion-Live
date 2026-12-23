const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const { createServer } = require('node:net');
const { resolve } = require('node:path');
const { access } = require('node:fs/promises');
const { setTimeout: delay } = require('node:timers/promises');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');

async function main() {
  const bundle = resolve(process.argv[2] || '../MonkeysJS/dist/monkeysjs.min.js');
  await access(bundle);
  const listener = createServer();
  await new Promise((done, reject) => listener.once('error', reject).listen(0, '127.0.0.1', done));
  const { port } = listener.address();
  await new Promise(done => listener.close(done));
  const url = `http://127.0.0.1:${port}`;
  const php = spawn('php', ['-S', `127.0.0.1:${port}`, resolve(__dirname, 'csp-router.php')], {
    env: { ...process.env, MONKEYSJS_BROWSER_BUNDLE: bundle }, stdio: ['ignore', 'ignore', 'inherit'],
  });
  let browser;
  try {
    for (let attempt = 0; ; attempt++) {
      try { await fetch(url); break; }
      catch (error) { if (attempt >= 24 || php.exitCode !== null) throw error; await delay(80); }
    }
    browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
    const page = await browser.newPage();
    page.setDefaultTimeout(5000);
    const failures = [];
    page.on('pageerror', error => failures.push(error.message));
    page.on('console', message => { if (message.type() === 'error') failures.push(message.text()); });
    await page.addInitScript(() => {
      window.cspViolations = [];
      document.addEventListener('securitypolicyviolation', e => window.cspViolations.push(e.violatedDirective));
    });
    const response = await page.goto(url);
    const policy = response.headers()['content-security-policy'];
    assert.match(policy, /'nonce-[a-f0-9]{64}' 'strict-dynamic'/);
    assert.doesNotMatch(policy, /unsafe-eval|unsafe-inline/);
    await page.waitForFunction(() => document.querySelector('#binding').textContent === 'draft: 0');
    await page.locator('#count').click();
    await page.locator('#name').fill('review');
    await page.waitForFunction(() => document.querySelector('#binding').textContent === 'review: 2');
    assert.equal(await page.locator('#live-result').evaluate(node => getComputedStyle(node).display), 'none');
    await page.locator('#save').click();
    await page.waitForFunction(() => document.querySelector('#live-result')?.textContent === 'Saved draft 2');
    assert.deepEqual(await page.evaluate(() => window.cspViolations), []);
    assert.deepEqual(failures, []);
    console.log('CSP browser smoke passed: m-data, event, model, scoped expression, Live hydration, style and wire action.');
  } finally {
    try { await browser?.close(); } finally { php.kill(); }
  }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
