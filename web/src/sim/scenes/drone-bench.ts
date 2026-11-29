import { driver, room, type PropNode, type SceneDef } from '../kit';

const arm = (x: number, z: number, damaged: boolean): PropNode => ({
  p: [x, 0.02, z], kids: [
    { s: ['box', 0.03, 0.015, 0.03], c: 0x1f2937 },
    { s: ['cyl', 0.02, 0.02, 0.03], id: damaged ? 'motor-mount' : undefined, c: 0x374151, m: 'metal', p: [0, 0.02, 0] },
    ...(damaged
      ? [
        { s: ['box', 0.22, 0.003, 0.025], id: 'prop-damaged', c: 0x9ca3af, p: [0, 0.04, 0], when: [{ o: 'prop-damaged', is: 'off', v: false }] },
        { s: ['box', 0.24, 0.003, 0.025], id: 'prop-new', c: 0x111827, p: [0, 0.04, 0], v: false, when: [{ o: 'prop-new', is: 'in', v: true }] },
      ] satisfies PropNode[]
      : [{ s: ['box', 0.24, 0.003, 0.025], c: 0x111827, p: [0, 0.04, 0] }] satisfies PropNode[]),
  ],
});

/** Drone Piloting and Repairs: a quadcopter on the bench, its LiPo battery, a fire-safe bag and the pre-flight checklist. */
export const droneBench: SceneDef = {
  id: 'drone-bench',
  camera: { at: [0, 0.85, 0], height: 1.6, dist: 1.9, narrow: 2.5 },
  light: [0, 1.1, 0.2],
  props: [
    ...room(0xdde3e8, 0x8b6f4e),
    {
      p: [-0.1, 0.8, 0], r: [0, 0.4, 0], kids: [
        { s: ['box', 0.16, 0.05, 0.22], c: 0x374151, p: [0, 0.025, 0] },
        { s: ['box', 0.5, 0.012, 0.025], c: 0x1f2937, p: [0, 0.03, 0], r: [0, 0.78, 0] },
        { s: ['box', 0.5, 0.012, 0.025], c: 0x1f2937, p: [0, 0.03, 0], r: [0, -0.78, 0] },
        arm(0.18, 0.18, true), arm(-0.18, 0.18, false), arm(0.18, -0.18, false), arm(-0.18, -0.18, false),
        { s: ['box', 0.1, 0.035, 0.14], id: 'battery', c: 0x2563eb, p: [0, 0.068, 0], when: [{ o: 'battery', is: ['out', 'bag'], v: false }] },
        { s: ['cyl', 0.012, 0.012, 0.01], id: 'drone-power', c: 0x9aa5b1, p: [0.06, 0.055, 0.1], when: [{ o: 'drone-power', is: 'on', c: 0x16a34a }] },
        { s: ['sphere', 0.012], id: 'status', c: 0x4b5563, p: [0, 0.04, 0.115], when: [{ o: 'status', is: 'ok', c: 0x16a34a, glow: 0x0a3a14 }, { o: 'status', is: 'warn', c: 0xdc2626, glow: 0x3a0a0a }, { o: 'status', is: 'calibrate', c: 0xf59e0b, glow: 0x3a2a00 }] },
        { s: ['box', 0.06, 0.04, 0.05], c: 0x111827, p: [0, -0.01, 0.12] },
        { s: ['box', 0.09, 0.015, 0.03], id: 'gimbal-clamp', c: 0xf97316, p: [0, -0.035, 0.12], when: [{ o: 'gimbal-clamp', is: 'off', v: false }] },
      ],
    },
    { s: ['box', 0.24, 0.003, 0.025], id: 'prop-new', c: 0x111827, p: [0.45, 0.795, 0.25], when: [{ o: 'prop-new', is: 'in', v: false }] },
    {
      s: ['box', 0.2, 0.08, 0.14], id: 'lipo-bag', c: 0xdc2626, m: 'fabric', p: [0.6, 0.83, -0.2], when: [{ o: 'lipo-bag', is: 'full', c: 0x991b1b }], kids: [
        { s: ['box', 0.1, 0.035, 0.14], id: 'battery', c: 0x2563eb, p: [0, 0.06, 0], v: false, when: [{ o: 'battery', is: 'bag', v: true }] },
      ],
    },
    { s: ['box', 0.1, 0.035, 0.14], id: 'battery', c: 0x2563eb, p: [0.3, 0.81, -0.25], v: false, when: [{ o: 'battery', is: 'out', v: true }] },
    {
      s: ['box', 0.2, 0.04, 0.12], id: 'controller', c: 0x1f2937, p: [-0.6, 0.81, 0.25], kids: [
        { s: ['box', 0.08, 0.003, 0.05], id: 'controller', c: 0x050608, m: 'screen', p: [0, 0.022, -0.02], when: [{ o: 'controller', is: 'on', c: 0x1d6fe0, glow: 0x0a2550 }] },
        { s: ['cyl', 0.006, 0.006, 0.03], c: 0x6b7280, p: [-0.06, 0.035, 0.03] },
        { s: ['cyl', 0.006, 0.006, 0.03], c: 0x6b7280, p: [0.06, 0.035, 0.03] },
      ],
    },
    { s: ['box', 0.16, 0.006, 0.22], id: 'checklist', c: 0xf8fafc, m: 'paint', p: [-0.6, 0.795, -0.15], when: [{ o: 'checklist', is: 'done', c: 0xbbf7d0 }] },
    driver(0.2, 0.4, 0x7c3aed),
  ],
};
