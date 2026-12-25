/**
 * SEC-1a: this browser's own random id, sent with every sign-in so a sign-in on a new device can be spotted (and a
 * browser update is not mistaken for a new device). Not a secret and not a fingerprint: just a random value kept in
 * this browser. Without storage (private mode), no id is sent and the server falls back to the device's name.
 */
const KEY = 'sw.device';

export function deviceId(): string | undefined {
  try {
    let id = localStorage.getItem(KEY);
    if (!id) {
      const bytes = new Uint8Array(16);
      crypto.getRandomValues(bytes);
      id = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
      localStorage.setItem(KEY, id);
    }
    return id;
  } catch {
    return undefined;
  }
}

/**
 * SEC-1b: the trust values this browser holds after "Trust this device", one per person (by their email or mobile
 * number). Sent back at sign-in so the second step is skipped until the trust ends; useless on another device.
 */
const TRUST = 'sw.trust';

function trusts(): Record<string, string> {
  try {
    return JSON.parse(localStorage.getItem(TRUST) ?? '{}') as Record<string, string>;
  } catch {
    return {};
  }
}

export function trustFor(who: string): string | undefined {
  return trusts()[who.trim().toLowerCase()];
}

export function saveTrust(who: string, token: string | undefined): void {
  try {
    const all = trusts();
    if (token) all[who.trim().toLowerCase()] = token;
    else delete all[who.trim().toLowerCase()];
    localStorage.setItem(TRUST, JSON.stringify(all));
  } catch {
    /* no storage: the second step is simply asked each time */
  }
}
