/**
 * Flight planner block (Sprint 11.2): pure rules for a drone flight plan on a top-down site map (metres, origin top
 * left). The rules follow SACAA Part 101 as commonly taught (a subject expert confirms them): stay below 120 m,
 * within visual line of sight of the pilot, 50 m from people and roads, out of aerodrome zones, and land with a
 * battery reserve. The battery model is simple and for teaching only.
 */
export type Pt = [number, number];
export interface FlightZone { kind: 'nofly' | 'people'; label: string; poly: Pt[] }
export interface FlightTarget { id: string; label: string; at: Pt }
export interface FlightMap {
  size: number;
  home: Pt;
  targets: FlightTarget[];
  zones: FlightZone[];
  /** Where the wind blows from (degrees, 0 = from the top of the map) and its speed. */
  wind: { from: number; kmh: number };
}
export interface Waypoint { x: number; y: number; h: number }
export type RuleKey = 'targets' | 'nofly' | 'people' | 'vlos' | 'height' | 'battery';
export interface Check { key: RuleKey; ok: boolean; detail?: string }

export const RULES = { maxHeight: 120, vlos: 500, peopleBuffer: 50, reserve: 25, photoRadius: 25 } as const;
const TAKEOFF_HEIGHT = 0;

const dist = (a: Pt, b: Pt) => Math.hypot(a[0] - b[0], a[1] - b[1]);

export function inside(p: Pt, poly: Pt[]): boolean {
  let hit = false;
  for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
    const [xi, yi] = poly[i]!;
    const [xj, yj] = poly[j]!;
    if (yi > p[1] !== yj > p[1] && p[0] < ((xj - xi) * (p[1] - yi)) / (yj - yi) + xi) hit = !hit;
  }
  return hit;
}

function toSegment(p: Pt, a: Pt, b: Pt): number {
  const [dx, dy] = [b[0] - a[0], b[1] - a[1]];
  const len = dx * dx + dy * dy;
  const t = len === 0 ? 0 : Math.max(0, Math.min(1, ((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / len));
  return dist(p, [a[0] + t * dx, a[1] + t * dy]);
}

/** Distance from a point to a zone: 0 inside it. */
export function toZone(p: Pt, poly: Pt[]): number {
  if (inside(p, poly)) return 0;
  let best = Infinity;
  for (let i = 0; i < poly.length; i++) best = Math.min(best, toSegment(p, poly[i]!, poly[(i + 1) % poly.length]!));
  return best;
}

/** The whole route: take off at home, every waypoint, then back home. */
export function route(map: FlightMap, wps: Waypoint[]): { p: Pt; h: number }[] {
  return [{ p: map.home, h: TAKEOFF_HEIGHT }, ...wps.map((w) => ({ p: [w.x, w.y] as Pt, h: w.h })), { p: map.home, h: TAKEOFF_HEIGHT }];
}

/** Points every 5 m along the route, for the zone checks. */
function samples(r: { p: Pt }[]): Pt[] {
  const out: Pt[] = [];
  for (let i = 1; i < r.length; i++) {
    const [a, b] = [r[i - 1]!.p, r[i]!.p];
    const n = Math.max(1, Math.ceil(dist(a, b) / 5));
    for (let k = 0; k <= n; k++) out.push([a[0] + ((b[0] - a[0]) * k) / n, a[1] + ((b[1] - a[1]) * k) / n]);
  }
  return out;
}

/**
 * Battery used, in percent: a fixed cost to take off and land, distance (more into a headwind, less with a
 * tailwind), and climbing.
 */
export function batteryUsed(map: FlightMap, wps: Waypoint[]): number {
  const r = route(map, wps);
  const rad = (map.wind.from * Math.PI) / 180;
  const toward: Pt = [-Math.sin(rad), Math.cos(rad)]; // the direction the wind blows towards (y grows downwards)
  let used = 4;
  for (let i = 1; i < r.length; i++) {
    const [a, b] = [r[i - 1]!, r[i]!];
    const d = dist(a.p, b.p);
    if (d > 0) {
      const along = ((b.p[0] - a.p[0]) * toward[0] + (b.p[1] - a.p[1]) * toward[1]) / d; // +1 tailwind, -1 headwind
      used += d * 0.04 * (1 - (along * map.wind.kmh) / 60);
    }
    used += Math.max(0, b.h - a.h) * 0.06;
  }
  return Math.round(used);
}

export function checkPlan(map: FlightMap, wps: Waypoint[]): Check[] {
  const r = route(map, wps);
  const pts = samples(r);
  const missed = map.targets.filter((t) => !wps.some((w) => dist([w.x, w.y], t.at) <= RULES.photoRadius));
  const nofly = map.zones.filter((z) => z.kind === 'nofly' && pts.some((p) => inside(p, z.poly)));
  const people = map.zones.filter((z) => z.kind === 'people' && pts.some((p) => toZone(p, z.poly) < RULES.peopleBuffer));
  const far = Math.max(0, ...pts.map((p) => dist(p, map.home)));
  const high = Math.max(0, ...wps.map((w) => w.h));
  const left = 100 - batteryUsed(map, wps);
  return [
    { key: 'targets', ok: wps.length > 0 && missed.length === 0, detail: missed.map((t) => t.label).join(', ') },
    { key: 'nofly', ok: nofly.length === 0, detail: nofly.map((z) => z.label).join(', ') },
    { key: 'people', ok: people.length === 0, detail: people.map((z) => z.label).join(', ') },
    { key: 'vlos', ok: far <= RULES.vlos, detail: `${Math.round(far)} m` },
    { key: 'height', ok: high <= RULES.maxHeight, detail: `${high} m` },
    { key: 'battery', ok: left >= RULES.reserve, detail: `${left}%` },
  ];
}

/** What Submit sends to the scenario: "ok", or the first rule the plan breaks. */
export const flightVerdict = (checks: Check[]): string => {
  const bad = checks.find((c) => !c.ok);
  return bad ? `fail:${bad.key}` : 'ok';
};
