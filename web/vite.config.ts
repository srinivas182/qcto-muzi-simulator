/// <reference types="vitest/config" />
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import { localeParts } from './plugins/localeParts.ts';
import { pyodideAssets } from './plugins/pyodideAssets.ts';
import { cspPreview } from './plugins/csp.ts';

// https://vite.dev/config/
export default defineConfig({
  plugins: [react(), tailwindcss(), localeParts(), pyodideAssets(), cspPreview()],
  server: {
    port: 5173,
    // Keep the Host header so the API can tell which academy is asking (ubuntu.localhost, admin.localhost).
    proxy: {
      '/api': { target: 'http://127.0.0.1:8000', changeOrigin: false },
      // Sprint 10: providers' public websites are rendered by the API server.
      '^/($|\\?|programmes/|openings|employers|about|centres/|apply|terms$|privacy$|sitemap\\.xml|robots\\.txt|demo$|training-providers|quality-bodies|learners$|pricing|site-visit-check|your-numbers|guides|ask$)': { target: 'http://127.0.0.1:8000', changeOrigin: false },
      '/storage': { target: 'http://127.0.0.1:8000', changeOrigin: false },
      // WT-1: the academy websites' fonts and default photos are served from the API's public folder.
      '^/(site-(fonts|defaults)|platform-files)/': { target: 'http://127.0.0.1:8000', changeOrigin: false },
    },
    allowedHosts: ['.localhost', '.simuwork.test'],
  },
  build: {
    target: 'es2022',
    sourcemap: false,
    // Keep the first load small: vendor code in its own long-cached chunk.
    rollupOptions: {
      output: {
        manualChunks(id: string) {
          if (/node_modules\/(react|react-dom|react-router|scheduler)\//.test(id)) return 'react';
          if (id.includes('node_modules/@tanstack/')) return 'query';
          // The 3D engine: only downloaded when a simulator opens (own budget, 150 KB gzip).
          if (id.includes('node_modules/three/') && !id.includes('/examples/')) return 'three'; // model loaders load only for the Detailed look
          // OB-3: the map, only downloaded when an academy admin edits a centre's location (own budget, 50 KB gzip).
          if (id.includes('node_modules/leaflet/')) return 'leaflet';
          // P2a: the code editor, only downloaded when a coding job opens (own budget, 110 KB gzip).
          // P2c: each language's highlighting mode is its own small file, loaded with the first job in that language.
          if (id.includes('node_modules/@codemirror/legacy-modes/')) return undefined;
          if (/node_modules\/(@codemirror|@lezer|style-mod|w3c-keyname|crelt)\//.test(id)) return 'editor';
          if (id.startsWith('\0virtual:locale/')) return `lang-${id.split('/').slice(1).join('-')}`;
          return undefined;
        },
      },
    },
  },
  test: {
    environment: 'jsdom',
    globals: true,
    setupFiles: ['./src/test/setup.ts'],
  },
});
