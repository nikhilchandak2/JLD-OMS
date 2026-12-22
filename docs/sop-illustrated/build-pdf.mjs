/**
 * Build an A4 PDF of the SOP with only screenshots that were actually captured.
 * Layout rules: one content column, figures never split from captions, images scale to the
 * printable width and a max height so they cannot overflow the page.
 */
import { chromium } from 'playwright';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';
import { marked } from 'marked';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, '..', '..');
const SOP_MD = path.join(ROOT, 'docs', 'SOP_CRM_AND_ORDER_PROCESSING.md');
const MANIFEST = path.join(__dirname, '.manifest.json');
const PRINT_HTML = path.join(__dirname, 'print.html');
const PDF_OUT = path.join(ROOT, 'docs', 'SOP_CRM_AND_ORDER_PROCESSING.pdf');
const SHOT_DIR = path.join(__dirname, 'screenshots');

/** Insert figures immediately after these headings (must match SOP heading text). */
const INJECT = {
  '1.1 Login': ['login'],
  '1.2 Trading companies': ['company-switcher'],
  '1.3 Main menus': ['crm-menu', 'orders-menu', 'after-login-header'],
  '4.1 Find or add a company': ['party-new', 'admin-parties'],
  '4.2 Company CRM profile (/crm/parties/{id})': [
    'party-hero',
    'party-detail',
    'party-contacts',
    'party-visits',
    'party-samples',
    'party-receivables',
  ],
  '4.3 Account briefing (/crm/parties/{id}/briefing)': ['briefing'],
  '5. CRM Dashboard (/crm)': ['crm-dashboard'],
  '6. New enquiry (Stage 1 capture)': ['new-enquiry'],
  '7.1 Deals list': ['deals-list'],
  '7.2 Deal page layout': ['deal-detail', 'deal-criteria'],
  '7.4 Stage-by-stage (default criteria)': ['deal-criteria'],
  '8.2 Work the queue (/crm/technical-queue)': ['technical-queue'],
  '9. Repeat orders and the credit gate': ['new-order'],
  '9.2 Fill the order (every field)': ['new-order-credit'],
  '9.4 Orders list (/orders)': ['orders-list'],
  '9.5 Director: credit approvals (/admin/credit-approvals)': ['credit-approvals'],
  '10. After Stage 6': ['deal-detail'],
  '11.1 Queue': ['dispatch-dashboard'],
  '11.3 Record a dispatch (order detail)': ['order-detail'],
  '13.1 Morning (or catch-up) upload': ['data-feeds', 'data-feeds-upload'],
  '13.2 Unmatched parties': ['data-feeds-unmatched'],
  '14.1 Log a sales visit (from the car)': ['visit-log'],
  '14.2 Overdue follow-ups (/crm/visits/overdue)': ['visits-overdue'],
  '15.1 Dormant accounts (/crm/dormancy)': ['dormancy'],
  '15.2 Escalation inbox (/crm/escalations) — admin / crm': ['escalations'],
  '15.3 Monthly forecast (/crm/forecasts)': ['forecast'],
  '15.4 Pipeline (/crm/pipeline)': ['pipeline'],
};

function escapeHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function figureHtml(shot, used) {
  used.add(shot.id);
  const src = path.join(SHOT_DIR, shot.file).replace(/\\/g, '/');
  const cls = shot.fullPage ? 'figure-full' : 'figure-panel';
  return (
    `<figure class="${cls}">` +
    `<img src="file:///${src}" alt="${escapeHtml(shot.caption)}" />` +
    `<figcaption><span class="fig-label">Screen</span> ${escapeHtml(shot.caption)}` +
    ` <span class="fig-route">${escapeHtml(shot.route)}</span></figcaption>` +
    `</figure>`
  );
}

function injectFigures(html, byId, used) {
  const injectedForHeading = new Set();
  return html.replace(/<(h[23])([^>]*)>([\s\S]*?)<\/\1>/g, (full, tag, _attrs, inner) => {
    const text = inner.replace(/<[^>]+>/g, '').trim();
    const ids = INJECT[text];
    if (!ids) return full;
    const key = text;
    if (injectedForHeading.has(key)) return full;
    injectedForHeading.add(key);
    const blocks = ids
      .map((id) => byId.get(id))
      .filter(Boolean)
      .map((shot) => figureHtml(shot, used));
    let extra = '';
    if (key === '7.2 Deal page layout' && !byId.has('deal-detail')) {
      extra =
        '<p class="note">No open deal existed on the live system at capture time, so the individual deal page is not pictured. Open any deal from the list in §7.1 — stage controls, criteria, and technical queries are on that page.</p>';
    }
    if (!blocks.length && !extra) return full;
    return full + '\n' + extra + blocks.join('\n');
  });
}

function unusedAppendix(shots, used) {
  const leftover = shots.filter((s) => !used.has(s.id));
  if (!leftover.length) return '';
  return (
    '<h2>Appendix — additional captured screens</h2>' +
    '<p class="note">These screens were captured from the live app and are not duplicated above.</p>' +
    leftover.map((s) => figureHtml(s, used)).join('\n')
  );
}

function buildHtml(mdHtml, manifest) {
  const captured = new Date(manifest.capturedAt).toISOString().replace('T', ' ').slice(0, 16) + ' UTC';
  return `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>SOP: CRM and Order Processing</title>
<style>
  * { box-sizing: border-box; }
  html, body {
    margin: 0;
    padding: 0;
    color: #1b1730;
    background: #fff;
    font-family: "Segoe UI", Calibri, "Liberation Sans", Arial, sans-serif;
    font-size: 10.25pt;
    line-height: 1.42;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .page {
    max-width: 180mm;
    margin: 0 auto;
  }
  h1 {
    font-size: 18pt;
    color: #2b235e;
    margin: 0 0 8pt;
    line-height: 1.2;
    page-break-after: avoid;
  }
  h2 {
    font-size: 13.5pt;
    color: #2b235e;
    margin: 16pt 0 8pt;
    padding-top: 4pt;
    border-top: 1.5pt solid #2b235e;
    page-break-before: always;
    page-break-after: avoid;
    break-after: avoid;
  }
  h2.cover-h { page-break-before: avoid; border-top: 0; }
  h3 {
    font-size: 11.5pt;
    color: #3d3478;
    margin: 12pt 0 6pt;
    page-break-after: avoid;
    break-after: avoid;
  }
  h4 {
    font-size: 10.5pt;
    margin: 10pt 0 4pt;
    page-break-after: avoid;
  }
  p, li { orphans: 3; widows: 3; }
  p { margin: 0 0 7pt; }
  ul, ol { margin: 0 0 8pt; padding-left: 18pt; }
  li { margin: 0 0 3pt; }
  strong { font-weight: 650; }
  a { color: #2b235e; text-decoration: none; }
  code, pre {
    font-family: Consolas, "Courier New", monospace;
    font-size: 8.75pt;
  }
  pre {
    background: #f6f5fb;
    border: 0.4pt solid #d9d6ea;
    border-radius: 3pt;
    padding: 8pt 10pt;
    white-space: pre-wrap;
    word-break: break-word;
    page-break-inside: avoid;
  }
  table {
    width: 100%;
    border-collapse: collapse;
    margin: 6pt 0 10pt;
    font-size: 9pt;
    page-break-inside: avoid;
    break-inside: avoid;
  }
  th, td {
    border: 0.4pt solid #cfcadf;
    padding: 4pt 6pt;
    text-align: left;
    vertical-align: top;
    word-wrap: break-word;
    overflow-wrap: anywhere;
  }
  th {
    background: #2b235e;
    color: #fff;
    font-weight: 600;
  }
  tr:nth-child(even) td { background: #f8f7fc; }
  hr { border: 0; border-top: 0.4pt solid #ddd; margin: 12pt 0; }
  blockquote {
    margin: 8pt 0;
    padding: 6pt 10pt;
    border-left: 3pt solid #2b235e;
    background: #f7f6fb;
    page-break-inside: avoid;
  }
  .meta {
    color: #5b5678;
    font-size: 9.25pt;
    margin-bottom: 10pt;
  }
  .banner {
    background: #fff6d8;
    border: 0.6pt solid #e0c56a;
    color: #5a4708;
    padding: 8pt 10pt;
    margin: 0 0 12pt;
    font-size: 9.25pt;
    page-break-inside: avoid;
  }
  .note { color: #5b5678; font-size: 9.25pt; }
  figure {
    margin: 8pt 0 12pt;
    page-break-inside: avoid;
    break-inside: avoid;
  }
  figure img {
    display: block;
    width: 100%;
    height: auto;
    max-height: 158mm;
    object-fit: contain;
    object-position: top center;
    border: 0.5pt solid #c9c4de;
    background: #f4f3f9;
  }
  figcaption {
    margin: 4pt 0 0;
    font-size: 8.25pt;
    color: #4a4568;
    line-height: 1.3;
    page-break-before: avoid;
  }
  .fig-label {
    display: inline-block;
    background: #2b235e;
    color: #fff;
    font-size: 7.5pt;
    letter-spacing: 0.04em;
    padding: 1pt 5pt;
    margin-right: 6pt;
    border-radius: 2pt;
    vertical-align: 1pt;
  }
  .fig-route {
    color: #7a7594;
    font-family: Consolas, "Courier New", monospace;
    font-size: 8pt;
  }
  .cover-rule {
    height: 4pt;
    background: #2b235e;
    margin: 0 0 12pt;
  }
  @media print {
    .page { max-width: none; }
  }
</style>
</head>
<body>
<div class="page">
  <div class="cover-rule"></div>
  <p class="meta">
    JLD Minerals — Operations Management System<br>
    Illustrated SOP captured from <strong>${escapeHtml(manifest.baseUrl)}</strong>
    on ${escapeHtml(captured)} at ${manifest.viewport.width}×${manifest.viewport.height} (2×).
    Screenshots are the live screens at capture time — not mockups.
  </p>
  <div class="banner">
    Outstanding, headroom, and feed-derived dispatch figures are <strong>never live</strong>.
    Read the as-of banner on every money screen. Repeat orders stay off the 7-stage deal pipeline.
  </div>
  ${mdHtml}
</div>
</body>
</html>`;
}

async function main() {
  if (!fs.existsSync(MANIFEST)) {
    throw new Error('Run capture.mjs first (missing .manifest.json).');
  }
  const manifest = JSON.parse(fs.readFileSync(MANIFEST, 'utf8'));
  const byId = new Map(manifest.shots.map((s) => [s.id, s]));
  const used = new Set();

  marked.setOptions({ gfm: true, breaks: false });
  let md = fs.readFileSync(SOP_MD, 'utf8');
  let body = marked.parse(md);
  body = injectFigures(body, byId, used);
  body = body.replace(
    /<h2([^>]*)>0\. Golden rules/,
    '<h2 class="cover-h"$1>0. Golden rules'
  );
  body += unusedAppendix(manifest.shots, used);

  const headingTexts = [...body.matchAll(/<h[23][^>]*>([\s\S]*?)<\/h[23]>/g)].map((m) =>
    m[1].replace(/<[^>]+>/g, '').trim()
  );
  const unmatched = Object.keys(INJECT).filter((k) => !headingTexts.includes(k));
  if (unmatched.length) {
    console.warn('INJECT keys not found in HTML:');
    unmatched.forEach((k) => console.warn('  [' + k + ']'));
    console.warn('Nearby headings:');
    headingTexts.filter((t) => /^\d/.test(t)).slice(0, 40).forEach((t) => console.warn('  ', t));
  } else {
    console.log('All', Object.keys(INJECT).length, 'screenshot injection headings matched.');
  }

  const html = buildHtml(body, manifest);
  fs.writeFileSync(PRINT_HTML, html);

  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.goto('file:///' + PRINT_HTML.replace(/\\/g, '/'), { waitUntil: 'load' });
  await page.emulateMedia({ media: 'print' });
  const broken = await page.evaluate(() =>
    [...document.images]
      .filter((img) => !img.complete || img.naturalWidth === 0)
      .map((img) => img.getAttribute('src'))
  );
  if (broken.length) {
    throw new Error('Broken images in print HTML:\n' + broken.join('\n'));
  }
  console.log('Embedded images:', await page.evaluate(() => document.images.length));
  await page.pdf({
    path: PDF_OUT,
    format: 'A4',
    printBackground: true,
    preferCSSPageSize: false,
    displayHeaderFooter: true,
    headerTemplate: `
      <div style="width:100%;font-size:8px;color:#6b6680;padding:0 14mm;
                  font-family:Segoe UI,Arial,sans-serif;display:flex;justify-content:space-between;">
        <span>JLD Minerals — SOP: CRM and Order Processing</span>
        <span>Confidential — internal use</span>
      </div>`,
    footerTemplate: `
      <div style="width:100%;font-size:8px;color:#6b6680;padding:0 14mm;
                  font-family:Segoe UI,Arial,sans-serif;display:flex;justify-content:space-between;">
        <span>Screens match the live app at capture. Do not follow a screenshot that disagrees with on-screen criteria.</span>
        <span>Page <span class="pageNumber"></span> of <span class="totalPages"></span></span>
      </div>`,
    margin: { top: '16mm', bottom: '16mm', left: '14mm', right: '14mm' },
  });
  await browser.close();
  console.log('PDF written to', PDF_OUT);
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
