import { readFileSync, statSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import type { Plugin } from 'vite';

/**
 * P2b-1: Pyodide (Python in WebAssembly) is served from our own server under /pyodide/<version>/, never a
 * third-party CDN. Only the files a Python job needs are copied; nothing here is in the app shell.
 */
export const PYODIDE_FILES = ['pyodide.mjs', 'pyodide.asm.mjs', 'pyodide.asm.wasm', 'python_stdlib.zip', 'pyodide-lock.json'] as const;

export function pyodideAssets(): Plugin {
  const dir = dirname(createRequire(import.meta.url).resolve('pyodide/package.json'));
  const version = (JSON.parse(readFileSync(join(dir, 'package.json'), 'utf8')) as { version: string }).version;
  const base = `/pyodide/${version}/`;
  const types: Record<string, string> = { mjs: 'text/javascript', wasm: 'application/wasm', zip: 'application/zip', json: 'application/json' };
  return {
    name: 'simuwork-pyodide-assets',
    configureServer(server) {
      server.middlewares.use((req, res, next) => {
        const path = (req.url ?? '').split('?')[0]!;
        const file = path.startsWith(base) ? path.slice(base.length) : '';
        if (!(PYODIDE_FILES as readonly string[]).includes(file)) return next();
        res.setHeader('Content-Type', types[file.split('.').pop()!] ?? 'application/octet-stream');
        res.setHeader('Content-Length', String(statSync(join(dir, file)).size));
        res.end(readFileSync(join(dir, file)));
      });
    },
    generateBundle() {
      for (const file of PYODIDE_FILES) this.emitFile({ type: 'asset', fileName: `pyodide/${version}/${file}`, source: readFileSync(join(dir, file)) });
    },
  };
}
