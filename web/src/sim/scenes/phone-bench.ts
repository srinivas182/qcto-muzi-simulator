import { room, strap, type PropNode, type SceneDef } from '../kit';

/**
 * Cellphone Repair (Sprint W1.4): a phone you can open, layer by layer.
 *
 * The phone sits on a heat pad. The screen lifts on a hinge along its left edge. Underneath:
 *  - the board with its chips;
 *  - a metal shield over the battery and display connectors, held by one short and one long screw;
 *  - the battery with yellow pull tabs.
 * Removed screws go to their own wells on the screw mat. Mistakes leave marks: a long screw in the board hole
 * marks the board, and a punctured swollen battery smokes.
 *
 * Coordinates inside the phone are in the phone's own space: x across (16 cm), z along (32 cm in this scale),
 * y up from the back plate.
 */
const PHONE: [number, number, number] = [-0.05, 0.803, 0.05];
/** Converts a bench position to the phone's own space (for parts that leave the phone). */
const local = (x: number, y: number, z: number): [number, number, number] => [x - PHONE[0], y - PHONE[1], z - PHONE[2]];
const HINGE_OPEN: [number, number, number] = [0, 0, 2.75]; // the screen opens like a book, to the left

/** What the phone's display shows, on whichever screen is fitted. */
const display = (): PropNode => ({
  s: ['box', 0.148, 0.0015, 0.296], id: 'display', c: 0x0b1220, m: 'screen', p: [0.08, -0.0015, 0],
  when: [
    { o: 'display', is: 'cracked', c: 0x334155 },
    { o: 'display', is: ['black', 'off'], c: 0x050608 },
    { o: 'display', is: 'lines', c: 0x312e81, glow: 0x1e1b4b },
    { o: 'display', is: 'logo', c: 0x0b0f19, glow: 0x111827 },
    { o: 'display', is: 'ok', c: 0x1d6fe0, glow: 0x0a2550 },
  ],
  kids: [
    // Vertical lines: a damaged display connection.
    ...[-0.05, -0.02, 0.01, 0.045].map((x, i): PropNode => ({
      s: ['box', 0.004, 0.0008, 0.29], c: [0xef4444, 0x22c55e, 0xe879f9, 0x38bdf8][i], m: 'screen', p: [x, 0.001, 0], v: false, glow: 0x330000,
      when: [{ o: 'display', is: 'lines', v: true }],
    })),
    // The boot logo, then the home screen's app icons.
    { s: ['box', 0.03, 0.0008, 0.03], c: 0xf8fafc, m: 'screen', p: [0, 0.001, 0], v: false, glow: 0x777777, when: [{ o: 'display', is: 'logo', v: true }] },
    ...[-0.045, -0.015, 0.015, 0.045].flatMap((x) => [-0.1, -0.06, -0.02].map((z): PropNode => ({
      s: ['box', 0.02, 0.0008, 0.02], c: 0xf8fafc, m: 'screen', p: [x, 0.001, z], v: false, glow: 0x334466,
      when: [{ o: 'display', is: 'ok', v: true }],
    }))),
  ],
});

/** A screen assembly on its hinge: glass on top, display underneath, opening about its left edge. */
const screenAssembly = (cracked: boolean): PropNode[] => [
  // Cover glass: see-through, so the display underneath always shows what the phone is doing.
  { s: ['box', 0.16, 0.003, 0.32], c: cracked ? 0x64748b : 0x0f172a, m: 'glass', see: cracked ? 0.45 : 0.6, p: [0.08, 0.0015, 0] },
  display(),
  ...(cracked ? [0.5, -0.9, 1.9, 2.6, -2.2].map((a, i): PropNode => ({
    // Cracks spreading from where it was dropped.
    s: ['box', 0.0012, 0.0006, 0.09 + (i % 2) * 0.05], c: 0xf1f5f9, m: 'glass', p: [0.11 + Math.sin(a) * 0.03, 0.0034, -0.08 + Math.cos(a) * 0.03], r: [0, a, 0],
  })) : []),
];

/** One of the shield's screws: in its hole, or in its own well on the screw mat. */
const screw = (id: 'screw-short' | 'screw-long', inHole: [number, number, number], onMat: [number, number, number]): PropNode => ({
  s: ['cyl', 0.0035, 0.0035, 0.0018], id, c: 0x9ca3af, m: 'chrome', p: inHole,
  when: [{ o: 'shield', is: 'off', v: false }, { o: id, is: 'tray', p: onMat, v: true }, { o: id, is: 'in', p: inHole }],
  // The shaft shows how long it is, which is the whole point of keeping screws in order.
  kids: [{ s: ['cyl', 0.0015, 0.0015, id === 'screw-long' ? 0.011 : 0.004], c: 0x9ca3af, m: 'chrome', p: [0, id === 'screw-long' ? -0.0063 : -0.0029, 0] }],
});

export const phoneBench: SceneDef = {
  id: 'phone-bench',
  camera: { at: [0, 0.82, 0.05], height: 1.4, dist: 1.4, narrow: 1.9 },
  light: [-0.05, 0.86, 0.1],
  props: [
    ...room(0xe4e7eb, 0x5d7d8c),
    { s: ['box', 0.42, 0.01, 0.42], id: 'heat-pad', c: 0x6b7280, m: 'rubber', p: [-0.05, 0.795, 0.05], when: [{ o: 'heat-pad', is: 'on', c: 0xf97316, glow: 0x3a1500 }] },
    {
      p: PHONE, kids: [
        // The frame: a back plate with a rim, so the parts sit down inside it.
        { s: ['box', 0.16, 0.004, 0.32], c: 0x1f2328, m: 'metal', p: [0, 0, 0] },
        { s: ['box', 0.004, 0.02, 0.32], c: 0x30363d, m: 'metal', p: [-0.078, 0.01, 0] },
        { s: ['box', 0.004, 0.02, 0.32], c: 0x30363d, m: 'metal', p: [0.078, 0.01, 0] },
        { s: ['box', 0.16, 0.02, 0.004], c: 0x30363d, m: 'metal', p: [0, 0.01, -0.158] },
        { s: ['box', 0.16, 0.02, 0.004], c: 0x30363d, m: 'metal', p: [0, 0.01, 0.158] },
        { s: ['box', 0.004, 0.006, 0.04], id: 'phone-power', c: 0x9aa5b1, m: 'metal', p: [0.082, 0.012, -0.06], when: [{ o: 'phone-power', is: 'off', c: 0x4b5563 }] },

        // The board, with its chips; a wrong screw leaves a scorch mark.
        {
          s: ['box', 0.13, 0.002, 0.12], id: 'board', c: 0x14532d, m: 'board', p: [0, 0.003, -0.085], kids: [
            { s: ['box', 0.03, 0.003, 0.03], c: 0x111827, m: 'board', p: [-0.03, 0.002, -0.02] },
            { s: ['box', 0.02, 0.003, 0.025], c: 0x1f2937, m: 'board', p: [0.025, 0.002, -0.03] },
            { s: ['box', 0.014, 0.002, 0.014], c: 0x9ca3af, m: 'metal', p: [0.035, 0.0015, 0.01] },
            { s: ['cyl', 0.009, 0.009, 0.004], c: 0x0f172a, m: 'glass', p: [-0.04, 0.003, -0.045] }, // camera
            // Where a long screw went through: a brown scorch with a black centre, right under the board hole.
            { s: ['cyl', 0.01, 0.01, 0.0006], c: 0x92400e, m: 'board', p: [-0.035, 0.0013, 0.05], v: false, when: [{ o: 'board', is: 'marked', v: true }],
              kids: [{ s: ['cyl', 0.004, 0.004, 0.0008], c: 0x0c0a09, p: [0, 0.0004, 0] }] },
          ],
        },

        // The battery: a black pouch with yellow pull tabs; swollen, it bulges and lifts the screen.
        {
          s: ['box', 0.12, 0.006, 0.15], id: 'battery', c: 0x1f2937, m: 'plastic', p: [0, 0.005, 0.07],
          when: [{ o: 'battery', is: 'smoking', c: 0x3f3f46 }, { o: 'battery', is: 'out', p: local(-0.3, 0.808, 0.32) }, { o: 'battery', is: 'bin', p: local(0.62, 0.86, -0.22), v: false }],
          kids: [
            { s: ['box', 0.07, 0.0008, 0.045], c: 0x9ca3af, p: [0, 0.0034, 0.01] }, // its label
            { s: ['cyl', 0.05, 0.055, 0.008], c: 0x27272a, p: [0, 0.006, 0], v: false, when: [{ o: 'battery', is: ['swollen', 'smoking', 'out'], v: true }] },
          ],
        },
        {
          s: ['box', 0.03, 0.0008, 0.016], id: 'battery-tabs', c: 0xfacc15, m: 'plastic', p: [0, 0.0052, 0.153],
          when: [{ o: 'battery-tabs', is: 'pulled', p: [0, 0.012, 0.19], r: [0.5, 0, 0] }, { o: 'battery', is: ['out', 'bin'], v: false }],
        },

        // The connectors, under the shield.
        {
          s: ['box', 0.022, 0.003, 0.012], id: 'battery-plug', c: 0xf5f5f5, p: [0.025, 0.0055, -0.035],
          when: [{ o: 'battery-plug', is: 'disconnected', p: [0.025, 0.016, -0.023], r: [-1.2, 0, 0] }],
        },
        {
          s: ['box', 0.022, 0.003, 0.012], id: 'flex-display', c: 0xd97706, p: [-0.025, 0.0055, -0.035],
          when: [{ o: 'flex-display', is: 'disconnected', p: [-0.025, 0.016, -0.023], r: [-1.2, 0, 0] }],
        },
        {
          s: ['box', 0.09, 0.0015, 0.04], id: 'shield', c: 0xb8c0c8, m: 'chrome', p: [0, 0.0085, -0.035],
          when: [{ o: 'shield', is: 'off', p: local(0.2, 0.805, -0.02) }],
        },
        { s: ['cyl', 0.0045, 0.0045, 0.0005], id: 'hole-board', c: 0x374151, m: 'metal', p: [-0.035, 0.0096, -0.035], when: [{ o: 'shield', is: 'off', v: false }] },
        { s: ['cyl', 0.0045, 0.0045, 0.0005], id: 'hole-frame', c: 0x374151, m: 'metal', p: [0.035, 0.0096, -0.035], when: [{ o: 'shield', is: 'off', v: false }] },
        screw('screw-short', [-0.035, 0.0105, -0.035], local(-0.495, 0.8145, -0.145)),
        screw('screw-long', [0.035, 0.0105, -0.035], local(-0.465, 0.8145, -0.145)),

        // The cracked screen, hinged on its left edge.
        {
          id: 'screen-old', p: [-0.08, 0.021, 0], kids: screenAssembly(true),
          when: [{ o: 'battery', is: 'swollen', r: [0, 0, 0.12] }, { o: 'screen-old', is: 'lifted', r: HINGE_OPEN }, { o: 'screen-old', is: 'out', v: false }],
        },
        // The new screen, once it is fitted: open while you connect it, then closed.
        {
          id: 'screen-new', p: [-0.08, 0.021, 0], kids: screenAssembly(false), v: false,
          when: [{ o: 'screen-new', is: 'connected', v: true, r: HINGE_OPEN }, { o: 'screen-new', is: 'in', v: true }],
        },
      ],
    },
    // The new screen waiting on the bench.
    { s: ['box', 0.16, 0.003, 0.32], id: 'screen-new', c: 0x0f172a, m: 'glass', p: [0.35, 0.8, 0.15], when: [{ o: 'screen-new', is: ['connected', 'in'], v: false }] },

    // Tools.
    { s: ['cyl', 0.035, 0.04, 0.03], id: 'suction-cup', c: 0x3b82f6, m: 'rubber', model: 'suction-cup.glb', p: [0.32, 0.81, -0.12], kids: [{ s: ['cyl', 0.008, 0.008, 0.06], c: 0x1e3a8a, p: [0, 0.04, 0] }] },
    { s: ['box', 0.012, 0.004, 0.14], id: 'spudger', c: 0x111827, model: 'spudger.glb', p: [0.45, 0.8, -0.05] },
    { s: ['box', 0.006, 0.004, 0.11], id: 'tweezers', c: 0xc0c4c8, m: 'chrome', p: [0.5, 0.8, 0.13] },
    {
      s: ['cyl', 0.018, 0.018, 0.07], id: 'iso', c: 0xdbeafe, m: 'glass', see: 0.25, p: [0.2, 0.837, -0.27],
      when: [{ o: 'iso', is: 'used', p: [0.2, 0.837, -0.24], r: [0, 0, -0.35] }],
      kids: [{ s: ['cyl', 0.008, 0.008, 0.02], c: 0x1d4ed8, p: [0, 0.045, 0] }],
    },
    {
      s: ['box', 0.05, 0.02, 0.08], id: 'usb-meter', c: 0xe5e7eb, model: 'usb-meter.glb', p: [-0.45, 0.805, 0.2],
      when: [{ o: 'usb-meter', is: 'plugged', p: [-0.05, 0.805, 0.27] }],
      kids: [
        { s: ['box', 0.035, 0.002, 0.025], c: 0x0b3d2c, p: [0, 0.011, -0.015] },
        // The reading: dark until plugged in; green normal, red high, amber nothing flowing.
        {
          s: ['box', 0.024, 0.0008, 0.008], id: 'meter-reading', c: 0x0b3d2c, m: 'screen', p: [0, 0.0122, -0.016],
          when: [{ o: 'meter-reading', is: 'normal', c: 0x22c55e, glow: 0x0a4d24 }, { o: 'meter-reading', is: 'high', c: 0xef4444, glow: 0x4d0a0a }, { o: 'meter-reading', is: 'zero', c: 0xf59e0b, glow: 0x4d300a }],
        },
      ],
    },
    {
      s: ['box', 0.14, 0.015, 0.1], id: 'tray', c: 0xd1d5db, m: 'metal', model: 'screw-tray.glb', p: [-0.45, 0.805, -0.12],
    },
    {
      s: ['cyl', 0.06, 0.055, 0.08], id: 'fire-bin', c: 0xb91c1c, m: 'metal', p: [0.62, 0.84, -0.22],
      kids: [
        { s: ['cyl', 0.056, 0.056, 0.004], c: 0xd6c08f, m: 'fabric', p: [0, 0.035, 0] }, // sand
        { s: ['box', 0.07, 0.006, 0.09], c: 0x27272a, p: [0, 0.04, 0], v: false, when: [{ o: 'fire-bin', is: 'full', v: true }] },
      ],
    },
    strap(0.6, 0.25),
  ],
};
