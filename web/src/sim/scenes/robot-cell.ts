import { type SceneDef } from '../kit';

/** Robotics: a fenced robot cell with its isolator, e-stop and teach pendant, set up for lock-out/tag-out. */
export const robotCell: SceneDef = {
  id: 'robot-cell',
  camera: { at: [0, 0.8, -0.1], height: 2.6, dist: 3.4, narrow: 4.0 },
  light: [0, 1.6, 0],
  background: 0xe5e9ee,
  props: [
    { s: ['box', 5, 0.02, 4], c: 0x9ca3af, m: 'paint', p: [0, 0, -0.5] },
    { s: ['box', 5, 0.006, 0.08], c: 0xfacc15, p: [0, 0.012, 0.55] },
    // Fence with its guard door.
    { s: ['box', 0.05, 1.6, 0.05], c: 0xf59e0b, p: [-1.2, 0.8, 0.5] },
    { s: ['box', 0.05, 1.6, 0.05], c: 0xf59e0b, p: [1.2, 0.8, 0.5] },
    { s: ['box', 1.4, 1.5, 0.02], c: 0xcbd5e1, see: 0.7, p: [-0.45, 0.8, 0.5] }, // clear polycarbonate guard
    { s: ['box', 0.8, 1.5, 0.03], id: 'guard-door', c: 0xfde68a, see: 0.55, p: [0.75, 0.8, 0.5], when: [{ o: 'guard-door', is: 'open', p: [1.35, 0.8, 0.9], r: [0, 1.2, 0] }] },
    // The robot: base, shoulder, forearm and gripper. It swings while running.
    {
      p: [0, 0, -0.5], r: [0, 0.7, 0], when: [{ o: 'arm', is: ['stopped'], r: [0, 0, 0] }], kids: [
        { s: ['cyl', 0.25, 0.3, 0.3], id: 'arm', c: 0xf97316, p: [0, 0.15, 0] },
        { s: ['box', 0.16, 0.9, 0.16], id: 'arm', c: 0xf97316, p: [0, 0.75, 0], r: [0, 0, 0.3] },
        {
          p: [-0.25, 1.15, 0], r: [0, 0, -1.1], kids: [
            { s: ['box', 0.12, 0.7, 0.12], id: 'arm', c: 0xfb923c, p: [0, 0.35, 0] },
            { s: ['box', 0.05, 0.12, 0.03], id: 'gripper', c: 0x8b5a2b, p: [0.04, 0.75, 0], when: [{ o: 'gripper-new', is: 'in', c: 0x475569 }] },
            { s: ['box', 0.05, 0.12, 0.03], id: 'gripper', c: 0x8b5a2b, p: [-0.04, 0.75, 0], when: [{ o: 'gripper-new', is: 'in', c: 0x475569 }] },
          ],
        },
      ],
    },
    // Control cabinet outside the fence: isolator, e-stop and status lamp.
    {
      p: [-1.7, 0, 0.9], kids: [
        { s: ['box', 0.5, 1.2, 0.3], c: 0xd1d5db, m: 'metal', p: [0, 0.6, 0] },
        { s: ['box', 0.12, 0.12, 0.04], c: 0xfacc15, p: [0, 0.9, 0.17] },
        { s: ['box', 0.04, 0.12, 0.05], id: 'isolator', c: 0xdc2626, p: [0, 0.9, 0.2], when: [{ o: 'isolator', is: 'off', r: [0, 0, Math.PI / 2] }] },
        { s: ['torus', 0.03, 0.008], id: 'padlock', c: 0x2563eb, m: 'chrome', p: [0.05, 0.84, 0.22], v: false, when: [{ o: 'padlock', is: 'on', v: true }] },
        { s: ['box', 0.06, 0.1, 0.005], id: 'tag', c: 0xdc2626, p: [0.1, 0.76, 0.22], v: false, when: [{ o: 'tag', is: 'on', v: true }] },
        { s: ['cyl', 0.05, 0.05, 0.04], id: 'estop', c: 0xdc2626, p: [0, 0.6, 0.19], r: [Math.PI / 2, 0, 0], when: [{ o: 'estop', is: 'pressed', p: [0, 0.6, 0.165], c: 0x7f1d1d }] },
        {
          s: ['cyl', 0.04, 0.04, 0.08], id: 'lamp', c: 0x16a34a, glow: 0x0a3a14, p: [0, 1.25, 0],
          when: [{ o: 'lamp', is: 'red', c: 0xdc2626, glow: 0x3a0a0a }, { o: 'lamp', is: 'amber', c: 0xf59e0b, glow: 0x3a2a00 }, { o: 'lamp', is: 'off', c: 0x4b5563, glow: 0 }],
        },
      ],
    },
    // Work table outside the fence with the lock-out kit, spare fingers and the pendant.
    { s: ['box', 1.1, 0.06, 0.55], c: 0x94a3b8, m: 'metal', p: [0.2, 0.75, 1.15] },
    { s: ['torus', 0.03, 0.008], id: 'padlock', c: 0x2563eb, m: 'chrome', p: [-0.1, 0.8, 1.1], r: [Math.PI / 2, 0, 0], when: [{ o: 'padlock', is: 'on', v: false }] },
    { s: ['box', 0.06, 0.1, 0.005], id: 'tag', c: 0xdc2626, p: [0.0, 0.785, 1.2], r: [-Math.PI / 2, 0, 0], when: [{ o: 'tag', is: 'on', v: false }] },
    { s: ['box', 0.1, 0.03, 0.06], id: 'gripper-new', c: 0x475569, p: [0.25, 0.795, 1.1], when: [{ o: 'gripper-new', is: 'in', v: false }] },
    { s: ['box', 0.06, 0.03, 0.12], id: 'tester', c: 0xf2c200, p: [0.45, 0.795, 1.25] },
    {
      s: ['box', 0.16, 0.04, 0.22], id: 'pendant', c: 0x1f2937, p: [0.6, 0.8, 1.05], kids: [
        { s: ['box', 0.12, 0.004, 0.09], id: 'pendant', c: 0x1d6fe0, m: 'screen', glow: 0x0a2550, p: [0, 0.022, -0.04], when: [{ o: 'pendant', is: 'manual', c: 0xf59e0b, glow: 0x3a2a00 }] },
      ],
    },
  ],
};
