/**
 * The 3D scene kit (Sprint 6.1): a scene is data, not code. Props are built from simple shapes (no download),
 * may name the scenario object they belong to (`id`), and change their look with the scenario state through
 * rules (`when`). This file is pure (no three.js), so the rules are tested without WebGL.
 *
 * Detailed look (Srini, 28 Nov 2026): a prop may also name a small 3D model (`model`, a compressed GLB). It is
 * loaded only when the learner picks *Detailed*; the shapes stay as the fallback and the objects and scoring
 * are the same either way.
 */
export type Vec = [number, number, number];
export type Shape = ['box', number, number, number] | ['cyl', number, number, number] | ['torus', number, number] | ['sphere', number] | ['cone', number, number]
  /** R1: a box with rounded edges (phones, laptops, meters): width, height, depth, corner radius */
  | ['rbox', number, number, number, number]
  /** R1: a low dome (a swollen battery): footprint radius, height */
  | ['dome', number, number];

/**
 * What a prop is made of (Sprint W1.1). It sets how it reflects light in the Standard and Detailed looks;
 * Simple ignores it. Props without one are plastic; see-through props are glass.
 */
export type Finish = 'plastic' | 'metal' | 'chrome' | 'glass' | 'rubber' | 'wood' | 'paint' | 'screen' | 'fabric' | 'board';
export const FINISHES: Record<Finish, { roughness: number; metalness: number }> = {
  plastic: { roughness: 0.55, metalness: 0 },
  metal: { roughness: 0.38, metalness: 0.45 }, // painted or brushed steel: a fully metallic dark case renders black
  chrome: { roughness: 0.15, metalness: 1 },
  glass: { roughness: 0.05, metalness: 0 },
  rubber: { roughness: 0.9, metalness: 0 },
  wood: { roughness: 0.75, metalness: 0 },
  paint: { roughness: 0.85, metalness: 0 },
  screen: { roughness: 0.2, metalness: 0 },
  fabric: { roughness: 1, metalness: 0 },
  board: { roughness: 0.6, metalness: 0.2 },
};
export const finishOf = (node: PropNode): Finish => node.m ?? (node.see ? 'glass' : 'plastic');

export interface Look {
  p?: Vec; r?: Vec; c?: number; v?: boolean; /** glow colour, for screens and lamps */ glow?: number;
  /** R1: a picture painted on the top face (see textures.ts), e.g. 'pcb-phone', 'ram', or 'lcd:19.24 V' for a live reading */
  tex?: string;
  /** R1: turns about its own axis while it moves to this look (a screw coming out: 3) */
  spin?: number;
}
/** When object `o` is in one of the states `is`, use these looks. Later rules win. */
export interface Rule extends Look { o: string; is: string | string[] }
export interface PropNode extends Look { s?: Shape; id?: string; kids?: PropNode[]; when?: Rule[]; /** see-through (0–1), for perspex guards and glass */ see?: number; /** what it is made of */ m?: Finish; /** how long it takes to move to a new state, in ms (default 450) */ t?: number; /** Detailed look: model file under /scenes/models/ (built by `npm run models`, checked in models.test.ts) */ model?: string;
  /**
   * C2: fit the model into this prop's shape: turn it by this rotation first (radians), then scale it evenly so it
   * fills the shape's box and centre it there. For bought and AI models, which come in their own size and direction.
   * Without it, the model must already have the shape's centre, size and direction (the code-built models).
   */
  fit?: Vec;
  /** C2: fit into this box (size, in the prop's own space) instead of the shape's, e.g. a screwdriver's handle and shaft together */
  fitBox?: Vec;
  /** C2: where that box's centre is, in the prop's own space (default: the prop's centre) */
  fitAt?: Vec;
  /** C3: stretch to the box on each axis (for an AI-made model whose proportions are off), not one uniform scale */
  fitStretch?: boolean;
  /** R1: a cable from a fixed point (scene space) to wherever object `to` is, e.g. a multimeter probe lead */
  wire?: { from: Vec; to: string; c: number; /** where on `to` it joins, in its own space */ end?: Vec };
  /** R1: the textured face: top (+y, default), front (+z), side (+x) or bottom (−y) */
  face?: 'top' | 'front' | 'side' | 'bottom';
}
export interface SceneDef {
  id: string;
  camera: { at: Vec; height: number; dist: number; /** step back this far on narrow screens */ narrow: number };
  /** where sparks and flashes come from */ light: Vec;
  background?: number;
  props: PropNode[];
}

/** C2: the size of a shape's box (x, y, z), as three.js draws it. */
export function shapeSize(s: Shape): Vec {
  switch (s[0]) {
    case 'box': case 'rbox': return [s[1], s[2], s[3]];
    case 'cyl': { const d = 2 * Math.max(s[1], s[2]); return [d, s[3], d]; }
    case 'sphere': return [2 * s[1], 2 * s[1], 2 * s[1]];
    case 'cone': return [2 * s[1], s[2], 2 * s[1]];
    case 'dome': return [2 * s[1], s[2], 2 * s[1]];
    case 'torus': { const d = 2 * (s[1] + s[2]); return [d, d, 2 * s[2]]; }
  }
}

/**
 * C2: how much to scale a model of this size so it fits a box of that size (the tightest axis wins). An axis where
 * the box is very thin (a board, a panel, a RAM stick) is left out, so the parts standing on it are not squashed.
 */
export function fitScale(model: Vec, box: Vec): number {
  const big = Math.max(...box);
  const k = [0, 1, 2].map((i) => (model[i]! > 1e-6 && box[i]! >= 0.2 * big ? box[i]! / model[i]! : Infinity));
  const s = Math.min(...k);
  return Number.isFinite(s) ? s : 1;
}

/** C3: the scale on each axis: uniform (fitScale), or stretched to the box on every axis. */
export function fitScales(model: Vec, box: Vec, stretch = false): Vec {
  if (!stretch) {
    const k = fitScale(model, box);
    return [k, k, k];
  }
  return [0, 1, 2].map((i) => (model[i]! > 1e-6 ? box[i]! / model[i]! : 1)) as Vec;
}

export interface ResolvedLook { p: Vec; r: Vec; c: number | undefined; v: boolean; glow: number; tex: string | undefined; spin: number }

/** A prop's look in a scenario state: its own look, then each matching rule in order. */
export function look(node: PropNode, state: Record<string, string>): ResolvedLook {
  const out: ResolvedLook = { p: node.p ?? [0, 0, 0], r: node.r ?? [0, 0, 0], c: node.c, v: node.v ?? true, glow: node.glow ?? 0, tex: node.tex, spin: 0 };
  for (const rule of node.when ?? []) {
    const is = Array.isArray(rule.is) ? rule.is : [rule.is];
    if (!is.includes(state[rule.o] ?? '')) continue;
    if (rule.p) out.p = rule.p;
    if (rule.r) out.r = rule.r;
    if (rule.c !== undefined) out.c = rule.c;
    if (rule.v !== undefined) out.v = rule.v;
    if (rule.glow !== undefined) out.glow = rule.glow;
    if (rule.tex !== undefined) out.tex = rule.tex;
    if (rule.spin !== undefined) out.spin = rule.spin;
  }
  return out;
}

const walk = (nodes: PropNode[], f: (n: PropNode) => void) => nodes.forEach((n) => { f(n); walk(n.kids ?? [], f); });

/** Every object id a scene draws, so a test can check the scene matches its catalogue. */
export function idsIn(def: SceneDef): Set<string> {
  const ids = new Set<string>();
  walk(def.props, (n) => { if (n.id) ids.add(n.id); });
  return ids;
}

/** Shared pieces of a workshop, so scenes stay short. */
export const room = (wall = 0xdfe5ea, top = 0xb98b5e): PropNode[] => [
  { s: ['box', 4, 2.4, 0.05], c: wall, p: [0, 1.2, -0.62], m: 'paint' },
  { s: ['box', 2.4, 0.08, 1.1], c: top, p: [0, 0.75, 0], m: 'wood' },
];
export const socket = (x = 1.0): PropNode[] => [
  { s: ['box', 0.22, 0.14, 0.03], c: 0xffffff, p: [x, 1.05, -0.58] },
  { s: ['box', 0.06, 0.08, 0.04], id: 'wall-switch', c: 0xc92a2f, p: [x + 0.05, 1.05, -0.55], r: [-0.4, 0, 0], when: [{ o: 'wall-switch', is: 'off', c: 0x6b7280, r: [0.4, 0, 0] }] },
];
export const strap = (x = 0.85, z = 0.25, model?: string): PropNode => ({
  s: ['torus', 0.06, 0.015], m: 'fabric', id: 'strap', c: 0x2563eb, p: [x, 0.8, z], r: [Math.PI / 2, 0, 0], when: [{ o: 'strap', is: 'on', c: 0x16a34a, p: [x, 0.9, z] }],
  // C3: a real strap with its coiled earth lead on the Detailed and Cinematic looks.
  // The real strap stays on the bench (lifting it would look like it floats).
  ...(model ? {
    model, fit: [-Math.PI / 2, 0, 0] as Vec, fitBox: [0.15, 0.13, 0.1] as Vec, fitAt: [0, 0, -0.05] as Vec, when: [{ o: 'strap', is: 'on', c: 0x16a34a }],
  } : {}),
});
export const driver = (x = 0, z = 0.35, color = 0xf59e0b, id = 'screwdriver', model?: string): PropNode => ({
  s: ['cyl', 0.012, 0.012, 0.13], id, c: color, p: [x, 0.8, z], r: [0, 0, Math.PI / 2],
  // C2: a real screwdriver on the Detailed and Cinematic looks, handle and shaft together.
  ...(model ? { model, fit: [Math.PI, 0, 0] as Vec, fitBox: [0.03, 0.23, 0.03] as Vec, fitAt: [0, -0.048, 0] as Vec } : {}),
  kids: [{ s: ['cyl', 0.003, 0.003, 0.1], c: 0xc0c4c8, m: 'chrome', p: [0, -0.11, 0] }],
});

/**
 * R1: a digital multimeter that works like the real one. The knob turns to the range you pick (`multimeter`:
 * off, dcv, acv, ohm, beep); the display (`meter-lcd`) shows the reading the scenario sets; the red and black
 * probes (`probe-red`, `probe-black`) lie by the meter on their leads until you put them on test points.
 *
 * `at` is where it lies on the bench; `readings` maps each `meter-lcd` state to what the display shows;
 * `red` and `black` are the probe positions for each test point state (e.g. { vbat: [x, y, z] }).
 */
export function multimeter(at: Vec, readings: Record<string, string>, red: Record<string, Vec>, black: Record<string, Vec>): PropNode[] {
  const [x, y, z] = at;
  const W = 0.085;
  const D = 0.16;
  const dialZ = z - D / 2 + 0.6 * D;
  const deg = (d: number): Vec => [0, (-d * Math.PI) / 180, 0];
  const probe = (id: 'probe-red' | 'probe-black', colour: number, rest: Vec, places: Record<string, Vec>, jackX: number): PropNode => ({
    id, p: rest, r: [0, 0.3, Math.PI / 2 - 0.12], t: 600,
    wire: { from: [jackX, y + 0.02, z + D / 2 - 0.006], to: id, c: colour === 0xdc2626 ? 0xb91c1c : 0x16181c, end: [0, 0.11, 0] },
    when: Object.entries(places).map(([state, p]) => ({ o: id, is: state, p, r: [0.55, 0, id === 'probe-red' ? 0.3 : 0.15] as Vec })),
    kids: [
      { s: ['cone', 0.0016, 0.014], c: 0xd1d5db, m: 'chrome', p: [0, 0.007, 0], r: [Math.PI, 0, 0] }, // the metal tip touches the point
      { s: ['cyl', 0.0045, 0.0045, 0.012], c: colour, m: 'rubber', p: [0, 0.02, 0] }, // finger guard
      { s: ['cyl', 0.0035, 0.004, 0.085], c: colour, m: 'plastic', p: [0, 0.068, 0] },
    ],
  });
  return [
    {
      s: ['rbox', W, 0.026, D, 0.008], id: 'multimeter', c: 0xf59e0b, m: 'rubber', p: [x, y + 0.013, z],
      kids: [
        { s: ['box', W - 0.012, 0.002, D - 0.012], c: 0x1f2328, m: 'plastic', p: [0, 0.013, 0], tex: 'meter-face' },
        // The knob: turns to the range in use.
        {
          s: ['cyl', 0.019, 0.02, 0.008], c: 0x111317, m: 'rubber', p: [0, 0.017, dialZ - z], tex: 'dial', t: 350, r: deg(-150),
          when: [
            { o: 'multimeter', is: 'acv', r: deg(-110) }, { o: 'multimeter', is: 'dcv', r: deg(-70) },
            { o: 'multimeter', is: 'ohm', r: deg(0) }, { o: 'multimeter', is: 'beep', r: deg(35) },
          ],
        },
      ],
    },
    {
      // The display, above the knob: blank when off, else the live reading.
      s: ['box', W - 0.022, 0.002, 0.036], id: 'meter-lcd', c: 0x9aa58c, m: 'screen', p: [x, y + 0.0275, z - D / 2 + 0.035], tex: 'lcd: ',
      when: Object.entries(readings).map(([state, text]) => ({ o: 'meter-lcd', is: state, tex: `lcd:${text}` })),
    },
    probe('probe-red', 0xdc2626, [x + 0.075, y + 0.006, z + 0.03], red, x),
    probe('probe-black', 0x1f2328, [x + 0.1, y + 0.006, z + 0.06], black, x - W * 0.25),
  ];
}
