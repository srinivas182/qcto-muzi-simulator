import type { SceneDef } from '../kit';

/**
 * C4: each 3D scene's definition in its own small file, loaded when that scene opens, so the 3D view's code stays
 * the same size however many scenes there are. (The app's 3D page and the tests still import them all at once.)
 */
const LOADERS: Record<string, () => Promise<SceneDef>> = {
  'pc-bench': () => import('./pc-bench').then((m) => m.pcBench),
  'laptop-bench': () => import('./laptop-bench').then((m) => m.laptopBench),
  'phone-bench': () => import('./phone-bench').then((m) => m.phoneBench),
  'robot-cell': () => import('./robot-cell').then((m) => m.robotCell),
  'server-room': () => import('./server-room').then((m) => m.serverRoom),
  'drone-bench': () => import('./drone-bench').then((m) => m.droneBench),
  'net-corner': () => import('./net-corner').then((m) => m.netCorner),
};

export const SCENE_IDS = Object.keys(LOADERS);

export function loadSceneDef(id: string): Promise<SceneDef | undefined> {
  const load = LOADERS[id];
  return load ? load() : Promise.resolve(undefined);
}
