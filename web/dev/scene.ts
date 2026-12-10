/**
 * Dev-only scene preview (R1): `/dev/scene.html?scene=phone-bench&quality=standard&state={"multimeter":"dcv"}&yaw=0.2&zoom=1&focus=battery`.
 * Used for screenshots while building the realistic benches. Not part of the production build.
 */
import { SCENE_INFO } from '@simuwork/core';
import { SCENE_DEFS } from '../src/sim/scenes';
import { SceneView } from '../src/sim/view';
import type { Quality } from '../src/sim/quality';

const q = new URLSearchParams(location.search);
const id = q.get('scene') ?? 'phone-bench';
const start = Object.fromEntries(Object.entries(SCENE_INFO[id]?.objects ?? {}).map(([k, o]) => [k, o.start]));
const state = { ...start, ...(JSON.parse(q.get('state') ?? '{}') as Record<string, string>) };
const view = new SceneView(document.getElementById('c') as HTMLCanvasElement, SCENE_DEFS[id]!, (t) => console.log('tap', t), {
  quality: (q.get('quality') as Quality) ?? 'standard', motion: false,
});
view.apply(state, q.get('holding'));
if (q.get('guide')) view.guide(q.get('guide'));
if (q.get('focus')) view.focus(q.get('focus'));
(window as unknown as { view: SceneView }).view = view;
