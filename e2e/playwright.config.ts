import { defineConfig } from '@playwright/test';

// Sprint 7.4. HQ and the demo provider are separate hosts. E2E_SCHEME/E2E_PORT point at the stack under test:
// CI uses the production Docker stack over HTTPS; locally, the Vite dev server (http, port 5173).
const scheme = process.env.E2E_SCHEME ?? 'https';
const port = process.env.E2E_PORT ? `:${process.env.E2E_PORT}` : '';
export const hq = `${scheme}://admin.simuwork.test${port}`;
export const provider = `${scheme}://ubuntu.simuwork.test${port}`;

export default defineConfig({
  testDir: '.',
  timeout: 120_000,
  expect: { timeout: 15_000 },
  retries: 0,
  workers: 1, // the journeys share one demo academy: one at a time
  reporter: [['list']],
  use: {
    ignoreHTTPSErrors: true, // the CI stack uses Caddy's internal certificate authority
    viewport: { width: 1280, height: 860 },
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
    launchOptions: {
      args: ['--host-resolver-rules=MAP *.simuwork.test 127.0.0.1',
        // Locally over http: let the browser treat the test hosts as secure (camera, location, crypto.randomUUID).
        ...(scheme === 'http' ? [`--unsafely-treat-insecure-origin-as-secure=${scheme}://ubuntu.simuwork.test${port},${scheme}://admin.simuwork.test${port}`] : [])],
      ...(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {}),
    },
  },
});
