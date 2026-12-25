import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import type { Session } from '@simuwork/core';
import { api, ApiError, deviceName, setRequestContext } from './api';
import { useAcademy } from './academy';
import { secure, TOKEN_KEY } from './storage';

interface AuthState {
  token: string | null;
  ready: boolean;
  session: Session | null | undefined;
  /** Store a token returned by a sign-in endpoint. */
  signedIn: (token: string) => Promise<void>;
  signOut: () => Promise<void>;
}

export interface TokenResponse {
  token?: string;
  trust_token?: string; // SEC-1b
  device_check_required?: boolean; // SEC-1d: a learner on a new phone
  has_birth_date?: boolean;
  two_factor_required?: boolean;
  challenge_token?: string;
}

const Ctx = createContext<AuthState | null>(null);

// SEC-1a: this phone's own random id, so a sign-in on a new device can be spotted (not a secret, not a fingerprint).
const DEVICE_KEY = 'sw.device';
let deviceId: string | undefined;
async function loadDeviceId(): Promise<void> {
  try {
    deviceId = (await secure.get(DEVICE_KEY)) ?? undefined;
    if (!deviceId) {
      deviceId = Array.from({ length: 32 }, () => Math.floor(Math.random() * 16).toString(16)).join('');
      await secure.set(DEVICE_KEY, deviceId);
    }
  } catch {
    deviceId = undefined;
  }
}

// SEC-1b: trust values from "Trust this device" (on by default on a personal phone), one per person.
const TRUST_KEY = 'sw.trust';
let trusts: Record<string, string> = {};
async function loadTrusts(): Promise<void> {
  try {
    trusts = JSON.parse((await secure.get(TRUST_KEY)) ?? '{}') as Record<string, string>;
  } catch {
    trusts = {};
  }
}
export async function saveTrust(who: string, token: string | undefined): Promise<void> {
  if (!token) return;
  trusts = { ...trusts, [who.trim().toLowerCase()]: token };
  await secure.set(TRUST_KEY, JSON.stringify(trusts)).catch(() => undefined);
}

/** Extra fields every mobile sign-in request sends (long-lived device token); `who` is the email or number typed. */
export const mobileClient = (who = '') => {
  const trust = trusts[who.trim().toLowerCase()];
  return { client: 'mobile', device_name: deviceName(), ...(deviceId ? { device_id: deviceId } : {}), ...(trust ? { trust_token: trust } : {}) };
};

export function AuthProvider({ children }: { children: ReactNode }) {
  const qc = useQueryClient();
  const { academy, update } = useAcademy();
  const [token, setToken] = useState<string | null>(null);
  const [ready, setReady] = useState(false);

  useEffect(() => {
    void loadDeviceId();
    void loadTrusts();
    secure.get(TOKEN_KEY).then((saved) => {
      setRequestContext({ token: saved });
      setToken(saved);
      setReady(true);
    });
  }, []);

  const session = useQuery({
    queryKey: ['session', academy?.slug],
    enabled: ready && !!token && !!academy,
    queryFn: async () => (await api<{ data: Session }>('/session')).data,
    // Offline: keep showing the last known session (restored from the persisted cache).
    retry: (count, e) => !(e instanceof ApiError && e.status !== 0) && count < 2,
    staleTime: 60_000,
    gcTime: 7 * 24 * 3600_000,
  });

  const clear = useCallback(async () => {
    await secure.remove(TOKEN_KEY);
    setRequestContext({ token: null });
    setToken(null);
    qc.clear();
  }, [qc]);

  // Token revoked or expired: sign out locally.
  useEffect(() => {
    if (session.error instanceof ApiError && session.error.status === 401) void clear();
  }, [session.error, clear]);

  useEffect(() => {
    const b = session.data?.tenant?.branding;
    if (b && JSON.stringify(b) !== JSON.stringify(academy?.branding)) update(b);
  }, [session.data?.tenant?.branding, academy?.branding, update]);

  const signedIn = useCallback(async (next: string) => {
    await secure.set(TOKEN_KEY, next);
    setRequestContext({ token: next });
    setToken(next);
  }, []);

  const signOut = useCallback(async () => {
    try {
      await api('/auth/logout', { method: 'POST' });
    } catch {
      /* offline or already revoked: still sign out on this device */
    }
    await clear();
  }, [clear]);

  const value = useMemo<AuthState>(
    () => ({ token, ready, session: token ? (session.data ?? (session.isPending ? undefined : null)) : null, signedIn, signOut }),
    [token, ready, session.data, session.isPending, signedIn, signOut],
  );
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useAuth(): AuthState {
  const ctx = useContext(Ctx);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
