// Draws the synthetic receipts in samples/. Every business is invented.
// Usage: node tools/generate-samples.mjs   (needs Google Chrome)
import { execFileSync } from 'node:child_process';
import { mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve, dirname } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const out = resolve(dirname(fileURLToPath(import.meta.url)), '../samples');
const tmp = mkdtempSync(join(tmpdir(), 'receipts-'));
const receipts = {
  'fuel-tzs': { h: 820, name: 'KILIMA FUEL STATION', sub: ['Plot 12 Sample Road, Arusha', 'TIN: 000-000-000'], meta: ['Receipt No: KF-20418', 'Date: 03/12/2026 14:22'],
    rows: [['Unleaded petrol 30.5L', '97,600.00']], totals: [['Subtotal', '82,711.86'], ['VAT 18%', '14,888.14'], ['TOTAL TZS', '97,600.00']], foot: 'Paid by card' },
  'restaurant-eur': { h: 920, name: 'Trattoria Esempio', sub: ['Via Campione 5, Milano'], meta: ['Invoice No: 2026-0871', 'Date: 2 Dec 2026'],
    rows: [['Risotto ai funghi', '16.50'], ['Grilled sea bass', '22.00'], ['Sparkling water', '4.50']], totals: [['Subtotal', '39.09'], ['VAT 10%', '3.91'], ['TOTAL EUR', '43.00']], foot: 'Grazie!' },
  'hotel-usd': { h: 920, name: 'Lakeshore Sample Hotel', sub: ['100 Shore Drive, Sampleville'], meta: ['Invoice #: LS-77120', 'Date: December 4, 2026'],
    rows: [['Standard room 2 nights', '240.00'], ['Breakfast buffet', '30.00']], totals: [['Subtotal', '270.00'], ['Sales tax', '21.60'], ['Amount due', '$291.60']], foot: 'All amounts in USD' },
  'stationery-usd': { h: 900, skew: true, name: 'Paper and Pen Company', sub: ['9 Example Street'], meta: ['Receipt No: 55310', 'Date: 2026-12-05'],
    rows: [['Copy paper A4 box', '34.90'], ['Gel pens pack', '12.60']], totals: [['Subtotal', '47.50'], ['Tax', '3.80'], ['TOTAL USD', '51.30']], foot: 'Thank you' },
};
for (const [file, r] of Object.entries(receipts)) {
  const rows = (list, cls = '') => list.map(([a, b]) => `<tr class="${cls}"><td>${a}</td><td>${b}</td></tr>`).join('');
  writeFileSync(join(tmp, `${file}.html`), `<!doctype html><meta charset="utf-8"><style>
    body { margin: 0; background: ${r.skew ? '#b9b2a6' : '#fff'}; font: 24px 'DejaVu Sans Mono', monospace; color: #1a1a1a }
    .r { width: 620px; margin: 30px auto; padding: 40px; box-sizing: border-box; ${r.skew ? 'background: linear-gradient(160deg, #fbfaf7, #d9d5cd); transform: rotate(-2deg); color: #444' : ''} }
    h1 { font-size: 34px; text-align: center; margin: 0 0 8px } p { margin: 6px 0; text-align: center } .m { text-align: left; margin-top: 12px }
    table { width: 100%; margin-top: 24px; border-collapse: collapse } td { padding: 7px 0 } td + td { text-align: right } .t:last-child td { font-weight: 700; font-size: 28px }
    .s { font-size: 18px; margin-top: 36px; color: #666 }
  </style><div class="r"><h1>${r.name}</h1>${r.sub.map((s) => `<p>${s}</p>`).join('')}${r.meta.map((s) => `<p class="m">${s}</p>`).join('')}
  <table>${rows(r.rows)}</table><table>${rows(r.totals, 't')}</table><p class="s">${r.foot}</p></div>`);
  execFileSync(process.env.CHROME ?? 'google-chrome', ['--headless=new', '--hide-scrollbars', '--force-device-scale-factor=1.5', `--user-data-dir=${join(tmp, 'p')}`, `--window-size=700,${r.h}`,
    `--screenshot=${join(out, `${file}.png`)}`, pathToFileURL(join(tmp, `${file}.html`)).href], { stdio: 'ignore' });
}
rmSync(tmp, { recursive: true, force: true });
