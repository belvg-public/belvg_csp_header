// @ts-check
const { test, expect, request } = require('@playwright/test');
const { ENVS, EMAIL, PASSWORD } = require('./targets');

/** Log into the BO; leaves the page on an authenticated screen with the module menu. */
async function login(page, env) {
  await page.goto(`${env.base}/${env.admin}/`);
  await page.fill('input[type="email"], input[name="email"]', EMAIL);
  await page.fill('input[type="password"], input[name="passwd"]', PASSWORD);
  await page.click('button[type="submit"], #submit_login');
  // BO keeps connections open, so networkidle never settles — wait for the menu instead.
  await page.waitForSelector('a[href*="belvg-csp"]', { state: 'attached', timeout: 30000 });
}

/** From any BO page, read a valid _token for the belvg-csp routes. */
async function cspToken(page) {
  const href = await page.getAttribute('a[href*="belvg-csp/violations"]', 'href');
  if (!href) throw new Error('CSP menu link not found — module tab missing?');
  return new URL(href, 'http://x').searchParams.get('_token');
}

/** Seed a violation through the public report endpoint. */
function reporter(page, env) {
  return (directive, blocked) =>
    page.request.post(`${env.base}/module/belvg_csp_header/report`, {
      headers: { 'Content-Type': 'application/csp-report' },
      data: { 'csp-report': { 'violated-directive': directive, 'blocked-uri': blocked, 'document-uri': `${env.base}/rt` } },
    });
}

for (const env of ENVS) {
  test.describe(`PrestaShop ${env.name}`, () => {
    test.describe.configure({ mode: 'serial' });

    test('BO login + all three grids render', async ({ page }) => {
      await login(page, env);
      const token = await cspToken(page);
      const grids = [
        { path: 'violations', heading: 'CSP Violations' },
        { path: 'candidates', heading: 'CSP Candidates' },
        { path: 'rules', heading: 'CSP Whitelisted Rules' },
      ];
      for (const g of grids) {
        const resp = await page.goto(`${env.base}/${env.admin}/modules/belvg-csp/${g.path}?_token=${token}`);
        expect(resp.status(), `${g.path} HTTP status`).toBe(200);
        await expect(page.locator('body')).toContainText(g.heading);
        await expect(page.locator('body')).not.toContainText('Whoops, looks like something went wrong');
      }
    });

    test('CSV exports: 200 text/csv, and NOT carrying a CSP header (guard 1b)', async ({ page }) => {
      await login(page, env);
      const token = await cspToken(page);
      for (const path of ['violations/export', 'rules/export']) {
        const r = await page.request.get(`${env.base}/${env.admin}/modules/belvg-csp/${path}?_token=${token}`);
        expect(r.status(), `${path} status`).toBe(200);
        expect(r.headers()['content-type'], `${path} content-type`).toContain('text/csv');
        expect(r.headers()['content-security-policy-report-only'], `${path} must not carry CSP`).toBeUndefined();
        expect(r.headers()['content-security-policy'], `${path} must not carry CSP`).toBeUndefined();
      }
    });

    test('BO HTML pages DO carry the CSP header (guard 1b positive case)', async ({ page }) => {
      await login(page, env);
      const token = await cspToken(page);
      const r = await page.request.get(`${env.base}/${env.admin}/modules/belvg-csp/violations?_token=${token}`);
      expect(r.headers()['content-type']).toContain('text/html');
      expect(r.headers()['content-security-policy-report-only']).toBeTruthy();
    });

    test('risk scoring: candidates grid shows Risk, script/unsafe-inline outranks img host', async ({ page }) => {
      const report = reporter(page, env);
      await report('script-src', 'inline'); // normalizes to 'unsafe-inline' -> critical
      await report('img-src', 'https://cdn.riskdemo.example/x.png'); // low

      await login(page, env);
      const token = await cspToken(page);
      const resp = await page.goto(`${env.base}/${env.admin}/modules/belvg-csp/candidates?_token=${token}&orderBy=risk_score&orderWay=desc`);
      expect(resp.status()).toBe(200);
      const grid = page.locator('#csp_rule_candidate_grid_table');
      await expect(grid).toContainText('Risk');
      const body = await grid.innerText();
      const iScript = body.indexOf("'unsafe-inline'");
      const iImg = body.indexOf('cdn.riskdemo.example');
      expect(iScript, 'unsafe-inline candidate present').toBeGreaterThanOrEqual(0);
      expect(iImg, 'img candidate present').toBeGreaterThanOrEqual(0);
      expect(iScript, 'higher-risk row should sort above lower-risk row').toBeLessThan(iImg);
      // Risk badges are colour-coded by level: critical -> danger, low -> success.
      await expect(grid.locator('tr', { hasText: "'unsafe-inline'" }).first().locator('.badge-danger')).toBeVisible();
      await expect(grid.locator('tr', { hasText: 'cdn.riskdemo.example' }).locator('.badge-success')).toBeVisible();
    });

    test('bulk reject: selected candidates are rejected (and CSRF is enforced)', async ({ page }) => {
      const report = reporter(page, env);
      await report('img-src', 'https://bulkx.demo/a.png');
      await report('font-src', 'https://bulky.demo/b.woff');

      await login(page, env);
      const token = await cspToken(page);
      await page.goto(`${env.base}/${env.admin}/modules/belvg-csp/candidates?_token=${token}`);

      // The grid renders per-row bulk checkboxes and a "Reject selected" bulk action.
      await expect(page.locator('input[name="csp_rule_candidate_bulk[]"]').first()).toBeAttached();
      await expect(page.locator('.js-bulk-action-submit-btn', { hasText: 'Reject selected' })).toBeAttached();

      // Submit exactly what the bulk form submits (checkbox ids -> the tokenized route),
      // via in-page fetch so it carries the BO session + exercises the real controller.
      const result = await page.evaluate(() => {
        const btn = document.querySelector('.js-bulk-action-submit-btn');
        const url = btn.dataset.formUrl;
        const ids = [...document.querySelectorAll('tr')]
          .filter((r) => /bulkx\.demo|bulky\.demo/.test(r.textContent))
          .map((r) => r.querySelector('input[name="csp_rule_candidate_bulk[]"]'))
          .filter(Boolean)
          .map((cb) => cb.value);
        const body = new URLSearchParams();
        ids.forEach((id) => body.append('csp_rule_candidate_bulk[]', id));
        return fetch(url, {
          method: 'POST', credentials: 'include',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body,
        }).then((r) => ({ ids, status: r.status, badToken: url.replace(/_token=[^&]+/, '_token=TAMPERED') }));
      });
      expect(result.ids.length, 'both seeded candidates selectable').toBe(2);
      expect(result.status).toBe(200);

      // Reload the grid; both selected candidates are now rejected.
      await page.goto(`${env.base}/${env.admin}/modules/belvg-csp/candidates?_token=${token}`);
      const grid = page.locator('#csp_rule_candidate_grid_table');
      for (const host of ['bulkx.demo', 'bulky.demo']) {
        await expect(grid.locator('tr', { hasText: host })).toContainText('rejected');
      }

      // CSRF: the same POST with a tampered token is blocked.
      const blocked = await page.evaluate(async (badToken) => {
        const body = new URLSearchParams(); body.append('csp_rule_candidate_bulk[]', '1');
        const r = await fetch(badToken, {
          method: 'POST', credentials: 'include',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body,
        });
        return /invalid token|security/i.test(await r.text());
      }, result.badToken);
      expect(blocked, 'tampered token must be rejected').toBe(true);
    });

    test('"high-risk pending" preset filters to pending candidates with risk >= 45', async ({ page }) => {
      const report = reporter(page, env);
      await report('script-src', 'https://preset-high.demo/a.js'); // risk 50 -> shown
      await report('img-src', 'https://preset-low.demo/b.png'); // risk 10 -> hidden

      await login(page, env);
      const token = await cspToken(page);
      await page.goto(`${env.base}/${env.admin}/modules/belvg-csp/candidates?_token=${token}`);

      await page.locator('a.btn', { hasText: 'Show high-risk pending' }).click();
      await page.waitForLoadState('domcontentloaded');

      const grid = page.locator('#csp_rule_candidate_grid_table');
      await expect(grid).toContainText('preset-high.demo');
      await expect(grid).not.toContainText('preset-low.demo');
    });

    test('Reporting API (reports+json / report-to) reports are ingested', async ({ page }) => {
      // The modern report-to delivery format (batch array, camelCase fields).
      await page.request.post(`${env.base}/module/belvg_csp_header/report`, {
        headers: { 'Content-Type': 'application/reports+json' },
        data: [{
          type: 'csp-violation',
          url: `${env.base}/rj`,
          body: {
            effectiveDirective: 'script-src',
            blockedURL: 'https://reportto-e2e.example/x.js',
            documentURL: `${env.base}/rj`,
            disposition: 'report',
          },
        }],
      });

      await login(page, env);
      const token = await cspToken(page);
      await page.goto(`${env.base}/${env.admin}/modules/belvg-csp/candidates?_token=${token}`);
      await expect(page.locator('#csp_rule_candidate_grid_table')).toContainText('reportto-e2e.example');
    });

    test('orderBy injection payload is neutralized (no SQL error)', async ({ page }) => {
      await login(page, env);
      const token = await cspToken(page);
      const payload = encodeURIComponent('updatexml(0x7e,version(),1)');
      const resp = await page.goto(
        `${env.base}/${env.admin}/modules/belvg-csp/violations?_token=${token}&orderBy=${payload}&orderWay=asc`
      );
      expect(resp.status(), 'injection must not 500').toBe(200);
      await expect(page.locator('body')).toContainText('CSP Violations');
      await expect(page.locator('body')).not.toContainText('SQLSTATE');
      await expect(page.locator('body')).not.toContainText('XPATH syntax error');
    });
  });
}

// Front-office header behaviour (no auth needed).
for (const env of ENVS) {
  test(`Front storefront emits Report-Only CSP — ${env.name}`, async () => {
    const ctx = await request.newContext();
    const r = await ctx.get(`${env.base}/`);
    const csp = r.headers()['content-security-policy-report-only'];
    expect(csp, 'front CSP header').toBeTruthy();
    expect(csp).toContain("default-src 'self'");
    expect(csp).not.toContain('connect-src'); // front policy, not checkout
    // Baseline hardening present on every context.
    expect(csp).toContain("frame-ancestors 'self'"); // clickjacking protection
    expect(csp).toContain("object-src 'none'");
    expect(csp).toContain("base-uri 'self'");
    // Both reporting mechanisms are declared, and the endpoint group is defined.
    expect(csp).toContain('report-uri ');
    expect(csp).toContain('report-to csp-endpoint');
    expect(r.headers()['reporting-endpoints']).toContain('csp-endpoint=');
    await ctx.dispose();
  });

  test(`Checkout /order gets checkout policy in Report-Only mode — ${env.name}`, async () => {
    const ctx = await request.newContext();
    const r = await ctx.get(`${env.base}/order`, { maxRedirects: 0 }).catch((e) => e);
    const headers = r.headers ? r.headers() : {};
    // Checkout policy is tighter (adds connect-src/frame-src) but must be Report-Only by default.
    expect(headers['content-security-policy-report-only'], 'checkout Report-Only').toBeTruthy();
    expect(headers['content-security-policy-report-only']).toContain("connect-src 'self'");
    expect(headers['content-security-policy'], 'must NOT be enforced by default').toBeFalsy();
    await ctx.dispose();
  });
}
