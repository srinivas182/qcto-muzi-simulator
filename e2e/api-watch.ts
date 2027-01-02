import { appendFileSync, mkdirSync } from 'node:fs';
import type { Page } from '@playwright/test';

/**
 * Story runs (2 Jan 2027): a page that "keeps loading" on the live server is usually an API call that failed or was
 * slow. Every such call is written to story-shots/api-issues.txt (kept with the screenshots), so a failing step shows
 * which call it was. Only the method, path, status and time are written: no bodies, no tokens.
 */
export function watchApi(page: Page, slowMs = 4000): void {
  const started = new Map<object, number>();
  page.on('request', (r) => { if (r.url().includes('/api/v1/')) started.set(r, Date.now()); });
  const note = (line: string) => {
    try { mkdirSync('story-shots', { recursive: true }); appendFileSync('story-shots/api-issues.txt', `${new Date().toISOString()} ${line}\n`); } catch { /* never fails the run */ }
  };
  page.on('requestfinished', async (r) => {
    const t0 = started.get(r); if (t0 === undefined) return; started.delete(r);
    const res = await r.response().catch(() => null);
    const ms = Date.now() - t0; const status = res?.status() ?? 0;
    if (status >= 500 || ms > slowMs) note(`${status} ${r.method()} ${new URL(r.url()).pathname} ${ms}ms`);
  });
  page.on('requestfailed', (r) => {
    const t0 = started.get(r); if (t0 === undefined) return; started.delete(r);
    note(`FAILED ${r.method()} ${new URL(r.url()).pathname} ${Date.now() - t0}ms ${r.failure()?.errorText ?? ''}`);
  });
}
