/**
 * PUSH-1 (28 Dec 2026): "Are you still here?" notifications with the page closed (web push, no app).
 * The browser asks once; the subscription goes to the server, which only sends to the browser's own push service.
 */
import { api } from './api';

export type PushState = 'unsupported' | 'ios-home' | 'off' | 'on' | 'blocked' | 'not-set-up';

export interface PushSub { endpoint: string; keys: { p256dh: string; auth: string } }

const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const standalone = () => window.matchMedia?.('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;
const supported = () => typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

let key: Promise<string | null> | null = null;
const serverKey = () => (key ??= api<{ data: { key: string | null } }>('/push/key').then((r) => r.data.key).catch(() => null));

function bytes(base64url: string): Uint8Array<ArrayBuffer> {
  const b = atob(base64url.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - (base64url.length % 4)) % 4));
  const out = new Uint8Array(new ArrayBuffer(b.length));
  for (let i = 0; i < b.length; i++) out[i] = b.charCodeAt(i);
  return out;
}

async function registration(): Promise<ServiceWorkerRegistration> {
  return (await navigator.serviceWorker.getRegistration('/')) ?? navigator.serviceWorker.register('/sw.js', { scope: '/' });
}

/** Where this browser stands: can it get notifications, and are they on? */
export async function pushState(): Promise<PushState> {
  if (!supported()) return isIos() && !standalone() ? 'ios-home' : 'unsupported';
  if (!(await serverKey())) return 'not-set-up';
  if (Notification.permission === 'denied') return 'blocked';
  const reg = await navigator.serviceWorker.getRegistration('/');
  return (await reg?.pushManager.getSubscription()) ? 'on' : 'off';
}

/** Ask the browser (once), and return the subscription to hand to the server. Null when the person says no. */
export async function pushSubscribe(): Promise<PushSub | null> {
  const k = await serverKey();
  if (!supported() || !k) return null;
  if ((await Notification.requestPermission()) !== 'granted') return null;
  const reg = await registration();
  await navigator.serviceWorker.ready;
  const sub = (await reg.pushManager.getSubscription()) ?? (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(k) }));
  const json = sub.toJSON() as { endpoint?: string; keys?: { p256dh?: string; auth?: string } };
  if (!json.endpoint || !json.keys?.p256dh || !json.keys.auth) return null;
  return { endpoint: json.endpoint, keys: { p256dh: json.keys.p256dh, auth: json.keys.auth } };
}

/** Turn notifications off in this browser; returns the endpoint so the server can delete it too. */
export async function pushUnsubscribe(): Promise<string | null> {
  if (!supported()) return null;
  const sub = await (await navigator.serviceWorker.getRegistration('/'))?.pushManager.getSubscription();
  if (!sub) return null;
  const endpoint = sub.endpoint;
  await sub.unsubscribe().catch(() => false);
  return endpoint;
}
