// RelaRiC - accessibility scans (roadmap R1 hardening), after Heratio's tests/e2e/05-ui-components/
// accessibility.spec.ts (heratio#1532): axe-core checks the main public and staff pages of a Workspace holding the
// demonstration dataset (php artisan relaric:demo) against WCAG 2.2 AA (axe tags wcag2a, wcag2aa, wcag21a, wcag21aa,
// wcag22aa). It fails on a regression: a critical or serious rule that a11y-baseline.json does not list for the page, or
// more failing nodes than it lists. Every violation is printed, so the baseline can be lowered as fixes land; it is
// never raised to make a run pass.
// Self-assessment only: automated tools find roughly a third of WCAG failures. A conformance claim still needs a manual
// review with a screen reader.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
import { test, expect, Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import * as fs from 'fs';
import * as path from 'path';

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
const BLOCKING = ['critical', 'serious'];
const BASELINE: Record<string, Record<string, number>> = JSON.parse(fs.readFileSync(path.resolve(__dirname, 'a11y-baseline.json'), 'utf8'));
const PASSWORD = process.env.DEMO_PASSWORD || 'demonstration-password';

async function scan(page: Page, name: string): Promise<string[]> {
  const results = await new AxeBuilder({ page }).withTags(TAGS).analyze();
  for (const v of results.violations) {
    console.log(`[a11y] ${name}: ${v.impact} ${v.id} (${v.nodes.length}) ${v.helpUrl}`);
    for (const n of v.nodes.slice(0, 3)) console.log(`        ${n.target.join(' ')}`);
  }
  const known = BASELINE[name] || {};
  return results.violations
    .filter((v) => BLOCKING.includes(v.impact || ''))
    .filter((v) => v.nodes.length > (known[v.id] ?? 0))
    .map((v) => `${v.impact} ${v.id}: ${v.nodes.length} node(s), baseline ${known[v.id] ?? 0} - ${v.help}`);
}

/** The address of the first link on a page whose address matches, so the scan finds the demonstration's own records. */
async function first(page: Page, from: string, pattern: RegExp): Promise<string> {
  await page.goto(from, { waitUntil: 'domcontentloaded' });
  const hrefs = await page.locator('a[href]').evaluateAll((links) => links.map((a) => (a as HTMLAnchorElement).getAttribute('href') || ''));
  const href = hrefs.find((h) => pattern.test(h));
  expect(href, `a link matching ${pattern} on ${from}`).toBeTruthy();
  return href!;
}

export async function signIn(page: Page, email = 'archivist@demo.invalid') {
  await page.goto('/sign-in', { waitUntil: 'domcontentloaded' });
  await page.locator('input[name="email"]').fill(email);
  await page.locator('input[name="password"]').fill(PASSWORD);
  await page.locator('main button[type="submit"]').first().click();
  await page.waitForLoadState('domcontentloaded');
  expect(await page.locator('form[action$="/sign-out"]').count(), 'signed in').toBeGreaterThan(0);
}

test.describe('Accessibility (WCAG 2.2 AA, automated), public pages', () => {
  for (const [name, url] of [['catalogue', '/discover'], ['search', '/discover?q=minutes'], ['sign-in', '/sign-in'], ['accessibility statement', '/accessibility-statement'],
    ['explore the graph', '/discover/explore'], ['build a graph', '/discover/graph']]) {
    test(`${name} has no new critical or serious violations`, async ({ page }) => {
      await page.goto(url, { waitUntil: 'domcontentloaded' });
      expect(await scan(page, name)).toEqual([]);
    });
  }

  test('a record with a scan has no new critical or serious violations', async ({ page }) => {
    await page.goto(await first(page, '/discover?q=page', /\/discover\/records\//), { waitUntil: 'domcontentloaded' });
    expect(await scan(page, 'record')).toEqual([]);
  });

  test('a record\'s relationship graph has no new critical or serious violations', async ({ page }) => {
    await page.goto(await first(page, '/discover?q=page', /\/discover\/records\//), { waitUntil: 'domcontentloaded' });
    const graph = await page.locator('a[href*="/discover/graph/"]').first().getAttribute('href');
    expect(graph, 'the button to the relationship graph').toBeTruthy();
    await page.goto(graph!, { waitUntil: 'load' });
    expect(await scan(page, 'relationship graph')).toEqual([]);
  });

  test('the light on a relationship graph stops with Pause, and starts stopped where less motion is asked for', async ({ page }) => {
    await page.goto(await first(page, '/discover?q=page', /\/discover\/records\//), { waitUntil: 'domcontentloaded' });
    const graph = (await page.locator('a[href*="/discover/graph/"]').first().getAttribute('href'))!;
    const drawn = () => page.locator('#graph-canvas > canvas[aria-hidden]').evaluate((c: HTMLCanvasElement) => c.toDataURL());
    const moves = async () => { const before = await drawn(); await page.waitForTimeout(400); return before !== await drawn(); };
    await page.goto(graph, { waitUntil: 'load' });
    await expect.poll(moves).toBe(true);
    await page.locator('[data-act="still"]').click();
    await page.waitForTimeout(200);
    expect(await moves(), 'still after Pause').toBe(false);
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto(graph, { waitUntil: 'load' });
    await page.waitForTimeout(500);
    expect(await moves(), 'still where less motion is asked for').toBe(false);
  });

  test('names in a graph are shown as written in 3D, and an entity added to it has its icon', async ({ page }) => {
    await page.goto(await first(page, '/discover?q=page', /\/discover\/records\//), { waitUntil: 'domcontentloaded' });
    await page.goto((await page.locator('a[href*="/discover/graph/"]').first().getAttribute('href'))!, { waitUntil: 'load' });
    const [label, icon] = await page.evaluate(async () => {
      const w = window as any;
      await new Promise((done, failed) => { const s = document.createElement('script'); s.src = '/vendor/graph/3d-force-graph.min.js'; s.nonce = (document.querySelector('script[nonce]') as HTMLScriptElement).nonce; s.onload = done; s.onerror = failed; document.head.append(s); });
      const box = document.body.appendChild(document.createElement('div'));
      const graph = w.OpenricViewer.init3D(box, { nodes: [{ id: 'a', label: 'a', type: 'rico:Record' }], edges: [] });
      return [graph.nodeLabel()({ name: '1 < 2' }), w.OpenricViewer.getIcon({ type: 'rico:Record' }, '#45b7d1')];
    });
    expect(label).toBe('1 &lt; 2');
    expect(icon).toMatch(/^data:image\/svg/);
  });

  test('Explore the graph with a question built, and its answer, have no new critical or serious violations', async ({ page }) => {
    await page.goto('/discover/explore', { waitUntil: 'load' });
    const choice = page.locator('#sparnatural .htmlSelectUiUx.open .item-sel[tabindex="0"]');
    test.skip(await page.locator('#sparnatural').count() === 0, 'no triple store on this host');
    // The first kind, the first kind linked to it, the first link between them (Sparnatural chooses by itself where only one
    // is possible), and any value.
    const any = page.locator('#sparnatural .selectAll');
    for (let i = 0; i < 3 && !(await any.isVisible()); i++) {
      const pressed = await choice.first().elementHandle();
      await pressed!.click();
      await pressed!.waitForElementState('hidden');
      await expect(choice.first().or(any).first()).toBeVisible();
    }
    await any.click();
    expect(await scan(page, 'explore the graph, a question')).toEqual([]);
    await page.locator('#explore-run').click();
    await expect(page.locator('#explore-status')).toHaveText(/\d|Nothing/);
    expect(await scan(page, 'explore the graph, an answer')).toEqual([]);
  });

  test('an authority record has no new critical or serious violations', async ({ page }) => {
    await page.goto(await first(page, '/discover?q=council', /\/discover\/agents\//), { waitUntil: 'domcontentloaded' });
    expect(await scan(page, 'authority record')).toEqual([]);
  });
});

test.describe('Accessibility (WCAG 2.2 AA, automated), staff pages', () => {
  // Signed in once for every staff page: sign-in is rate limited, as it should be.
  test.describe.configure({ mode: 'serial' });
  let session: string;
  test.beforeAll(async ({ browser }) => {
    const page = await browser.newPage();
    await signIn(page);
    session = path.join(require('os').tmpdir(), 'openric-a11y-session.json');
    await page.context().storageState({ path: session });
    await page.close();
  });
  test.use({ storageState: async ({}, use) => use(session) });

  for (const [name, url] of [['dashboard', '/'], ['records', '/records'], ['authority records', '/agents'], ['import', '/imports'],
    ['export', '/records/export'], ['offline catalogues', '/offline-catalogues'], ['search', '/search?q=minutes'],
    // openric/workspace#16: the staff areas the scan left out.
    ['accessions', '/accessions'], ['new accession', '/accessions/new'], ['settings', '/settings'], ['watermark settings', '/settings/watermark'],
    ['dropdowns', '/admin/dropdowns'], ['reading room desk', '/reading-room/desk'], ['researchers', '/reading-room/researchers'],
    // Roadmap 25c: the grid over a search.
    ['grid', '/records/grid?scope=search&q=minutes'],
    // relaric-2: the reparative description review (#72) and transfer offers (#64).
    ['reparative review', '/reparative'], ['guideline packs', '/reparative/guidelines'], ['transfer offers', '/accessions/offers']]) {
    test(`staff ${name} has no new critical or serious violations`, async ({ page }) => {
      await page.goto(url, { waitUntil: 'domcontentloaded' });
      expect(await scan(page, `staff ${name}`)).toEqual([]);
    });
  }

  // On a phone the account menu opened past the left edge, its entries cut off (until 1.4.4).
  for (const width of [360, 820]) {
    test(`every menu opens inside a window ${width} pixels wide`, async ({ page }) => {
      await page.setViewportSize({ width, height: 740 });
      const record = await first(page, '/records', /\/records\/[0-9a-f-]{36}$/);
      for (const url of ['/discover', record!]) {
        await page.goto(url, { waitUntil: 'load' });
        const menus = page.locator('.main-nav details:has(.menu-panel), details.user-menu, details.more');
        expect(await menus.count()).toBeGreaterThan(1);
        for (let i = 0; i < await menus.count(); i++) {
          const outside = await menus.nth(i).evaluate(async (d: HTMLDetailsElement) => {
            document.querySelectorAll('details[open]').forEach(o => o.contains(d) || o.removeAttribute('open'));
            d.open = true;
            await new Promise(done => setTimeout(done, 60)); // the toggle event comes after the change
            const box = (d.querySelector('.menu-panel') ?? d.querySelector(':scope > ul'))!.getBoundingClientRect();
            return box.width > 0 && (box.left < 0 || box.right > window.innerWidth) ? `${d.querySelector('summary')!.textContent!.trim()}: ${box.left} to ${box.right}` : '';
          });
          expect(outside, `${url}: a menu reaches past the window`).toBe('');
        }
      }
    });
  }

  test('staff record, its form and an authority record\'s form have no new critical or serious violations', async ({ page }) => {
    const record = await first(page, '/records', /\/records\/[0-9a-f-]{36}$/);
    await page.goto(record, { waitUntil: 'domcontentloaded' });
    expect(await scan(page, 'staff record')).toEqual([]);
    await page.goto(record + '/edit', { waitUntil: 'domcontentloaded' });
    expect(await scan(page, 'staff record form')).toEqual([]);
    const agent = await first(page, '/agents', /\/agents\/[0-9a-f-]{36}$/);
    await page.goto(agent + '/edit', { waitUntil: 'domcontentloaded' });
    expect(await scan(page, 'staff authority record form')).toEqual([]);
  });

  test('a lens, its form and its result as a graph and a table have no new critical or serious violations, and are made by keyboard', async ({ page }) => {
    await page.goto('/lenses', { waitUntil: 'domcontentloaded' });
    expect(await scan(page, 'staff lenses')).toEqual([]);
    await page.goto('/lenses/new?preset=arrangement', { waitUntil: 'domcontentloaded' });
    // A08 and A18: no mouse from here to the result.
    await page.locator('#title').focus();
    await page.keyboard.type('What the council kept (synthetic)');
    await page.locator('#find').focus();
    await page.keyboard.type('council');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await page.waitForLoadState('domcontentloaded');
    await page.locator('#start input[type="checkbox"]').first().focus();
    await page.keyboard.press('Space');
    expect(await scan(page, 'staff lens form')).toEqual([]);
    await page.locator('button[value="run"]').focus();
    await page.keyboard.press('Enter');
    await page.waitForURL(/\/lenses\/results\//);
    if (await page.getByRole('link', { name: 'Look again' }).count()) {
      await expect(async () => { await page.reload(); expect(await page.getByRole('link', { name: 'Look again' }).count()).toBe(0); }).toPass({ timeout: 60_000 });
    }
    await expect(page.locator('#graph-desc')).toBeVisible();
    const result = page.url();
    expect(await scan(page, 'staff lens result, graph')).toEqual([]);
    await page.goto(result + '?as=table', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('table caption').first()).toBeVisible();
    expect(await scan(page, 'staff lens result, table')).toEqual([]);
  });

  test('staff 3D model page has no new critical or serious violations', async ({ page }) => {
    await page.goto(await first(page, '/search?q=carved', /\/records\/[0-9a-f-]{36}$/), { waitUntil: 'domcontentloaded' });
    const model = await page.locator('a[href$="/model"]').first().getAttribute('href');
    test.skip(!model, 'the demonstration has no 3D model on this host');
    await page.goto(model!, { waitUntil: 'domcontentloaded' });
    expect(await scan(page, 'staff 3d model')).toEqual([]);
  });
});

// WCAG 1.4.10 reflow: at 320 CSS pixels wide no public page scrolls sideways (v0.0.174 did, by 30 pixels, on the catalogue).
test.describe('Reflow at 320 pixels, public pages', () => {
  test.use({ viewport: { width: 320, height: 640 } });
  for (const [name, url] of [['catalogue', '/discover'], ['search', '/discover?q=minutes'], ['sign-in', '/sign-in'],
    ['accessibility statement', '/accessibility-statement'], ['explore the graph', '/discover/explore'], ['ways in', '/discover/ways-in'], ['build a graph', '/discover/graph']]) {
    test(`${name} does not scroll sideways`, async ({ page }) => {
      await page.goto(url, { waitUntil: 'load' });
      const width = await page.evaluate(() => document.documentElement.scrollWidth);
      expect(width, `${url} is ${width} pixels wide`).toBeLessThanOrEqual(320);
    });
  }
  test('a record does not scroll sideways', async ({ page }) => {
    await page.goto(await first(page, '/discover?q=page', /\/discover\/records\//), { waitUntil: 'load' });
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
  });
});

// openric/relaric#41: a passkey registered and used as the second factor, with Chromium's virtual authenticator, and the
// two pages it adds scanned. As reader@demo.invalid, whom no other test signs in as, and removed again at the end. A
// passkey needs a host name rather than an address (WebAuthn's relying party), so the pages are opened at localhost.
test.describe('Passkeys and security keys (#41)', () => {
  test.describe.configure({ mode: 'serial' });
  test('a passkey is registered, signs in as the second factor, and is removed', async ({ page, baseURL }) => {
    const base = (baseURL || 'http://127.0.0.1:8000').replace('127.0.0.1', 'localhost');
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('WebAuthn.enable');
    await cdp.send('WebAuthn.addVirtualAuthenticator', { options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true } });
    const signInAt = async () => {
      await page.goto(base + '/sign-in', { waitUntil: 'domcontentloaded' });
      await page.locator('input[name="email"]').fill('reader@demo.invalid');
      await page.locator('input[name="password"]').fill(PASSWORD);
      await page.locator('main button[type="submit"]').first().click();
      await page.waitForLoadState('domcontentloaded');
    };

    await signInAt();
    await page.goto(base + '/account/two-factor', { waitUntil: 'domcontentloaded' });
    expect(await scan(page, 'two-factor sign-in')).toEqual([]);
    await page.locator('#passkey-name').fill('Virtual key');
    await Promise.all([page.waitForURL(/\/account\/two-factor$/), page.getByRole('button', { name: 'Add a passkey or security key' }).click()]);
    await expect(page.getByRole('cell', { name: 'Virtual key', exact: true })).toBeVisible();

    await page.context().clearCookies(); // signed out: the session goes with its cookie
    await signInAt();
    await expect(page).toHaveURL(/\/sign-in\/two-factor$/);
    expect(await scan(page, 'two-factor challenge')).toEqual([]);
    await Promise.all([page.waitForURL((url) => !url.pathname.startsWith('/sign-in')), page.getByRole('button', { name: 'Use a passkey or security key' }).click()]);
    expect(await page.locator('form[action$="/sign-out"]').count(), 'signed in with the passkey').toBeGreaterThan(0);

    await page.goto(base + '/account/two-factor', { waitUntil: 'domcontentloaded' });
    await Promise.all([page.waitForLoadState('domcontentloaded'), page.getByRole('button', { name: 'Remove Virtual key' }).click()]);
    await expect(page.getByRole('cell', { name: 'Virtual key', exact: true })).toHaveCount(0);
  });
});
