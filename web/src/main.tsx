import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { createBrowserRouter, RouterProvider } from 'react-router';
import './index.css';
import { createQueryClient, Providers } from './app/Providers';
import { reloadForNewVersion, routes } from './app/routes';
import { applyTheme, storedTheme } from './lib/theme';

applyTheme(storedTheme());
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => storedTheme() === 'system' && applyTheme('system'));

const router = createBrowserRouter(routes);

// A file preloaded for the next page is gone after a deploy: reload once onto the new version.
window.addEventListener('vite:preloadError', (e) => { if (reloadForNewVersion()) e.preventDefault(); });

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <Providers client={createQueryClient()}>
      <RouterProvider router={router} />
    </Providers>
  </StrictMode>,
);
