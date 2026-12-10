/**
 * The app's 3D simulator view (Sprint 4.6c). Built as one self-contained HTML file (scripts/build-embed.mjs),
 * shipped in the offline pack and opened in a WebView from the phone's storage, so it works with no data.
 *
 * The app runs the scenario (the same reducer and scoring); this page only draws the scene:
 *   app → page   {type: 'state', sceneId, scene, holding}   {type: 'flash', kind}
 *   page → app   {type: 'ready'}   {type: 'tap', id}
 */
import type { SimEffect } from '@simuwork/core';
import { SCENE_DEFS } from '../sim/scenes';
import { isSlow, type Quality } from '../sim/quality';
import { SceneView } from '../sim/view';

type Incoming = { type: 'state'; sceneId?: string; scene: Record<string, string>; holding: string | null } | { type: 'flash'; kind: SimEffect } | { type: 'guide'; id: string | null; show?: boolean };
type Bridge = { postMessage: (data: string) => void };

const canvas = document.getElementById('scene') as HTMLCanvasElement;
const send = (msg: object) => (window as unknown as { ReactNativeWebView?: Bridge }).ReactNativeWebView?.postMessage(JSON.stringify(msg));
// The scene is chosen by the first state message (older apps send none: the PC bench).
let view: SceneView | null = null;
let current = '';
let last: { scene: Record<string, string>; holding: string | null } = { scene: {}, holding: null };
// Standard needs no download; a phone that can't keep up with the opening move drops to Simple (Sprint W1.1).
let quality: Quality = document.createElement('canvas').getContext('webgl2') ? 'standard' : 'simple';

const open = (id: string) => {
  view?.dispose();
  view = new SceneView(canvas, SCENE_DEFS[id]!, (tap) => send({ type: 'tap', id: tap }), {
    quality,
    onFrames: (ms) => { if (quality !== 'simple' && isSlow(ms)) { quality = 'simple'; open(id); } },
  });
  view.apply(last.scene, last.holding);
  current = id;
};

const receive = (raw: unknown) => {
  try {
    const m = (typeof raw === 'string' ? JSON.parse(raw) : raw) as Incoming;
    if (m.type === 'state') {
      const id = m.sceneId && SCENE_DEFS[m.sceneId] ? m.sceneId : 'pc-bench';
      last = { scene: m.scene, holding: m.holding };
      if (id !== current) open(id);
      view?.apply(m.scene, m.holding);
    }
    if (m.type === 'flash') view?.flash(m.kind);
    // W11c: the app's "Show me": outline the part and bring the camera to it.
    if (m.type === 'guide') { view?.guide(m.id); if (m.id && m.show) view?.focus(m.id); }
  } catch { /* ignore anything that is not ours */ }
};
window.addEventListener('message', (e) => receive(e.data));
document.addEventListener('message', (e) => receive((e as MessageEvent).data)); // Android WebView
send({ type: 'ready' });
