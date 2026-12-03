import { type PropNode, type SceneDef, type Vec } from '../kit';

/**
 * Robotics (rebuilt in Sprint C1.4): a pick-and-place cell on a factory floor. A six-axis robot inside a mesh fence
 * lifts parts off a conveyor; a light curtain guards the conveyor opening; a guard door with an interlock; a control
 * cabinet with the main isolator, emergency stop, status lamp and HMI; a lock-out station with personal padlocks
 * and danger tags; and a work table with the teach pendant, a voltage tester and new gripper fingers.
 *
 * The robot's pose tells you its state: swung over the conveyor while running, parked and still when stopped.
 */
const CELL: Vec = [0, 0, -0.55];
const yellow = 0xfacc15;

const post = (x: number, z: number): PropNode => ({ s: ['box', 0.05, 1.6, 0.05], c: yellow, m: 'paint', p: [x, 0.8, z] });
/** A mesh fence panel from (x1, z1) to (x2, z2), see-through so the robot is always visible. */
const panel = (x1: number, z1: number, x2: number, z2: number): PropNode => ({
  s: ['box', Math.hypot(x2 - x1, z2 - z1), 1.4, 0.012], c: 0x374151, see: 0.82, m: 'metal',
  p: [(x1 + x2) / 2, 0.85, (z1 + z2) / 2], r: [0, -Math.atan2(z2 - z1, x2 - x1), 0],
});

/** A box on the conveyor. */
const part = (x: number): PropNode => ({ s: ['box', 0.12, 0.08, 0.12], c: 0xc2894b, m: 'paint', p: [x, 0.79, 0.15 + CELL[2]] });

export const robotCell: SceneDef = {
  id: 'robot-cell',
  camera: { at: [-0.35, 0.85, 0.1], height: 2.2, dist: 3.6, narrow: 4.4 },
  light: [0, 1.6, -0.3],
  background: 0xe5e9ee,
  props: [
    // Factory floor with walkway markings.
    { s: ['box', 6, 0.02, 4.5], c: 0x8f98a3, m: 'paint', p: [0, -0.01, -0.5] },
    { s: ['box', 6, 0.004, 0.08], c: yellow, p: [0, 0.002, 0.62] },
    ...[-2.4, -1.6, -0.8, 0, 0.8, 1.6, 2.4].map((x): PropNode => ({ s: ['box', 0.35, 0.005, 0.08], c: 0x111827, p: [x, 0.003, 0.62], r: [0, 0.6, 0] })),
    { s: ['box', 6, 3, 0.05], c: 0xd5dbe2, m: 'paint', p: [0, 1.5, -2.4] },
    { s: ['box', 0.9, 0.5, 0.02], c: 0x1d4ed8, p: [1.4, 2.0, -2.37] }, // safety board on the wall
    { s: ['box', 0.7, 0.06, 0.01], c: 0xffffff, p: [1.4, 2.12, -2.355] },

    // The fence around the cell, open at the conveyor (left) where the light curtain is.
    post(-1.15, 0.5), post(0.65, 0.5), post(1.2, 0.5), post(1.2, -1.6), post(-1.15, -1.6),
    panel(-1.15, 0.5, 0.65, 0.5), panel(1.2, 0.5, 1.2, -1.6), panel(1.2, -1.6, -1.15, -1.6),
    panel(-1.15, 0.5, -1.15, -0.2), panel(-1.15, -0.9, -1.15, -1.6),
    {
      s: ['box', 0.55, 1.4, 0.03], id: 'guard-door', c: 0x374151, see: 0.75, m: 'metal', p: [0.93, 0.85, 0.5], t: 700,
      when: [{ o: 'guard-door', is: 'open', p: [1.45, 0.85, 0.75], r: [0, 1.3, 0] }],
      kids: [
        { s: ['box', 0.55, 0.04, 0.04], c: yellow, m: 'paint', p: [0, 0.7, 0] },
        { s: ['box', 0.03, 0.15, 0.04], c: 0x9ca3af, m: 'chrome', p: [-0.22, 0, 0.03] },
      ],
    },
    { s: ['box', 0.06, 0.08, 0.05], c: 0xdc2626, p: [0.66, 1.0, 0.53] }, // the door interlock

    // Light curtain posts at the conveyor opening; the beams show while it is armed.
    { s: ['box', 0.04, 1.0, 0.04], c: 0x111827, p: [-1.15, 0.5, -0.2] },
    { s: ['box', 0.04, 1.0, 0.04], c: 0x111827, p: [-1.15, 0.5, -0.9] },
    ...[0.3, 0.5, 0.7, 0.9].map((y): PropNode => ({ s: ['box', 0.004, 0.004, 0.68], c: 0xef4444, glow: 0x7a0a0a, see: 0.4, p: [-1.15, y, -0.55], when: [{ o: 'isolator', is: 'off', v: false }] })),

    // Conveyor running into the cell with parts on it.
    { s: ['box', 2.2, 0.06, 0.4], c: 0x1f2937, m: 'rubber', p: [-1.0, 0.72, CELL[2] + 0.15] },
    { s: ['box', 2.2, 0.05, 0.03], c: 0x9ca3af, m: 'metal', p: [-1.0, 0.72, CELL[2] - 0.06] },
    { s: ['box', 2.2, 0.05, 0.03], c: 0x9ca3af, m: 'metal', p: [-1.0, 0.72, CELL[2] + 0.36] },
    ...[-1.8, -1.2, -0.6].map((x): PropNode => ({ s: ['box', 0.05, 0.7, 0.05], c: 0x6b7280, m: 'metal', p: [x, 0.35, CELL[2] + 0.15] })),
    part(-1.7), part(-1.25), part(-0.75),
    // The part-present sensor on its bracket at the pick point; knocked askew in one cause.
    {
      p: [-0.38, 0.86, CELL[2] - 0.06], kids: [
        { s: ['box', 0.03, 0.12, 0.03], c: 0x9ca3af, m: 'metal' },
        {
          s: ['cyl', 0.018, 0.018, 0.07], id: 'sensor', c: 0x2563eb, p: [0, 0.03, 0.04], r: [Math.PI / 2, 0, 0], when: [{ o: 'sensor', is: 'misaligned', r: [Math.PI / 2, 0, 0.9], c: 0xf59e0b }],
          kids: [{ s: ['cyl', 0.008, 0.008, 0.01], id: 'sensor', c: 0x16a34a, glow: 0x0b5d26, p: [0, 0.04, 0], when: [{ o: 'sensor', is: 'misaligned', c: 0x6b7280, glow: 0 }] }],
        },
      ],
    },
    // Pallet the robot places parts on.
    { s: ['box', 0.6, 0.1, 0.6], c: 0x9a6b3f, m: 'wood', p: [0.55, 0.05, CELL[2] - 0.4] },

    // The six-axis robot: plinth, turret, upper arm, forearm, wrist and gripper. Running, it swings to the conveyor.
    { s: ['box', 0.5, 0.3, 0.5], c: 0x4b5563, m: 'metal', p: [CELL[0], 0.15, CELL[2]] },
    {
      p: [CELL[0], 0.3, CELL[2]], r: [0, 1.1, 0], t: 900, when: [{ o: 'arm', is: ['stopped', 'slow'], r: [0, 0.2, 0] }, { o: 'arm', is: 'slow', r: [0, 0.7, 0] }], kids: [
        { s: ['cyl', 0.2, 0.24, 0.22], id: 'arm', c: 0xf97316, m: 'paint', p: [0, 0.11, 0] },
        { s: ['cyl', 0.12, 0.12, 0.3], id: 'arm', c: 0x1f2937, m: 'metal', p: [0, 0.32, 0], r: [Math.PI / 2, 0, 0] },
        {
          p: [0, 0.32, 0], r: [0, 0, 0.35], t: 900, when: [{ o: 'arm', is: 'stopped', r: [0, 0, 0.1] }], kids: [
            { s: ['box', 0.16, 0.75, 0.16], id: 'arm', c: 0xf97316, m: 'paint', p: [0, 0.37, 0] },
            {
              p: [0, 0.75, 0], r: [0, 0, -1.9], t: 900, when: [{ o: 'arm', is: 'stopped', r: [0, 0, -1.4] }], kids: [
                { s: ['cyl', 0.09, 0.09, 0.22], id: 'arm', c: 0x1f2937, m: 'metal', r: [Math.PI / 2, 0, 0] },
                { s: ['box', 0.12, 0.65, 0.12], id: 'arm', c: 0xfb923c, m: 'paint', p: [0, 0.33, 0] },
                {
                  p: [0, 0.68, 0], r: [0, 0, 0.6], kids: [
                    { s: ['cyl', 0.06, 0.06, 0.1], id: 'arm', c: 0x374151, m: 'metal' },
                    { s: ['box', 0.12, 0.04, 0.08], id: 'gripper', c: 0x6b7280, m: 'metal', p: [0, 0.07, 0] },
                    // The fingers: brown and chewed when worn, steel when new.
                    { s: ['box', 0.025, 0.1, 0.05], id: 'gripper', c: 0x8b5a2b, m: 'rubber', p: [0.045, 0.13, 0], when: [{ o: 'gripper', is: 'new', c: 0x475569 }] },
                    { s: ['box', 0.025, 0.1, 0.05], id: 'gripper', c: 0x8b5a2b, m: 'rubber', p: [-0.045, 0.13, 0], when: [{ o: 'gripper', is: 'new', c: 0x475569 }] },
                  ],
                },
              ],
            },
          ],
        },
      ],
    },

    // Control cabinet outside the fence: isolator, emergency stop, status tower and HMI.
    {
      p: [-1.5, 0, 1.0], r: [0, 0.35, 0], kids: [
        { s: ['box', 0.6, 1.3, 0.35], c: 0xd1d5db, m: 'metal', p: [0, 0.65, 0] },
        { s: ['box', 0.36, 0.22, 0.01], c: 0x0f172a, m: 'screen', glow: 0x0a1a40, p: [0, 1.05, 0.18], when: [{ o: 'isolator', is: 'off', glow: 0, c: 0x050608 }, { o: 'lamp', is: 'red', c: 0x7f1d1d, glow: 0x3a0a0a }] }, // HMI
        { s: ['box', 0.16, 0.16, 0.04], c: yellow, p: [0.12, 0.72, 0.19] },
        { s: ['box', 0.05, 0.16, 0.06], id: 'isolator', c: 0xdc2626, p: [0.12, 0.72, 0.22], t: 300, when: [{ o: 'isolator', is: 'off', r: [0, 0, Math.PI / 2] }] },
        {
          id: 'padlock', p: [0.12, 0.61, 0.24], v: false, when: [{ o: 'padlock', is: 'on', v: true }], kids: [
            { s: ['box', 0.05, 0.05, 0.02], id: 'padlock', c: 0xdc2626, m: 'metal' },
            { s: ['torus', 0.018, 0.005], id: 'padlock', c: 0xd1d5db, m: 'chrome', p: [0, 0.035, 0] },
          ],
        },
        { s: ['box', 0.07, 0.11, 0.004], id: 'tag', c: 0xdc2626, p: [0.2, 0.55, 0.24], r: [0, 0, 0.15], v: false, when: [{ o: 'tag', is: 'on', v: true }], kids: [{ s: ['box', 0.05, 0.02, 0.002], c: 0xffffff, p: [0, 0.03, 0.003] }] },
        { s: ['box', 0.12, 0.12, 0.06], c: yellow, p: [-0.15, 0.72, 0.2] },
        { s: ['cyl', 0.045, 0.05, 0.05], id: 'estop', c: 0xdc2626, p: [-0.15, 0.72, 0.25], r: [Math.PI / 2, 0, 0], t: 200, when: [{ o: 'estop', is: 'pressed', p: [-0.15, 0.72, 0.235], c: 0x991b1b }] },
        // Status tower: green running, amber manual, red stopped.
        { s: ['cyl', 0.015, 0.015, 0.3], c: 0x6b7280, p: [0.22, 1.45, 0] },
        { s: ['cyl', 0.04, 0.04, 0.07], id: 'lamp', c: 0x166534, glow: 0x0b6b2b, p: [0.22, 1.64, 0], when: [{ o: 'lamp', is: ['red', 'amber', 'off'], c: 0x14532d, glow: 0 }] },
        { s: ['cyl', 0.04, 0.04, 0.07], c: 0x78350f, p: [0.22, 1.71, 0], when: [{ o: 'lamp', is: 'amber', c: 0xf59e0b, glow: 0x7a4a00 }] },
        { s: ['cyl', 0.04, 0.04, 0.07], c: 0x7f1d1d, p: [0.22, 1.78, 0], when: [{ o: 'lamp', is: 'red', c: 0xef4444, glow: 0x7a0a0a }] },
      ],
    },
    // Lock-out station on its post: spare locks and tags.
    { s: ['box', 0.06, 1.4, 0.06], c: 0x6b7280, m: 'metal', p: [-2.15, 0.7, 0.45] },
    { s: ['box', 0.4, 0.5, 0.03], c: 0xdc2626, p: [-2.15, 1.3, 0.49] },
    ...[-0.12, 0, 0.12].map((x): PropNode => ({ s: ['box', 0.05, 0.05, 0.02], c: 0xfacc15, m: 'metal', p: [-2.15 + x, 1.25, 0.51] })),

    // Work table outside the fence: the pendant, tester, padlock and tag to use, new fingers, logbook, glasses.
    { s: ['box', 1.2, 0.05, 0.6], c: 0x94a3b8, m: 'metal', p: [0.15, 0.85, 1.2] },
    ...[[-0.4, 0.95], [0.7, 0.95], [-0.4, 1.45], [0.7, 1.45]].map(([x, z]): PropNode => ({ s: ['box', 0.04, 0.85, 0.04], c: 0x64748b, m: 'metal', p: [x!, 0.42, z!] })),
    {
      id: 'padlock', p: [-0.3, 0.9, 1.1], when: [{ o: 'padlock', is: 'on', v: false }], kids: [
        { s: ['box', 0.05, 0.05, 0.02], id: 'padlock', c: 0xdc2626, m: 'metal', r: [-Math.PI / 2, 0, 0] },
        { s: ['torus', 0.018, 0.005], id: 'padlock', c: 0xd1d5db, m: 'chrome', p: [0, 0.01, -0.035], r: [-Math.PI / 2, 0, 0] },
      ],
    },
    { s: ['box', 0.07, 0.004, 0.11], id: 'tag', c: 0xdc2626, p: [-0.15, 0.878, 1.2], when: [{ o: 'tag', is: 'on', v: false }] },
    { s: ['box', 0.1, 0.03, 0.06], id: 'gripper-new', c: 0x475569, m: 'metal', p: [0.05, 0.89, 1.08], when: [{ o: 'gripper-new', is: 'in', v: false }] },
    { s: ['box', 0.06, 0.03, 0.14], id: 'tester', c: 0xf2c200, p: [0.25, 0.89, 1.3], when: [{ o: 'tester', is: 'dead', c: 0x16a34a }] },
    {
      s: ['box', 0.2, 0.05, 0.28], id: 'pendant', c: 0x1f2937, p: [0.5, 0.9, 1.15], kids: [
        { s: ['box', 0.15, 0.004, 0.12], id: 'pendant', c: 0x1d6fe0, m: 'screen', glow: 0x0a2550, p: [0, 0.027, -0.05], when: [{ o: 'pendant', is: 'manual', c: 0xf59e0b, glow: 0x3a2a00 }, { o: 'isolator', is: 'off', c: 0x050608, glow: 0 }] },
        { s: ['cyl', 0.02, 0.02, 0.02], c: 0xdc2626, p: [0.06, 0.03, 0.08] },
      ],
    },
    { s: ['box', 0.18, 0.02, 0.24], id: 'logbook', c: 0x1e3a8a, p: [-0.05, 0.885, 1.38], when: [{ o: 'logbook', is: 'written', c: 0x166534 }] },
    { s: ['box', 0.14, 0.03, 0.05], id: 'ppe', c: 0x93c5fd, see: 0.4, p: [0.62, 0.89, 1.38], when: [{ o: 'ppe', is: 'on', v: false }] },
  ],
};
