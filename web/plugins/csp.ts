import { readFileSync } from 'node:fs';
import type { Plugin } from 'vite';

/**
 * SEC-3: `vite preview` sends the same content security policy as production (deploy/Caddyfile), so the end-to-end
 * and preview checks catch anything the policy would block.
 */
export function cspPreview(): Plugin {
  const csp = JSON.parse(readFileSync(new URL('../csp.json', import.meta.url), 'utf8')) as { app: string; worker: string; permissions: string };
  return {
    name: 'simuwork-csp-preview',
    configurePreviewServer(server) {
      server.middlewares.use((req, res, next) => {
        const path = (req.url ?? '/').split('?')[0] ?? '/';
        if (/^\/assets\/(codeWorker|pyWorker)-[A-Za-z0-9_-]+\.js$/.test(path)) res.setHeader('Content-Security-Policy', csp.worker);
        else if (!/^\/(assets|pyodide|embed|scenes)\//.test(path)) {
          res.setHeader('Content-Security-Policy', csp.app);
          res.setHeader('Permissions-Policy', csp.permissions);
        }
        next();
      });
    },
  };
}
