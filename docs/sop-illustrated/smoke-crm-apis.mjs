/**
 * Login to OMS and hit CRM JSON endpoints. Prints non-2xx bodies.
 */
import { chromium } from 'playwright';

const BASE = (process.env.SOP_BASE_URL || 'https://oms.jldminerals.com').replace(/\/$/, '');
const EMAIL = process.env.SOP_CAPTURE_EMAIL || 'admin@jldminerals.com';
const PASSWORD = process.env.SOP_CAPTURE_PASSWORD || 'Jld@Passw0rd!';

const ROUTES = [
  '/api/crm/summary',
  '/api/crm/stages',
  '/api/crm/funnel',
  '/api/crm/users/options',
  '/api/crm/deals',
  '/api/crm/deals/summary',
  '/api/crm/deals/reason-codes',
  '/api/crm/activities',
  '/api/crm/tasks',
  '/api/crm/samples',
  '/api/crm/technical-flags',
  '/api/crm/technical-flags/queues',
  '/api/crm/technical-flags/stats',
  '/api/crm/visits/overdue',
  '/api/crm/dormancy',
  '/api/crm/escalations',
  '/api/crm/forecasts/meta',
  '/api/crm/forecasts/worksheet',
  '/api/crm/forecasts/actuals',
  '/api/crm/handoffs',
  '/api/crm/handoffs/meta',
  '/api/crm/pipeline',
  '/api/crm/account-context/meta',
  '/api/crm/account-search?q=ab',
  '/api/crm/receivables/aging',
  '/api/data-feeds',
  '/api/data-feeds/as-of?feed_key=ledger&group=1',
  '/api/parties',
  '/api/credit/overrides?open_only=1',
];

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext();
const page = await context.newPage();

await page.goto(BASE + '/login', { waitUntil: 'domcontentloaded' });
await page.fill('#email', EMAIL);
await page.fill('#password', PASSWORD);
await page.click('#loginBtn');
await page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 20000 });

const parties = await page.evaluate(async () => {
  const r = await fetch('/api/parties', { credentials: 'same-origin' });
  const j = await r.json();
  return { status: r.status, first: (j.data || [])[0] };
});
const partyId = parties.first?.id;
const extra = [];
if (partyId) {
  extra.push(
    `/api/crm/parties/${partyId}/contacts`,
    `/api/crm/parties/${partyId}/account-context`,
    `/api/crm/parties/${partyId}/visits`,
    `/api/crm/parties/${partyId}/receivables`,
    `/api/crm/parties/${partyId}/briefing`
  );
}

const failures = [];
for (const route of ROUTES.concat(extra)) {
  const result = await page.evaluate(async (url) => {
    const r = await fetch(url, { credentials: 'same-origin' });
    const text = await r.text();
    let body = text;
    try {
      const j = JSON.parse(text);
      body = j.error || j.message || (j.success === false ? JSON.stringify(j) : '');
    } catch {
      body = text.slice(0, 400);
    }
    return { status: r.status, body: String(body || '').slice(0, 500) };
  }, route);
  const mark = result.status >= 400 ? 'FAIL' : 'ok';
  if (result.status >= 400) {
    failures.push({ route, ...result });
    console.log(mark, result.status, route, result.body.replace(/\s+/g, ' ').slice(0, 220));
  } else {
    console.log(mark, result.status, route);
  }
}

console.log('\nFailures:', failures.length);
await browser.close();
process.exit(failures.length ? 1 : 0);
