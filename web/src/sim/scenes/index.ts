import type { SceneDef } from '../kit';
import { droneBench } from './drone-bench';
import { laptopBench } from './laptop-bench';
import { netCorner } from './net-corner';
import { pcBench } from './pc-bench';
import { phoneBench } from './phone-bench';
import { robotCell } from './robot-cell';
import { serverRoom } from './server-room';

/** Every 3D scene (loaded only with the 3D view). Objects and labels live in @simuwork/core SCENE_INFO. */
export const SCENE_DEFS: Record<string, SceneDef> = {
  'pc-bench': pcBench, 'laptop-bench': laptopBench, 'phone-bench': phoneBench, 'robot-cell': robotCell, 'server-room': serverRoom, 'drone-bench': droneBench, 'net-corner': netCorner,
};
