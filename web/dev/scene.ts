/**
 * Dev tool (not built): draws one scene so `npm run shots` can photograph it.
 * /dev/scene.html?scene=server-room&quality=cinematic&state={"rack-door":"open"}&yaw=0.3&zoom=1
 */
import { SCENE_INFO } from '@simuwork/core';
import { SCENE_DEFS } from '../src/sim/scenes';
import { SceneView } from '../src/sim/view';
import type { Quality } from '../src/sim/quality';

const q = new URLSearchParams(location.search);
const scene = q.get('scene') ?? 'phone-bench';
const start = Object.fromEntries(Object.entries(SCENE_INFO[scene]?.objects ?? {}).map(([k, o]) => [k, o.start]));
const state = { ...start, ...(JSON.parse(q.get('state') ?? '{}') as Record<string, string>) };
const view = new SceneView(document.getElementById('c') as HTMLCanvasElement, SCENE_DEFS[scene]!, () => undefined, {
  quality: (q.get('quality') ?? 'standard') as Quality, motion: false,
  // C2: the Detailed and Cinematic looks load the scene's models, as in the app.
  loadModel: async (url: string) => {
    const [{ GLTFLoader }, { MeshoptDecoder }] = await Promise.all([import('three/examples/jsm/loaders/GLTFLoader.js'), import('three/examples/jsm/libs/meshopt_decoder.module.js')]);
    return (await new GLTFLoader().setMeshoptDecoder(MeshoptDecoder).loadAsync(url)).scene;
  },
  onFrames: () => { (window as unknown as { shotReady: boolean }).shotReady = true; },
});
view.apply(state, q.get('holding'));
// R1: also show the guide outline or a close-up, for screenshots of the realistic benches.
if (q.get('guide')) view.guide(q.get('guide'));
if (q.get('focus')) view.focus(q.get('focus'));
