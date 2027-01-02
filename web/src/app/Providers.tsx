import { lazy, Suspense, useEffect, useState, type ReactNode } from 'react';
import { QueryClient, QueryClientProvider, useQuery } from '@tanstack/react-query';
import { ToastProvider } from '../components/ui';
import { api, ApiError, setConfirmer } from '../lib/api';
import { AREA } from '../lib/area';
import { I18nProvider, isLocale, storedLocale, useI18n } from '../lib/i18n';
import { usePublicTenant, useSession } from '../lib/session';
import { applyBranding } from '../lib/theme';

/**
 * Varad, 2 Jan 2027 ("keeps loading"): an answer the server gave on purpose (not found, not allowed, not valid) is
 * final, so it shows at once instead of after three slow retries. Network and server errors are tried twice more.
 */
export function retryQuery(count: number, error: unknown): boolean {
  if (error instanceof ApiError && error.status >= 400 && error.status < 500 && error.status !== 408 && error.status !== 429) return false;
  return count < 2;
}

export function createQueryClient() {
  return new QueryClient({ defaultOptions: { queries: { staleTime: 30_000, refetchOnWindowFocus: false, retry: retryQuery } } });
}

/** Keeps colours and language in step with the academy and the signed-in person. */
function Sync() {
  const tenant = usePublicTenant();
  const session = useSession();
  const { locale, setLocale } = useI18n();
  const branding = session.data?.tenant?.branding ?? (AREA === 'tenant' ? tenant.data?.branding : null);

  useEffect(() => applyBranding(branding ?? null), [branding]);

  useEffect(() => {
    if (storedLocale()) return;
    const preferred = session.data?.user.locale ?? branding?.default_locale;
    if (isLocale(preferred) && preferred !== locale) setLocale(preferred);
  }, [session.data?.user.locale, branding?.default_locale, locale, setLocale]);

  // The platform's own name (APP_NAME on the server, W8) for HQ and anywhere without an academy brand.
  const platform = useQuery({ queryKey: ['platform-name'], queryFn: async () => (await api<{ app: string }>('/health')).app, enabled: !branding, staleTime: Infinity, retry: false });
  useEffect(() => {
    const app = platform.data || 'SimuWork';
    document.title = branding?.display_name ?? (AREA === 'hq' ? `${app} HQ` : app);
  }, [branding?.display_name, platform.data]);

  return null;
}

const ConfirmIdentityDialog = lazy(() => import('../components/security/ConfirmIdentityDialog'));

/** SEC-3: "Confirm it's you" for risky actions; the dialog's code loads only when it is needed. */
function ConfirmHost() {
  const [ask, setAsk] = useState<{ list: string[]; done: (ok: boolean) => void } | null>(null);
  useEffect(() => {
    setConfirmer((list) => {
      if (!list.some((m) => m === 'password' || m === 'authenticator' || m === 'phone')) return Promise.resolve(false);
      return new Promise<boolean>((done) => setAsk({ list, done }));
    });
    return () => setConfirmer(null);
  }, []);
  if (!ask) return null;
  return <Suspense fallback={null}><ConfirmIdentityDialog list={ask.list} onDone={(ok) => { ask.done(ok); setAsk(null); }} /></Suspense>;
}

export function Providers({ client, children }: { client: QueryClient; children: ReactNode }) {
  return (
    <QueryClientProvider client={client}>
      <I18nProvider>
        <ToastProvider>
          <Sync />
          <ConfirmHost />
          {children}
        </ToastProvider>
      </I18nProvider>
    </QueryClientProvider>
  );
}
