import { driver, room, socket, strap, type PropNode, type SceneDef, type Vec } from '../kit';

/**
 * Laptop and PC Repair (rebuilt in Sprint C1.3): a laptop on an antistatic mat. Closing the lid turns it over, so the
 * bottom cover is on top; under the cover are the real parts in their real places: battery, cooling fan and copper
 * heat pipe over the processor, memory and the M.2 drive.
 *
 * The parts under the laptop are placed with `under(x, h, z)`: x and z as seen from above once it is turned over,
 * h the height above the cover side. The whole laptop is one group that turns half a circle about its long axis.
 */
const TOP = 0.79; // the bench top
const LAPTOP: Vec = [-0.12, TOP, 0.02];
/** A point under the laptop, given as it looks once the laptop is turned over. */
const under = (x: number, h: number, z: number): Vec => [-x, -h, z];
/** A point on the bench beside the laptop, in the laptop's own frame once turned over. */
const beside = (x: number, z: number, lift = 0): Vec => [-x, 0.022 - lift, z];

/** A copper heat pipe from the fan to the processor, with the plate that sits on the processor. */
const heatsink: PropNode = {
  id: 'heatsink', p: under(-0.04, 0.016, -0.08), t: 600,
  when: [{ o: 'heatsink', is: 'off', p: beside(-0.28, 0.4, -0.005), r: [0, 0.5, 0] }],
  kids: [
    { s: ['box', 0.2, 0.006, 0.02], id: 'heatsink', c: 0xb87333, m: 'metal', p: [0, 0, 0] },
    { s: ['box', 0.06, 0.006, 0.06], id: 'heatsink', c: 0xc98a4b, m: 'metal', p: [-0.1, 0, 0] },
    { s: ['box', 0.05, 0.004, 0.05], id: 'heatsink', c: 0xd8d2c8, m: 'metal', p: [-0.1, 0.004, 0] },
  ],
};

export const laptopBench: SceneDef = {
  id: 'laptop-bench',
  camera: { at: [0.1, 0.84, 0.05], height: 1.5, dist: 1.6, narrow: 2.2 },
  light: [-0.1, 1.1, 0.3],
  props: [
    ...room(0xdfe5ea, 0xb98b5e),
    { s: ['box', 1.6, 0.004, 0.8], c: 0x2f6f4e, m: 'rubber', p: [0, 0.792, 0.05] }, // antistatic mat
    ...socket(),
    // A pegboard of tools on the wall: the workshop feel.
    { s: ['box', 1.1, 0.5, 0.02], c: 0xd6c3a5, m: 'wood', p: [-0.45, 1.25, -0.6] },
    ...[-0.85, -0.7, -0.55, -0.4, -0.25, -0.1].map((x, i): PropNode => ({ s: ['box', 0.02, 0.18 + (i % 3) * 0.04, 0.02], c: [0xdc2626, 0x2563eb, 0x111827, 0xf59e0b][i % 4]!, p: [x, 1.25, -0.58] })),
    // Charger brick and its cable to the laptop.
    {
      s: ['box', 0.14, 0.04, 0.08], id: 'charger', c: 0x22262b, p: [0.62, 0.815, -0.25], when: [{ o: 'charger', is: 'out', p: [0.75, 0.815, 0.4] }],
      kids: [
        { s: ['cyl', 0.006, 0.006, 0.46], c: 0x22262b, p: [-0.28, -0.01, 0.06], r: [0, 0.2, Math.PI / 2], when: [{ o: 'charger', is: 'out', v: false }] },
        { s: ['box', 0.01, 0.006, 0.006], c: 0xf59e0b, glow: 0x7a4a00, p: [0.07, 0.01, 0], when: [{ o: 'charger', is: 'out', c: 0x4b5563, glow: 0 }] },
      ],
    },

    // The laptop. Closing the lid turns it over (cover side up).
    {
      p: LAPTOP, t: 700, when: [{ o: 'laptop-lid', is: 'closed', p: [LAPTOP[0], TOP + 0.03, LAPTOP[2]], r: [0, 0, Math.PI] }], kids: [
        // The base, keyboard and trackpad.
        { s: ['box', 0.6, 0.03, 0.4], c: 0x9aa3ad, m: 'metal', p: [0, 0.015, 0] },
        { s: ['box', 0.52, 0.003, 0.2], c: 0x1f2328, p: [0, 0.031, -0.05] },
        ...[-0.13, -0.09, -0.05, -0.01, 0.03].map((z): PropNode => ({ s: ['box', 0.5, 0.004, 0.03], c: 0x2b3036, m: 'rubber', p: [0, 0.033, z] })),
        { s: ['box', 0.17, 0.002, 0.09], c: 0x8c949e, m: 'glass', p: [0, 0.031, 0.12] },
        { s: ['cyl', 0.012, 0.012, 0.006], id: 'laptop-power', c: 0x9aa5b1, p: [0.25, 0.033, -0.17], when: [{ o: 'laptop-power', is: 'on', c: 0x16a34a, glow: 0x0b5d26 }] },
        // The lid hinges at the back edge; open, it stands up facing you.
        {
          id: 'laptop-lid', p: [0, 0.03, -0.2], r: [-1.75, 0, 0], when: [{ o: 'laptop-lid', is: 'closed', r: [0, 0, 0] }], kids: [
            { s: ['box', 0.6, 0.012, 0.4], c: 0x9aa3ad, m: 'metal', p: [0, 0.008, 0.2] },
            { s: ['box', 0.06, 0.002, 0.02], c: 0xd1d5db, m: 'chrome', p: [0, 0.015, 0.2] }, // the logo on the back
            {
              s: ['box', 0.55, 0.003, 0.34], id: 'screen', c: 0x050608, m: 'screen', p: [0, 0.001, 0.2],
              when: [{ o: 'screen', is: 'ok', c: 0x2563eb, glow: 0x0a2a7a }, { o: 'screen', is: 'error', c: 0x1d3fa0, glow: 0x101860 }],
              kids: [
                // The temperature gauge in the corner of the desktop: red when hot, green when cool.
                { s: ['box', 0.12, 0.002, 0.03], c: 0x0b1220, p: [0.18, -0.002, -0.13], v: false, when: [{ o: 'screen', is: 'ok', v: true }] },
                { s: ['box', 0.1, 0.002, 0.016], id: 'temp', c: 0xdc2626, glow: 0x7a0a0a, p: [0.18, -0.003, -0.13], v: false, when: [{ o: 'screen', is: 'ok', v: true }, { o: 'temp', is: 'ok', c: 0x16a34a, glow: 0x0b5d26 }, { o: 'screen', is: ['off', 'error'], v: false }] },
                { s: ['box', 0.36, 0.002, 0.03], c: 0x1e293b, p: [0, -0.002, 0.15], v: false, when: [{ o: 'screen', is: 'ok', v: true }] }, // the taskbar
              ],
            },
          ],
        },

        // Under the laptop, seen once it is turned over. The cover is outermost.
        {
          s: ['box', 0.58, 0.005, 0.38], id: 'bottom-panel', c: 0x6b7480, m: 'metal', p: under(0, 0.026, 0), t: 600,
          when: [{ o: 'bottom-panel', is: 'open', p: beside(-0.62, 0.05), r: [0, -0.15, 0] }],
          kids: [
            ...[[-0.26, -0.16], [0.26, -0.16], [-0.26, 0.16], [0.26, 0.16], [0, 0.17]].map(([x, z]): PropNode => ({ s: ['cyl', 0.007, 0.007, 0.004], c: 0x2b2f35, m: 'chrome', p: [x!, -0.004, z!] })),
            ...[-0.15, -0.1, -0.05, 0, 0.05, 0.1].map((x): PropNode => ({ s: ['box', 0.03, 0.004, 0.1], c: 0x4b5563, p: [x, -0.003, -0.08] })), // vents over the fan
          ],
        },
        { s: ['box', 0.56, 0.004, 0.36], c: 0x1f5f3a, m: 'board', p: under(0, 0.004, 0) },
        // Battery and its connector.
        { s: ['box', 0.32, 0.016, 0.12], id: 'battery', c: 0x2b3138, p: under(-0.05, 0.012, 0.11) },
        { s: ['box', 0.32, 0.002, 0.12], c: 0x3f4752, p: under(-0.05, 0.021, 0.11) },
        { s: ['box', 0.04, 0.01, 0.022], id: 'battery', c: 0xf5f5f5, p: under(-0.05, 0.01, 0.035), when: [{ o: 'battery', is: 'disconnected', p: under(-0.05, 0.03, 0.005) }] },
        // The fan: housing, blades, and dust packed in it until it is cleaned. A dead fan is swapped for the new one.
        {
          p: under(-0.19, 0.012, -0.08), v: true, when: [{ o: 'fan', is: 'out', v: false }], kids: [
            { s: ['cyl', 0.052, 0.052, 0.012], id: 'fan', c: 0x111418 },
            ...[0, 1, 2, 3, 4].map((i): PropNode => ({ s: ['box', 0.044, 0.002, 0.012], id: 'fan', c: 0x2b3036, p: [0, -0.007, 0], r: [0, i * 1.256, 0] })),
            { s: ['cyl', 0.046, 0.046, 0.004], id: 'fan', c: 0xb8ab94, m: 'fabric', p: [0, -0.009, 0], when: [{ o: 'fan', is: 'clean', v: false }] },
          ],
        },
        { s: ['box', 0.1, 0.004, 0.1], id: 'fan', c: 0x1f2937, p: under(-0.19, 0.012, -0.08), v: false, when: [{ o: 'fan', is: 'out', v: true }, { o: 'fan-new', is: 'in', v: false }] }, // the empty fan bay
        heatsink,
        // The processor and its paste, seen once the heat pipe is off.
        { s: ['box', 0.045, 0.004, 0.045], c: 0xa8adb4, m: 'chrome', p: under(0.06, 0.008, -0.08) },
        {
          s: ['box', 0.038, 0.002, 0.038], id: 'paste', c: 0x7d7465, m: 'paint', p: under(0.06, 0.011, -0.08),
          when: [{ o: 'paste', is: 'cleaned', c: 0xc8ccd2 }, { o: 'paste', is: 'new', c: 0xe5e7eb }],
        },
        // Memory and the M.2 drive.
        { s: ['box', 0.14, 0.006, 0.035], c: 0x1e3a5f, m: 'board', p: under(0.19, 0.009, 0.06) },
        { s: ['box', 0.14, 0.006, 0.035], c: 0x1e3a5f, m: 'board', p: under(0.19, 0.009, 0.1) },
        { s: ['box', 0.03, 0.01, 0.025], id: 'm2-slot', c: 0x111111, p: under(0.08, 0.009, -0.0) },
        { s: ['box', 0.12, 0.004, 0.022], id: 'ssd-old', c: 0x7a1f1f, m: 'board', p: under(0.16, 0.008, -0.0), when: [{ o: 'ssd-old', is: 'out', p: beside(-0.5, 0.42), r: [0, 0.6, 0] }] },
      ],
    },

    // On the mat: new parts, cleaning kit and tools.
    {
      s: ['box', 0.12, 0.004, 0.022], id: 'ssd-new', c: 0x1e5fa8, m: 'board', p: [0.32, 0.797, 0.32], t: 600,
      when: [{ o: 'ssd-new', is: 'in', p: [LAPTOP[0] + 0.16, TOP + 0.038, LAPTOP[2]] }],
      kids: [{ s: ['box', 0.03, 0.005, 0.016], c: 0x111827, p: [-0.02, 0.003, 0] }],
    },
    {
      p: [0.5, 0.8, 0.34], t: 600, when: [{ o: 'fan-new', is: 'in', p: [LAPTOP[0] - 0.19, TOP + 0.044, LAPTOP[2] - 0.08] }], kids: [
        { s: ['cyl', 0.052, 0.052, 0.012], id: 'fan-new', c: 0x111418 },
        ...[0, 1, 2, 3, 4].map((i): PropNode => ({ s: ['box', 0.044, 0.002, 0.012], id: 'fan-new', c: 0x3b4048, p: [0, 0.007, 0], r: [0, i * 1.256, 0] })),
      ],
    },
    { s: ['cyl', 0.03, 0.03, 0.2], id: 'air-can', c: 0x1d4ed8, m: 'metal', p: [0.72, 0.9, 0.05], kids: [{ s: ['cyl', 0.004, 0.004, 0.08], c: 0xdc2626, p: [0.03, 0.1, 0], r: [0, 0, 1.3] }] },
    { s: ['cyl', 0.03, 0.035, 0.12], id: 'iso', c: 0xe0f2fe, see: 0.3, p: [0.85, 0.86, 0.15], kids: [{ s: ['cyl', 0.012, 0.012, 0.03], c: 0x1d4ed8, p: [0, 0.075, 0] }] },
    { s: ['box', 0.08, 0.004, 0.06], c: 0xf8fafc, m: 'fabric', p: [0.86, 0.797, 0.3] }, // lint-free cloth
    { s: ['cyl', 0.008, 0.008, 0.1], id: 'paste-tube', c: 0x9ca3af, p: [0.66, 0.805, 0.3], r: [0, 0.4, Math.PI / 2], kids: [{ s: ['cone', 0.008, 0.02], c: 0x6b7280, p: [0, 0.06, 0] }] },
    {
      s: ['box', 0.08, 0.02, 0.12], id: 'backup', c: 0x111827, m: 'plastic', p: [0.3, 0.805, -0.33],
      kids: [
        { s: ['cyl', 0.004, 0.004, 0.3], c: 0x111827, p: [-0.18, -0.005, 0.02], r: [0, 0, Math.PI / 2], v: false, when: [{ o: 'backup', is: ['plugged', 'done'], v: true }] },
        { s: ['box', 0.01, 0.004, 0.006], c: 0x4b5563, p: [0.03, 0.012, -0.05], when: [{ o: 'backup', is: 'plugged', c: 0x3b82f6, glow: 0x1e4fd8 }, { o: 'backup', is: 'done', c: 0x16a34a, glow: 0x0b5d26 }] },
      ],
    },
    { s: ['box', 0.08, 0.03, 0.14], id: 'multimeter', c: 0xf2c200, p: [0.95, 0.805, -0.15], kids: [{ s: ['box', 0.06, 0.004, 0.04], c: 0x0b3d2c, p: [0, 0.016, -0.03] }] },
    strap(0.95, 0.42),
    driver(0.15, 0.45, 0x2563eb),
  ],
};
