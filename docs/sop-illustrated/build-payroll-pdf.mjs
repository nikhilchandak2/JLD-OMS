/**
 * A4 PDF of docs/SOP_PAYROLL.md (no screenshots).
 */
import { chromium } from 'playwright';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';
import { marked } from 'marked';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, '..', '..');
const SOP_MD = path.join(ROOT, 'docs', 'SOP_PAYROLL.md');
const PRINT_HTML = path.join(__dirname, 'print-payroll.html');
const PDF_OUT = path.join(ROOT, 'docs', 'SOP_PAYROLL.pdf');

function escapeHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function buildHtml(mdHtml) {
  const generated = new Date().toISOString().replace('T', ' ').slice(0, 16) + ' UTC';
  return `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>SOP: Payroll</title>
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
  .page { max-width: 180mm; margin: 0 auto; }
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
  th { background: #2b235e; color: #fff; font-weight: 600; }
  tr:nth-child(even) td { background: #f8f7fc; }
  hr { border: 0; border-top: 0.4pt solid #ddd; margin: 12pt 0; }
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
  .cover-rule { height: 4pt; background: #2b235e; margin: 0 0 12pt; }
  @media print { .page { max-width: none; } }
</style>
</head>
<body>
<div class="page">
  <div class="cover-rule"></div>
  <p class="meta">
    JLD Minerals — Operations Management System<br>
    Payroll SOP generated ${escapeHtml(generated)}. Text matches <strong>docs/SOP_PAYROLL.md</strong>.
  </p>
  <div class="banner">
    Switch the <strong>company</strong> in the header before you add staff or process a month.
    Proprietors and partners are not employees. Lock a run only after you have checked payslips.
    Rajasthan professional tax and LWF are ₹0.
  </div>
  ${mdHtml}
</div>
</body>
</html>`;
}

async function main() {
  if (!fs.existsSync(SOP_MD)) {
    throw new Error('Missing ' + SOP_MD);
  }
  marked.setOptions({ gfm: true, breaks: false });
  let body = marked.parse(fs.readFileSync(SOP_MD, 'utf8'));
  body = body.replace(
    /<h2([^>]*)>0\. Golden rules/,
    '<h2 class="cover-h"$1>0. Golden rules'
  );
  const html = buildHtml(body);
  fs.writeFileSync(PRINT_HTML, html);

  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.goto('file:///' + PRINT_HTML.replace(/\\/g, '/'), { waitUntil: 'load' });
  await page.emulateMedia({ media: 'print' });
  await page.pdf({
    path: PDF_OUT,
    format: 'A4',
    printBackground: true,
    displayHeaderFooter: true,
    headerTemplate: `
      <div style="width:100%;font-size:8px;color:#6b6680;padding:0 14mm;
                  font-family:Segoe UI,Arial,sans-serif;display:flex;justify-content:space-between;">
        <span>JLD Minerals — SOP: Payroll</span>
        <span>Confidential — internal use</span>
      </div>`,
    footerTemplate: `
      <div style="width:100%;font-size:8px;color:#6b6680;padding:0 14mm;
                  font-family:Segoe UI,Arial,sans-serif;display:flex;justify-content:space-between;">
        <span>Click-path for Accounts and Admin. Does not file PF/ESI challans.</span>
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
