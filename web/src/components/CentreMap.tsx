import { useEffect, useRef } from 'react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const SA: L.LatLngTuple = [-28.6, 24.7];

/**
 * The centre on an OpenStreetMap map (20 Dec 2026): drag the pin, or tap the map, to put it on the centre's entrance;
 * the circle is the attendance check-in radius. Loaded only when a centre is edited.
 */
export default function CentreMap({ lat, lng, radius, label, onMove }: { lat: number | null; lng: number | null; radius: number; label: string; onMove: (lat: number, lng: number) => void }) {
  const box = useRef<HTMLDivElement>(null);
  const map = useRef<L.Map | null>(null);
  const pin = useRef<L.Marker | null>(null);
  const ring = useRef<L.Circle | null>(null);
  const move = useRef(onMove);
  move.current = onMove;

  useEffect(() => {
    if (!box.current || map.current) return;
    const m = L.map(box.current, { zoomControl: true, attributionControl: true }).setView(lat !== null && lng !== null ? [lat, lng] : SA, lat !== null ? 17 : 5);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' }).addTo(m);
    const icon = L.divIcon({ className: '', iconSize: [28, 28], iconAnchor: [14, 28],
      html: '<div style="width:28px;height:28px;border-radius:50% 50% 50% 0;background:#4B45D6;transform:rotate(-45deg);border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.35)"></div>' });
    const place = (p: L.LatLng) => {
      if (!pin.current) {
        pin.current = L.marker(p, { draggable: true, icon, keyboard: true, title: label }).addTo(m);
        pin.current.on('dragend', () => { const q = pin.current!.getLatLng(); ring.current?.setLatLng(q); move.current(q.lat, q.lng); });
        ring.current = L.circle(p, { radius, color: '#4B45D6', weight: 2, fillOpacity: 0.12 }).addTo(m);
      } else {
        pin.current.setLatLng(p);
        ring.current?.setLatLng(p);
      }
    };
    if (lat !== null && lng !== null) place(L.latLng(lat, lng));
    m.on('click', (e: L.LeafletMouseEvent) => { place(e.latlng); move.current(e.latlng.lat, e.latlng.lng); });
    map.current = m;
    return () => { m.remove(); map.current = null; pin.current = null; ring.current = null; };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // A picked address or "use my location" moves the pin and the view.
  useEffect(() => {
    const m = map.current;
    if (!m || lat === null || lng === null) return;
    const p = L.latLng(lat, lng);
    if (pin.current && pin.current.getLatLng().distanceTo(p) < 1) return;
    m.fire('click', { latlng: p } as unknown as L.LeafletMouseEvent);
    m.setView(p, Math.max(m.getZoom(), 17));
  }, [lat, lng]);

  useEffect(() => { ring.current?.setRadius(radius); }, [radius]);

  return <div ref={box} role="application" aria-label={label} className="h-64 w-full overflow-hidden rounded-xl border border-line" />;
}
