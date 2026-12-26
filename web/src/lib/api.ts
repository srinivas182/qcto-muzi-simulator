/**
 * Fetch wrapper for the versioned API (/api/v1).
 * Web sign-in uses an HttpOnly cookie set by the API, so no token is ever readable from JavaScript.
 * Every request carries X-Requested-With (the API's CSRF check for cookie-authenticated writes).
 */
import { centreHeader } from './centre';
export const API_BASE = ((import.meta.env.VITE_API_URL as string | undefined) ?? '') + '/api/v1';

export class ApiError extends Error {
  readonly status: number;
  readonly errors: Record<string, string[]>;
  readonly code?: string;
  /** SEC-3: how the person can confirm it's them (428 confirm_needed). */
  readonly methods: string[];

  constructor(status: number, message: string, errors: Record<string, string[]> = {}, code?: string, methods: string[] = []) {
    super(message);
    this.status = status;
    this.errors = errors;
    this.code = code;
    this.methods = methods;
  }

  /** First validation message for a field (or the general message). */
  field(name: string): string | undefined {
    return this.errors[name]?.[0];
  }
}

interface Options {
  method?: 'GET' | 'POST' | 'PATCH' | 'PUT' | 'DELETE';
  body?: unknown;
  signal?: AbortSignal;
  headers?: Record<string, string>;
}

/**
 * SEC-3: risky actions answer 428 "confirm it's you". The app shows the confirm dialog (registered by
 * ConfirmIdentityDialog), then sends the same request again once. Without a dialog the error is thrown as usual.
 */
type Confirmer = (methods: string[]) => Promise<boolean>;
let confirmer: Confirmer | null = null;
export function setConfirmer(fn: Confirmer | null): void { confirmer = fn; }

export async function api<T>(path: string, options: Options = {}): Promise<T> {
  try {
    return await send<T>(path, options);
  } catch (e) {
    if (e instanceof ApiError && e.status === 428 && e.code === 'confirm_needed' && confirmer && !path.startsWith('/auth/confirm')) {
      if (await confirmer(e.methods)) return send<T>(path, options);
    }
    throw e;
  }
}

async function send<T>(path: string, { method = 'GET', body, signal, headers: extra }: Options = {}): Promise<T> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-Client': 'web',
  };
  const devTenant = import.meta.env.VITE_DEV_TENANT as string | undefined;
  if (devTenant) headers['X-Tenant'] = devTenant;
  centreHeader(headers); // CS-2
  Object.assign(headers, extra);
  const form = typeof FormData !== 'undefined' && body instanceof FormData; // file uploads: the browser sets the boundary
  if (body !== undefined && !form) headers['Content-Type'] = 'application/json';

  const res = await fetch(API_BASE + path, {
    method,
    headers,
    credentials: 'same-origin',
    body: body === undefined ? undefined : form ? (body as FormData) : JSON.stringify(body),
    signal,
  });

  const text = await res.text();
  let data: unknown = null;
  try {
    data = text ? JSON.parse(text) : null;
  } catch {
    // Not JSON (e.g. a proxy error page): treat as a server error below.
    if (res.ok) throw new ApiError(502, 'Unexpected response from the server');
  }

  if (!res.ok) {
    const payload = (data ?? {}) as { message?: string; errors?: Record<string, string[]>; code?: string; methods?: string[] };
    throw new ApiError(res.status, payload.message ?? `Request failed (${res.status})`, payload.errors ?? {}, payload.code, payload.methods ?? []);
  }

  return data as T;
}

/** J3a: POST JSON and get a binary answer back (the Ask assistant reading an answer aloud). */
export async function apiBlob(path: string, body: unknown): Promise<Blob> {
  const headers: Record<string, string> = { Accept: 'audio/mpeg, application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Client': 'web' };
  const devTenant = import.meta.env.VITE_DEV_TENANT as string | undefined;
  if (devTenant) headers['X-Tenant'] = devTenant;
  const res = await fetch(API_BASE + path, { method: 'POST', headers, credentials: 'same-origin', body: JSON.stringify(body) });
  if (!res.ok) throw new ApiError(res.status, `Request failed (${res.status})`);
  return res.blob();
}

/** SF-2: GET a picture or file from the API with the signed-in cookie (a template's page, to place fields on). */
export async function apiBlobGet(path: string): Promise<Blob> {
  const headers: Record<string, string> = { 'X-Requested-With': 'XMLHttpRequest', 'X-Client': 'web' };
  const devTenant = import.meta.env.VITE_DEV_TENANT as string | undefined;
  if (devTenant) headers['X-Tenant'] = devTenant;
  const res = await fetch(API_BASE + path, { headers, credentials: 'same-origin' });
  if (!res.ok) throw new ApiError(res.status, `Request failed (${res.status})`);
  return res.blob();
}

/** Download a file (e.g. an invoice PDF) from the API with the signed-in cookie, and save it in the browser. */
export async function downloadFile(path: string, filename: string): Promise<void> {
  const headers: Record<string, string> = { 'X-Requested-With': 'XMLHttpRequest', 'X-Client': 'web' };
  const devTenant = import.meta.env.VITE_DEV_TENANT as string | undefined;
  if (devTenant) headers['X-Tenant'] = devTenant;
  centreHeader(headers);
  let res = await fetch(API_BASE + path, { headers, credentials: 'same-origin' });
  // SEC-7: bulk exports of people's details ask "Confirm it's you" first, then download by themselves.
  if (res.status === 428 && confirmer) {
    const p = (await res.json().catch(() => ({}))) as { code?: string; methods?: string[] };
    if (p.code === 'confirm_needed' && (await confirmer(p.methods ?? []))) res = await fetch(API_BASE + path, { headers, credentials: 'same-origin' });
  }
  if (!res.ok) throw new ApiError(res.status, `Download failed (${res.status})`);
  const url = URL.createObjectURL(await res.blob());
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** A page the API renders as HTML (e.g. the website builder's preview), fetched with the signed-in cookie. */
export async function apiText(path: string, signal?: AbortSignal): Promise<string> {
  const headers: Record<string, string> = { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest', 'X-Client': 'web' };
  const devTenant = import.meta.env.VITE_DEV_TENANT as string | undefined;
  if (devTenant) headers['X-Tenant'] = devTenant;
  const res = await fetch(API_BASE + path, { headers, credentials: 'same-origin', signal });
  if (!res.ok) throw new ApiError(res.status, `Request failed (${res.status})`);
  return res.text();
}
