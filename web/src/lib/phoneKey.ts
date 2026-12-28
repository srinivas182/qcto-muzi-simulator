/**
 * 5c-4: this phone's check-in key. The browser makes a P-256 key pair that cannot be exported (not even by the
 * learner), keeps it in IndexedDB, and signs each check-in with it. The server only ever sees the public key.
 * Clearing the browser's data removes the key: the learner then registers the phone again (a facilitator approves).
 */
const DB = 'sw-attend';
const STORE = 'keys';
const BROWSER = 'sw.browser-id';

export interface PhoneRecord { deviceId: string; keys: CryptoKeyPair }

function open(): Promise<IDBDatabase> {
  return new Promise((ok, fail) => {
    const req = indexedDB.open(DB, 1);
    req.onupgradeneeded = () => req.result.createObjectStore(STORE);
    req.onsuccess = () => ok(req.result);
    req.onerror = () => fail(req.error);
  });
}

async function tx<T>(mode: IDBTransactionMode, run: (s: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  const db = await open();
  return new Promise((ok, fail) => {
    const req = run(db.transaction(STORE, mode).objectStore(STORE));
    req.onsuccess = () => ok(req.result);
    req.onerror = () => fail(req.error);
  });
}

/** Whether this browser can hold a check-in key at all (old browsers and private windows may not). */
export const phoneKeysSupported = () => typeof indexedDB !== 'undefined' && typeof crypto !== 'undefined' && !!crypto.subtle;

/** This phone's own id (kept with the browser's data), so one phone can't be registered for two learners. */
export function browserId(): string {
  try {
    const have = localStorage.getItem(BROWSER);
    if (have) return have;
    const id = crypto.randomUUID();
    localStorage.setItem(BROWSER, id);
    return id;
  } catch { return crypto.randomUUID(); }
}

/** The key saved on this phone for this academy (the site's address keeps academies apart), or null. */
export async function savedPhone(): Promise<PhoneRecord | null> {
  if (!phoneKeysSupported()) return null;
  try { return (await tx<PhoneRecord | undefined>('readonly', (s) => s.get('phone'))) ?? null; } catch { return null; }
}

/** A new key pair that cannot leave this phone, and its public half to send (base64 SPKI). */
export async function newKey(): Promise<{ keys: CryptoKeyPair; publicKey: string }> {
  const keys = await crypto.subtle.generateKey({ name: 'ECDSA', namedCurve: 'P-256' }, false, ['sign', 'verify']);
  const spki = new Uint8Array(await crypto.subtle.exportKey('spki', keys.publicKey));
  return { keys, publicKey: btoa(String.fromCharCode(...spki)) };
}

export async function savePhone(record: PhoneRecord): Promise<void> {
  await tx('readwrite', (s) => s.put(record, 'phone'));
}

/** What the phone signs (must match the server's PhoneKey::message). */
export const attendMessage = (session: string, nonce: string, action: 'in' | 'here' | 'out' | 'push' | 'push-off' | 'help' | 'help-off', code = '') => `simuwork-attend|${session}|${nonce}|${action}|${code}`;

/** Sign with this phone's key; base64url of the raw r‖s signature. */
export async function signWith(keys: CryptoKeyPair, message: string): Promise<string> {
  const sig = new Uint8Array(await crypto.subtle.sign({ name: 'ECDSA', hash: 'SHA-256' }, keys.privateKey, new TextEncoder().encode(message)));
  return btoa(String.fromCharCode(...sig)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}
