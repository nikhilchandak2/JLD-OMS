/**
 * Capture live CRM / order-processing screens at a fixed viewport.
 * Writes PNG files + .manifest.json used by build-pdf.mjs (only real captures are embedded).
 */
import { chromium } from 'playwright';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const OUT = path.join(__dirname, 'screenshots');
const MANIFEST = path.join(__dirname, '.manifest.json');

const BASE = (process.env.SOP_BASE_URL || 'https://oms.jldminerals.com').replace(/\/$/, '');
const EMAIL = process.env.SOP_CAPTURE_EMAIL || 'admin@jldminerals.com';
const PASSWORD = process.env.SOP_CAPTURE_PASSWORD || 'Jld@Passw0rd!';

const VIEWPORT = { width: 1440, height: 900 };

fs.mkdirSync(OUT, { recursive: true });

const shots = [];

function record(entry) {
  shots.push(entry);
  console.log('  captured', entry.id, '←', entry.route);
}

async function settle(page, extraMs = 900) {
  await page.waitForLoadState('domcontentloaded');
  try {
    await page.waitForLoadState('networkidle', { timeout: 8000 });
  } catch {
    /* CRM pages keep a poll; ignore */
  }
  await page.waitForTimeout(extraMs);
  await page.evaluate(() => {
    document.querySelectorAll('#error-container, .error-message').forEach((el) => {
      if (!String(el.textContent || '').trim()) el.style.display = 'none';
    });
  });
}

async function shotPage(page, id, caption, opts = {}) {
  const file = `${id}.png`;
  const filePath = path.join(OUT, file);
  if (opts.locator) {
    const loc = page.locator(opts.locator).first();
    await loc.waitFor({ state: 'visible', timeout: 12000 });
    await loc.screenshot({ path: filePath, animations: 'disabled' });
  } else {
    await page.screenshot({
      path: filePath,
      fullPage: Boolean(opts.fullPage),
      animations: 'disabled',
    });
  }
  const title = await page.title();
  record({
    id,
    file,
    route: opts.route || new URL(page.url()).pathname,
    caption,
    pageTitle: title,
    fullPage: Boolean(opts.fullPage),
    locator: opts.locator || null,
  });
}

async function goto(page, route) {
  await page.goto(BASE + route, { waitUntil: 'domcontentloaded', timeout: 45000 });
  await settle(page);
}

async function apiJson(page, route) {
  return page.evaluate(async (url) => {
    const res = await fetch(url, { credentials: 'same-origin' });
    const text = await res.text();
    try {
      return JSON.parse(text);
    } catch {
      return { ok: false, status: res.status, text: text.slice(0, 200) };
    }
  }, route);
}

async function firstId(list) {
  if (!Array.isArray(list) || list.length === 0) return null;
  const row = list[0];
  return row.id ?? row.party_id ?? null;
}

async function main() {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({
    viewport: VIEWPORT,
    deviceScaleFactor: 2,
    userAgent:
      'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
  });
  const page = await context.newPage();
  page.setDefaultTimeout(25000);

  console.log('Base URL', BASE);

  await goto(page, '/login');
  await shotPage(page, 'login', 'Sign-in screen', { route: '/login' });

  await page.fill('#email', EMAIL);
  await page.fill('#password', PASSWORD);
  await page.click('#loginBtn');
  try {
    await page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 20000 });
  } catch {
    const err = await page.locator('#error-container, .error-message, .alert-danger').first().textContent().catch(() => '');
    throw new Error('Login failed at ' + BASE + '. ' + String(err || '').trim());
  }
  await settle(page, 1200);

  await shotPage(page, 'after-login-header', 'Header after sign-in (name and role at top right)', {
    locator: 'nav.app-topbar, nav.navbar',
    route: new URL(page.url()).pathname,
  });

  await goto(page, '/crm');
  await shotPage(page, 'crm-dashboard', 'CRM Dashboard — shortcuts, pipeline chips, activity, tasks', {
    route: '/crm',
    fullPage: false,
  });

  const crmToggle = page.locator('a.nav-link.dropdown-toggle', { hasText: 'CRM' }).first();
  await crmToggle.click();
  await page.waitForTimeout(400);
  await shotPage(page, 'crm-menu', 'CRM dropdown — every CRM destination', { route: '/crm' });
  await page.keyboard.press('Escape');

  await goto(page, '/orders');
  const ordersToggle = page.locator('a.nav-link.dropdown-toggle', { hasText: 'Orders' }).first();
  if (await ordersToggle.count()) {
    await ordersToggle.click();
    await page.waitForTimeout(400);
    await shotPage(page, 'orders-menu', 'Orders dropdown — list, New Order, dispatch, handoffs', { route: '/orders' });
    await page.keyboard.press('Escape');
  }

  const companyBtn = page.locator('#companySwitcherBtn');
  if (await companyBtn.count()) {
    await companyBtn.click();
    await page.waitForTimeout(400);
    await shotPage(page, 'company-switcher', 'Company switcher on the Orders section', { route: '/orders' });
    await page.keyboard.press('Escape');
  }

  await goto(page, '/crm/deals/new');
  await shotPage(page, 'new-enquiry', 'New enquiry — five required fields for Stage 1 capture', {
    route: '/crm/deals/new',
    fullPage: false,
  });

  await goto(page, '/crm/deals');
  await shotPage(page, 'deals-list', 'Deals list — 7-stage pipeline, filters, stage chips', {
    route: '/crm/deals',
    fullPage: false,
  });

  const dealsPayload = await apiJson(page, '/api/crm/deals?status=active');
  const deals = dealsPayload.data || dealsPayload.deals || [];
  const dealId = await firstId(deals);
  if (dealId) {
    await goto(page, '/crm/deals/' + dealId);
    await shotPage(page, 'deal-detail', 'Deal page — stage, exit criteria, Move forward, packet, technical queries', {
      route: '/crm/deals/' + dealId,
      fullPage: false,
    });
    const criteria = page.locator('#criteriaBlock');
    if (await criteria.count()) {
      await shotPage(page, 'deal-criteria', 'Deal exit criteria and stage control (this stage only)', {
        locator: '.col-12.col-lg-7, #criteriaBlock',
        route: '/crm/deals/' + dealId,
      });
    }
    const handoff = page.locator('#dealHandoffRoot');
    if (await handoff.count()) {
      await shotPage(page, 'deal-handoff', 'Sales → Dispatch packet block on the deal', {
        locator: '#dealHandoffRoot',
        route: '/crm/deals/' + dealId,
      });
    }
  }

  await goto(page, '/crm/parties/new');
  await shotPage(page, 'party-new', 'Add new company — required master data plus profile tabs', {
    route: '/crm/parties/new',
    fullPage: false,
  });

  const partiesPayload = await apiJson(page, '/api/parties');
  const parties = partiesPayload.data || [];
  const partyId = await firstId(parties);
  if (partyId) {
    await goto(page, '/crm/parties/' + partyId);
    await shotPage(page, 'party-hero', 'Company CRM profile — header actions and glance pills', {
      locator: '.crm-profile-hero, .page-header',
      route: '/crm/parties/' + partyId,
    });
    await shotPage(page, 'party-detail', 'Company CRM profile — full account page', {
      route: '/crm/parties/' + partyId,
      fullPage: false,
    });
    for (const [id, sel, cap] of [
      ['party-contacts', '#contactEditor, .crm-section-card:has(#contactEditor)', 'Contacts on the company profile'],
      ['party-visits', '#visitsList', 'Visits section on the company profile'],
      ['party-samples', '#samplesList', 'Samples & trials on the company profile'],
      ['party-receivables', '.crm-receivable-summary, #receivablesEntries', 'Receivables & credit (as-of banner, not live)'],
    ]) {
      const loc = page.locator(sel).first();
      if (await loc.count()) {
        try {
          await loc.scrollIntoViewIfNeeded();
          await page.waitForTimeout(200);
          await shotPage(page, id, cap, { locator: sel, route: '/crm/parties/' + partyId });
        } catch {
          /* section may still be loading */
        }
      }
    }

    await goto(page, '/crm/parties/' + partyId + '/briefing');
    await shotPage(page, 'briefing', 'Account briefing — read-before-you-walk-in pack', {
      route: '/crm/parties/' + partyId + '/briefing',
      fullPage: false,
    });
  }

  await goto(page, '/crm/technical-queue');
  await shotPage(page, 'technical-queue', 'Technical queue — team queues, overdue first', {
    route: '/crm/technical-queue',
    fullPage: false,
  });

  await goto(page, '/crm/visits/new');
  await shotPage(page, 'visit-log', 'Log visit — customer, person met, purpose, next touchpoint', {
    route: '/crm/visits/new',
    fullPage: false,
  });

  await goto(page, '/crm/visits/overdue');
  await shotPage(page, 'visits-overdue', 'Overdue follow-ups — next touchpoint has passed', {
    route: '/crm/visits/overdue',
    fullPage: false,
  });

  await goto(page, '/crm/dormancy');
  await shotPage(page, 'dormancy', 'Dormant accounts — nightly from orders; a visit does not clear this', {
    route: '/crm/dormancy',
    fullPage: false,
  });

  await goto(page, '/crm/forecasts');
  await shotPage(page, 'forecast', 'Monthly forecast — grade ranges pre-filled from recent dispatches', {
    route: '/crm/forecasts',
    fullPage: false,
  });

  await goto(page, '/crm/pipeline');
  await shotPage(page, 'pipeline', 'Pipeline — nightly snapshot, not live aggregates', {
    route: '/crm/pipeline',
    fullPage: false,
  });

  await goto(page, '/crm/escalations');
  await shotPage(page, 'escalations', 'Escalation inbox — frozen context at trigger time', {
    route: '/crm/escalations',
    fullPage: false,
  });

  await goto(page, '/data-feeds');
  await shotPage(page, 'data-feeds', 'Data feeds dashboard — as-of, last run, promote state', {
    route: '/data-feeds',
    fullPage: false,
  });

  await goto(page, '/data-feeds/upload');
  await shotPage(page, 'data-feeds-upload', 'Upload a daily ledger or dispatch file (validate, then promote)', {
    route: '/data-feeds/upload',
    fullPage: false,
  });

  await goto(page, '/data-feeds/unmatched');
  await shotPage(page, 'data-feeds-unmatched', 'Unmatched parties — alias names; do not create duplicates', {
    route: '/data-feeds/unmatched',
    fullPage: false,
  });

  await goto(page, '/orders/new');
  await shotPage(page, 'new-order', 'Create New Order — repeat-order path; credit gate is the only gate', {
    route: '/orders/new',
    fullPage: false,
  });
  const creditCard = page.locator('.new-order-section', { hasText: 'Credit gate' });
  if (await creditCard.count()) {
    await creditCard.first().scrollIntoViewIfNeeded();
    await shotPage(page, 'new-order-credit', 'New Order — credit gate, estimated value, optional deal link, over-limit reason', {
      locator: '.new-order-section:has(#proposedOrderValue), .new-order-section:has-text("Credit gate")',
      route: '/orders/new',
    });
  }

  await goto(page, '/orders');
  await shotPage(page, 'orders-list', 'Orders list — filters, status, New Order', {
    route: '/orders',
    fullPage: false,
  });

  const ordersPayload = await apiJson(page, '/api/orders?limit=1');
  const orderRows = ordersPayload.data || ordersPayload.orders || [];
  const orderId = await firstId(Array.isArray(orderRows) ? orderRows : []);
  if (orderId) {
    await goto(page, '/orders/' + orderId);
    await shotPage(page, 'order-detail', 'Order detail — credit badge and dispatch', {
      route: '/orders/' + orderId,
      fullPage: false,
    });
  }

  await goto(page, '/admin/credit-approvals');
  await shotPage(page, 'credit-approvals', 'Director credit gate — Tier 3 decide now, Tier 2 batch queue', {
    route: '/admin/credit-approvals',
    fullPage: false,
  });

  await goto(page, '/dispatch');
  await shotPage(page, 'dispatch-dashboard', 'Dispatch dashboard — pending orders, urgent first', {
    route: '/dispatch',
    fullPage: false,
  });

  await goto(page, '/dispatch/handoffs');
  await shotPage(page, 'handoffs', 'Handoff packets — Sales→Dispatch and Dispatch→Accounts; receiving teams do not re-type fields', {
    route: '/dispatch/handoffs',
    fullPage: false,
  });

  await goto(page, '/admin/parties');
  await shotPage(page, 'admin-parties', 'Admin → Parties — master list used by both CRM and orders', {
    route: '/admin/parties',
    fullPage: false,
  });

  await browser.close();

  const manifest = {
    capturedAt: new Date().toISOString(),
    baseUrl: BASE,
    viewport: VIEWPORT,
    deviceScaleFactor: 2,
    shots,
  };
  fs.writeFileSync(MANIFEST, JSON.stringify(manifest, null, 2));
  console.log('Wrote', shots.length, 'screenshots to', OUT);
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
