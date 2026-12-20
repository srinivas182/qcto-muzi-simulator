/**
 * 5c-S (20 Dec 2026): every signature asks for the phone's location for its signing record. It never blocks the
 * signature: if the person says no, or GPS is off or slow, the record says so ("denied" / "unavailable").
 */
export type SigningLocation = { latitude?: number; longitude?: number; accuracy?: number; location: 'shared' | 'denied' | 'unavailable' };

export function signingLocation(timeoutMs = 8000): Promise<SigningLocation> {
  return new Promise((resolve) => {
    if (typeof navigator === 'undefined' || !('geolocation' in navigator)) { resolve({ location: 'unavailable' }); return; }
    let done = false;
    const finish = (v: SigningLocation) => { if (!done) { done = true; resolve(v); } };
    const timer = setTimeout(() => finish({ location: 'unavailable' }), timeoutMs + 500);
    navigator.geolocation.getCurrentPosition(
      (p) => { clearTimeout(timer); finish({ latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy: Math.round(p.coords.accuracy), location: 'shared' }); },
      (e) => { clearTimeout(timer); finish({ location: e.code === 1 ? 'denied' : 'unavailable' }); },
      { enableHighAccuracy: true, timeout: timeoutMs, maximumAge: 60000 },
    );
  });
}
