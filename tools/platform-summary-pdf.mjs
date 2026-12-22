// LP-1c: prints the quality bodies summary to api/public/platform-files/quality-bodies-summary.pdf.
// 1. WT_DUMP=/tmp/wtd php artisan test tests/Feature/Sites/PlatformToolsTest.php --filter=lp1c   (writes lp-summary-live.html)
// 2. node tools/platform-summary-pdf.mjs /tmp/wtd/lp-summary-live.html
import { chromium } from '../e2e/node_modules/playwright/index.mjs';
import fs from 'node:fs';
import path from 'node:path';

const [, , file = '/tmp/wtd/lp-summary-live.html'] = process.argv;
const pub = path.resolve(path.dirname(new URL(import.meta.url).pathname), '../api/public');
const html = fs.readFileSync(file, 'utf8').replaceAll('simuwork.test', 'julocodesimulators.com');
const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {});
const page = await browser.newPage();
await page.route('http://summary.local/**', (r) => {
  const u = new URL(r.request().url());
  if (u.pathname === '/') return r.fulfill({ body: html, contentType: 'text/html' });
  const fp = path.join(pub, u.pathname);
  return fs.existsSync(fp) ? r.fulfill({ body: fs.readFileSync(fp) }) : r.fulfill({ status: 404, body: '' });
});
await page.goto('http://summary.local/');
await page.waitForTimeout(800);
await page.emulateMedia({ media: 'print' });
await page.pdf({ path: path.join(pub, 'platform-files/quality-bodies-summary.pdf'), format: 'A4', printBackground: true,
  margin: { top: '16mm', bottom: '14mm', left: '16mm', right: '16mm' } });
await browser.close();
console.log('written');
