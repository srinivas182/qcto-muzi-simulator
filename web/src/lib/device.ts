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
