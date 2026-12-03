// Photographs scenes for a visual check: node scripts/shots.mjs <scene> [quality] [stateJSON] [out.png]
// Needs `npx vite` running (port 5199, or SHOTS_PORT).
import { chromium } from '../../e2e/node_modules/playwright/index.mjs';
const [scene = 'phone-bench', quality = 'standard', state = '{}', out = `/tmp/${scene}-${quality}.png`] = process.argv.slice(2);
const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome', args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'] });
const page = await browser.newPage({ viewport: { width: 900, height: 600 } });
page.on('console', (m) => m.type() === 'error' && console.error(m.text()));
await page.goto(`http://localhost:${process.env.SHOTS_PORT || 5199}/dev/scene.html?scene=${scene}&quality=${quality}&state=${encodeURIComponent(state)}`);
await page.waitForFunction(() => window.shotReady === true, null, { timeout: 60000 });
await page.waitForTimeout(300);
await page.screenshot({ path: out });
await browser.close();
console.log(out);
