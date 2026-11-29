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
export type Shape = ['box', number, number, number] | ['cyl', number, number, number] | ['torus', number, number] | ['sphere', number] | ['cone', number, number];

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

export interface Look { p?: Vec; r?: Vec; c?: number; v?: boolean; /** glow colour, for screens and lamps */ glow?: number }
/** When object `o` is in one of the states `is`, use these looks. Later rules win. */
export interface Rule extends Look { o: string; is: string | string[] }
export interface PropNode extends Look { s?: Shape; id?: string; kids?: PropNode[]; when?: Rule[]; /** see-through (0–1), for perspex guards and glass */ see?: number; /** what it is made of */ m?: Finish; /** how long it takes to move to a new state, in ms (default 450) */ t?: number; /** model file under /scenes/models/ */ model?: string; /** approximate size of the model in KB */ kb?: number }
export interface SceneDef {
  id: string;
  camera: { at: Vec; height: number; dist: number; /** step back this far on narrow screens */ narrow: number };
  /** where sparks and flashes come from */ light: Vec;
  background?: number;
  props: PropNode[];
}

export interface ResolvedLook { p: Vec; r: Vec; c: number | undefined; v: boolean; glow: number }

/** A prop's look in a scenario state: its own look, then each matching rule in order. */
export function look(node: PropNode, state: Record<string, string>): ResolvedLook {
  const out: ResolvedLook = { p: node.p ?? [0, 0, 0], r: node.r ?? [0, 0, 0], c: node.c, v: node.v ?? true, glow: node.glow ?? 0 };
  for (const rule of node.when ?? []) {
    const is = Array.isArray(rule.is) ? rule.is : [rule.is];
    if (!is.includes(state[rule.o] ?? '')) continue;
    if (rule.p) out.p = rule.p;
    if (rule.r) out.r = rule.r;
    if (rule.c !== undefined) out.c = rule.c;
    if (rule.v !== undefined) out.v = rule.v;
    if (rule.glow !== undefined) out.glow = rule.glow;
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

/** How much the Detailed look downloads (0 when the scene has no models, and the switch is hidden). */
export function modelKb(def: SceneDef): number {
  let kb = 0;
  walk(def.props, (n) => { if (n.model) kb += n.kb ?? 0; });
  return kb;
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
export const strap = (x = 0.85, z = 0.25): PropNode => ({
  s: ['torus', 0.06, 0.015], m: 'fabric', id: 'strap', c: 0x2563eb, p: [x, 0.8, z], r: [Math.PI / 2, 0, 0], when: [{ o: 'strap', is: 'on', c: 0x16a34a, p: [x, 0.9, z] }],
});
export const driver = (x = 0, z = 0.35, color = 0xf59e0b, id = 'screwdriver'): PropNode => ({
  s: ['cyl', 0.012, 0.012, 0.13], id, c: color, p: [x, 0.8, z], r: [0, 0, Math.PI / 2],
  kids: [{ s: ['cyl', 0.003, 0.003, 0.1], c: 0xc0c4c8, m: 'chrome', p: [0, -0.11, 0] }],
});
