import { driver, room, socket, strap, type SceneDef } from '../kit';

/** Laptop and PC Repair: a laptop on an antistatic bench, its charger, and the underside opened up. */
export const laptopBench: SceneDef = {
  id: 'laptop-bench',
  camera: { at: [0, 0.9, 0], height: 1.65, dist: 2.1, narrow: 2.7 },
  light: [-0.1, 1.1, 0.3],
  props: [
    ...room(0xdfe5ea, 0x6b8f71),
    ...socket(),
    // Charger brick and its cable to the laptop.
    {
      s: ['box', 0.14, 0.05, 0.08], id: 'charger', c: 0x22262b, p: [0.7, 0.815, -0.2], when: [{ o: 'charger', is: 'out', p: [0.8, 0.815, 0.35] }],
      kids: [{ s: ['cyl', 0.008, 0.008, 0.5], c: 0x22262b, p: [-0.3, 0, 0.05], r: [0, 0, Math.PI / 2], when: [{ o: 'charger', is: 'out', v: false }] }],
    },
    {
      p: [-0.2, 0.79, -0.05], kids: [
        { s: ['box', 0.6, 0.03, 0.4], c: 0x8a939c, m: 'metal', p: [0, 0.015, 0] },
        { s: ['cyl', 0.012, 0.012, 0.008], id: 'laptop-power', c: 0x9aa5b1, p: [0.25, 0.034, -0.16], when: [{ o: 'laptop-power', is: 'on', c: 0x16a34a }] },
        // The lid hinges at the back edge.
        {
          id: 'laptop-lid', p: [0, 0.03, -0.2], r: [-1.75, 0, 0], when: [{ o: 'laptop-lid', is: 'closed', r: [0, 0, 0] }], kids: [
            { s: ['box', 0.6, 0.015, 0.4], c: 0x8a939c, m: 'metal', p: [0, 0.008, 0.2] },
            { s: ['box', 0.55, 0.004, 0.34], id: 'screen', c: 0x050608, m: 'screen', p: [0, -0.002, 0.2], when: [{ o: 'screen', is: 'ok', c: 0x1d6fe0, glow: 0x0a2550 }, { o: 'screen', is: 'error', c: 0x1d3fa0, glow: 0x101860 }] },
          ],
        },
      ],
    },
    // The bottom cover, and the board under it once it is off.
    { s: ['box', 0.56, 0.01, 0.36], id: 'bottom-panel', c: 0x5b6470, m: 'metal', p: [-0.2, 0.795, 0.45], when: [{ o: 'bottom-panel', is: 'open', p: [0.45, 0.795, 0.38], r: [0, 0.4, 0] }] },
    {
      p: [-0.2, 0.8, 0.45], v: false, when: [{ o: 'bottom-panel', is: 'open', v: true }], kids: [
        { s: ['box', 0.54, 0.008, 0.34], c: 0x1f5f3a, m: 'board' },
        { s: ['box', 0.22, 0.02, 0.14], id: 'battery', c: 0x2b3138, p: [-0.12, 0.014, 0.06] },
        { s: ['box', 0.04, 0.012, 0.025], id: 'battery', c: 0xf5f5f5, p: [-0.12, 0.012, -0.03], when: [{ o: 'battery', is: 'disconnected', p: [-0.12, 0.03, -0.06] }] },
        { s: ['box', 0.03, 0.012, 0.025], id: 'm2-slot', c: 0x111111, p: [0.08, 0.01, -0.06] },
        { s: ['box', 0.16, 0.006, 0.022], id: 'ssd-old', c: 0x7a1f1f, m: 'board', p: [0.17, 0.012, -0.06], when: [{ o: 'ssd-old', is: 'out', v: false }] },
        { s: ['box', 0.16, 0.006, 0.022], id: 'ssd-new', c: 0x1e5fa8, m: 'board', p: [0.17, 0.012, -0.06], v: false, when: [{ o: 'ssd-new', is: 'in', v: true }] },
      ],
    },
    { s: ['box', 0.16, 0.006, 0.022], id: 'ssd-new', c: 0x1e5fa8, m: 'board', p: [0.35, 0.795, 0.05], when: [{ o: 'ssd-new', is: 'in', v: false }] },
    { s: ['box', 0.08, 0.03, 0.14], id: 'multimeter', c: 0xf2c200, p: [0.6, 0.805, 0.25], kids: [{ s: ['box', 0.06, 0.004, 0.04], c: 0x0b3d2c, p: [0, 0.016, -0.03] }] },
    strap(0.9, 0.1),
    driver(0.1, 0.4, 0x2563eb),
  ],
};
