import { driver, room, type PropNode, type SceneDef } from '../kit';

/**
 * Drone Piloting and Repairs (rebuilt in Sprint C1.5): the pre-flight bench of a survey team. A quadcopter with its
 * camera gimbal, GPS mast, arm lights and landing legs sits in its open field case. Around it: the flight battery
 * (it puffs up when swollen), a spare, a fire-safe LiPo bag, the controller, a tablet with the airspace map, a wind
 * meter, the checklist and the flight log.
 */
const blade = (rot: number, c: number, id?: string): PropNode => ({ s: ['box', 0.13, 0.004, 0.022], c, ...(id ? { id } : {}), p: [0.065 * Math.cos(rot), 0, -0.065 * Math.sin(rot)], r: [0, rot, 0.05] });

/** One arm: boom, motor bell, a two-blade propeller and the arm light. The front-right prop can be chipped. */
const arm = (x: number, z: number, light: number, chipped = false): PropNode => ({
  p: [x, 0.04, z], kids: [
    { s: ['cyl', 0.024, 0.026, 0.03], c: 0x1f2937, m: 'metal', p: [0, 0.01, 0], ...(chipped ? { id: 'motor-mount' } : {}) },
    { s: ['cyl', 0.018, 0.018, 0.012], c: 0xb91c1c, m: 'metal', p: [0, 0.03, 0] },
    { s: ['box', 0.02, 0.008, 0.02], c: light, glow: light === 0xef4444 ? 0x7a0a0a : 0x0b5d26, p: [0, -0.012, 0.02] },
    ...(chipped
      ? [
        { p: [0, 0.04, 0], when: [{ o: 'prop-damaged', is: 'off', v: false }], kids: [blade(0.4, 0x6b7280, 'prop-damaged'), { ...blade(0.4 + Math.PI, 0x6b7280, 'prop-damaged'), s: ['box', 0.09, 0.004, 0.022] }, { s: ['box', 0.02, 0.006, 0.01], c: 0xfbbf24, p: [-0.1, 0.002, 0.04], id: 'prop-damaged' }] },
        { p: [0, 0.04, 0], v: false, when: [{ o: 'prop-new', is: 'in', v: true }], kids: [blade(0.4, 0x111827, 'prop-new'), blade(0.4 + Math.PI, 0x111827, 'prop-new')] },
      ] satisfies PropNode[]
      : [{ p: [0, 0.04, 0], kids: [blade(1.1, 0x111827), blade(1.1 + Math.PI, 0x111827)] }] satisfies PropNode[]),
  ],
});

/** A LiPo pack: flat when healthy; the flight battery puffs up when its cells are swollen. */
const lipo = (id: string, c: number): PropNode[] => [
  { s: ['box', 0.1, 0.035, 0.15], id, c, m: 'plastic', ...(id === 'battery' ? { when: [{ o: 'cells', is: 'swollen', v: false }] } : {}) },
  ...(id === 'battery' ? [{ s: ['sphere', 0.062] as PropNode['s'], id, c, m: 'plastic' as const, v: false, when: [{ o: 'cells', is: 'swollen', v: true }] }] : []),
  // The label strip: on the flight battery it stands for its cells (shown, not touched).
  { s: ['box', 0.08, 0.004, 0.02], c: 0x111827, p: [0, 0.02, 0.05], ...(id === 'battery' ? { id: 'cells' } : {}) },
];

export const droneBench: SceneDef = {
  id: 'drone-bench',
  camera: { at: [0, 0.85, 0.05], height: 1.55, dist: 1.85, narrow: 2.4 },
  light: [0, 1.1, 0.2],
  background: 0xdde6ee,
  props: [
    ...room(0xdde3e8, 0x8b6f4e),
    // A window onto the field behind the bench: sky and the farm.
    { s: ['box', 1.4, 0.7, 0.02], c: 0x9cc9ec, m: 'glass', glow: 0x1d3a55, p: [0.2, 1.45, -0.6] },
    { s: ['box', 1.4, 0.18, 0.025], c: 0x6b8e3d, p: [0.2, 1.18, -0.595] },
    { s: ['box', 1.46, 0.04, 0.05], c: 0xf1f5f9, p: [0.2, 1.1, -0.59] },
    // The open field case with its foam.
    { s: ['box', 0.8, 0.08, 0.62], c: 0x1f2937, m: 'plastic', p: [-0.05, 0.8, 0.02] },
    { s: ['box', 0.74, 0.02, 0.56], c: 0x374151, m: 'fabric', p: [-0.05, 0.85, 0.02] },
    { s: ['box', 0.8, 0.62, 0.05], c: 0x1f2937, m: 'plastic', p: [-0.05, 1.1, -0.3], r: [-0.15, 0, 0] },

    // The drone.
    {
      p: [-0.05, 0.88, 0.02], r: [0, 0.3, 0], kids: [
        { s: ['box', 0.17, 0.06, 0.24], c: 0xe5e7eb, m: 'plastic', p: [0, 0.035, 0] },
        { s: ['box', 0.15, 0.02, 0.2], c: 0x9ca3af, m: 'plastic', p: [0, 0.075, -0.01] },
        { s: ['cyl', 0.022, 0.022, 0.02], c: 0xf8fafc, p: [0, 0.095, -0.06] }, // GPS mast
        ...[[0.19, 0.19], [-0.19, 0.19], [0.19, -0.19], [-0.19, -0.19]].map(([x, z]): PropNode => ({ s: ['box', 0.27, 0.016, 0.026], c: 0xd1d5db, p: [x! / 2, 0.04, z! / 2], r: [0, Math.atan2(-z!, x!), 0] })),
        arm(0.19, 0.19, 0xef4444, true), arm(-0.19, 0.19, 0xef4444), arm(0.19, -0.19, 0x22c55e), arm(-0.19, -0.19, 0x22c55e),
        ...[-0.07, 0.07].map((x): PropNode => ({ s: ['box', 0.012, 0.05, 0.14], c: 0x9ca3af, p: [x, -0.02, 0] })), // landing legs
        // The flight battery slides into the top; a swollen one sits proud and puffed.
        { p: [0, 0.06, 0.02], when: [{ o: 'battery', is: ['out', 'bag'], v: false }], kids: lipo('battery', 0x2563eb) },
        { p: [0, 0.06, 0.02], v: false, when: [{ o: 'battery-new', is: 'in', v: true }], kids: lipo('battery-new', 0x16a34a) },
        { s: ['box', 0.11, 0.006, 0.16], id: 'bay', c: 0x111827, p: [0, 0.067, 0.02] },
        { s: ['cyl', 0.012, 0.012, 0.01], id: 'drone-power', c: 0x9aa5b1, p: [0.06, 0.068, 0.1], when: [{ o: 'drone-power', is: 'on', c: 0x16a34a, glow: 0x0b5d26 }] },
        { s: ['sphere', 0.014], id: 'status', c: 0x4b5563, p: [0, 0.05, 0.125], when: [{ o: 'status', is: 'ok', c: 0x16a34a, glow: 0x0a3a14 }, { o: 'status', is: 'warn', c: 0xdc2626, glow: 0x3a0a0a }, { o: 'status', is: 'calibrate', c: 0xf59e0b, glow: 0x5a3a00 }] },
        // Camera on its gimbal, with the orange transport clamp.
        { s: ['box', 0.06, 0.05, 0.05], c: 0x111827, p: [0, -0.005, 0.135] },
        { s: ['cyl', 0.016, 0.016, 0.01], c: 0x1e3a8a, m: 'glass', p: [0, -0.005, 0.162], r: [Math.PI / 2, 0, 0] },
        { s: ['box', 0.09, 0.02, 0.035], id: 'gimbal-clamp', c: 0xf97316, p: [0, -0.04, 0.135], when: [{ o: 'gimbal-clamp', is: 'off', p: [0.45, -0.07, 0.25], r: [0, 0.8, 0] }] },
      ],
    },

    // New propeller pair, battery charger, spare battery and the fire-safe bag.
    { p: [0.45, 0.8, 0.3], when: [{ o: 'prop-new', is: 'in', v: false }], kids: [blade(0.3, 0x111827, 'prop-new'), blade(0.3 + Math.PI, 0x111827, 'prop-new')] },
    { p: [0.52, 0.81, -0.02], when: [{ o: 'battery-new', is: 'in', v: false }], kids: lipo('battery-new', 0x16a34a) },
    {
      s: ['box', 0.22, 0.08, 0.16], id: 'lipo-bag', c: 0xdc2626, m: 'fabric', p: [0.68, 0.835, -0.3], when: [{ o: 'lipo-bag', is: 'full', c: 0x991b1b }], kids: [
        { s: ['box', 0.2, 0.02, 0.02], c: 0x111827, p: [0, 0.03, 0.08] },
        { p: [0, 0.07, 0], v: false, when: [{ o: 'battery', is: 'bag', v: true }], kids: lipo('battery', 0x2563eb) },
      ],
    },
    { p: [0.3, 0.81, -0.3], v: false, when: [{ o: 'battery', is: 'out', v: true }], kids: lipo('battery', 0x2563eb) },

    // Controller, tablet with the airspace map, wind meter, checklist and flight log.
    {
      s: ['box', 0.22, 0.04, 0.13], id: 'controller', c: 0x1f2937, p: [-0.62, 0.81, 0.28], r: [0, 0.2, 0], kids: [
        { s: ['box', 0.1, 0.003, 0.06], id: 'controller', c: 0x050608, m: 'screen', p: [0, 0.022, -0.02], when: [{ o: 'controller', is: 'on', c: 0x1d6fe0, glow: 0x0a2550 }] },
        { s: ['cyl', 0.007, 0.007, 0.03], c: 0x6b7280, p: [-0.07, 0.035, 0.03] },
        { s: ['cyl', 0.007, 0.007, 0.03], c: 0x6b7280, p: [0.07, 0.035, 0.03] },
        { s: ['box', 0.012, 0.08, 0.012], c: 0x111827, p: [-0.09, 0.05, -0.06], r: [0.4, 0, 0] },
        { s: ['box', 0.012, 0.08, 0.012], c: 0x111827, p: [0.09, 0.05, -0.06], r: [0.4, 0, 0] },
      ],
    },
    {
      s: ['box', 0.26, 0.012, 0.18], id: 'map', c: 0x111827, p: [-0.62, 0.8, -0.05], r: [0, -0.2, 0], kids: [
        { s: ['box', 0.24, 0.002, 0.16], id: 'map', c: 0x050608, m: 'screen', p: [0, 0.007, 0], when: [{ o: 'map', is: 'checked', c: 0x65a30d, glow: 0x1a3a0a }] },
        // The airspace layers: the airfield's controlled zone in red, the survey area in blue.
        { s: ['cyl', 0.045, 0.045, 0.002], c: 0xdc2626, glow: 0x5a0a0a, see: 0.3, p: [0.07, 0.009, -0.04], v: false, when: [{ o: 'map', is: 'checked', v: true }] },
        { s: ['box', 0.07, 0.002, 0.05], c: 0x2563eb, glow: 0x0a1a5a, p: [-0.06, 0.009, 0.03], v: false, when: [{ o: 'map', is: 'checked', v: true }] },
      ],
    },
    {
      s: ['box', 0.05, 0.1, 0.03], id: 'wind', c: 0xf59e0b, p: [-0.42, 0.845, 0.42], kids: [
        { s: ['cyl', 0.03, 0.03, 0.01], c: 0x111827, p: [0, 0.07, 0] },
        { s: ['box', 0.035, 0.02, 0.002], c: 0x050608, m: 'screen', p: [0, 0.01, 0.016], when: [{ o: 'wind', is: 'read', c: 0x84cc16, glow: 0x1a3a0a }] },
      ],
    },
    { s: ['box', 0.16, 0.006, 0.22], id: 'checklist', c: 0xf8fafc, m: 'paint', p: [0.35, 0.795, 0.38], r: [0, 0.2, 0], when: [{ o: 'checklist', is: 'done', c: 0xbbf7d0 }] },
    { s: ['box', 0.16, 0.02, 0.22], id: 'logbook', c: 0x7c2d12, p: [0.75, 0.8, 0.25], when: [{ o: 'logbook', is: 'written', c: 0x166534 }] },
    driver(0.15, 0.48, 0x7c3aed),
  ],
};
