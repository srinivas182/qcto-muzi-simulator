import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

const at = (p: string) => resolve(process.cwd(), '..', p); // vitest runs in web/
const csp = JSON.parse(readFileSync(at('web/csp.json'), 'utf8')) as { app: string; worker: string; permissions: string };
const caddy = readFileSync(at('deploy/Caddyfile'), 'utf8');

describe('SEC-3 content security policy', () => {
  it('production sends the same policy as web/csp.json', () => {
    expect(caddy).toContain(`Content-Security-Policy "${csp.app}"`);
    expect(caddy).toContain(`Content-Security-Policy "${csp.worker}"`);
    expect(caddy).toContain(`Permissions-Policy "${csp.permissions}"`);
  });

  it('forbids inline scripts and eval in the app; only the code-runner workers may evaluate code', () => {
    const script = /script-src ([^;]+)/.exec(csp.app)?.[1] ?? '';
    expect(script).not.toMatch(/'unsafe-inline'|'unsafe-eval'|\*|https:/);
    expect(csp.app).toContain("object-src 'none'");
    expect(csp.app).toContain("frame-ancestors 'self'");
    expect(csp.worker).toContain("'unsafe-eval'");
  });

  it('index.html runs only inline scripts the policy names by hash (no other inline script can run)', () => {
    const html = readFileSync(at('web/index.html'), 'utf8');
    const inline = [...html.matchAll(/<script(?![^>]*\bsrc=)[^>]*>([\s\S]*?)<\/script>/g)].map((m) => m[1] ?? '');
    expect(inline).toHaveLength(1); // the dark-mode starter (SEC-7: inline, so it costs no extra request)
    const script = /script-src ([^;]+)/.exec(csp.app)?.[1] ?? '';
    for (const code of inline) expect(script).toContain(`'sha256-${createHash('sha256').update(code).digest('base64')}'`);
  });
});
