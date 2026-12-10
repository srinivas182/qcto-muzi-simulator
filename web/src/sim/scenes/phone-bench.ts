import { multimeter, room, strap, type PropNode, type SceneDef, type Vec } from '../kit';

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

/** What the phone's display shows, on whichever screen is fitted (R1: a real picture of each state). */
const display = (): PropNode => ({
  s: ['box', 0.148, 0.0015, 0.296], id: 'display', c: 0x0b1220, m: 'screen', p: [0.08, -0.0015, 0], tex: 'screen:off',
  when: [
    { o: 'display', is: 'cracked', tex: 'screen:cracked' },
    { o: 'display', is: ['black', 'off'], tex: 'screen:off' },
    { o: 'display', is: 'lines', tex: 'screen:lines' },
    { o: 'display', is: 'logo', tex: 'screen:logo' },
    { o: 'display', is: 'ok', tex: 'screen:ok' },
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
  s: ['cyl', 0.0042, 0.0042, 0.0018], id, c: 0x9ca3af, m: 'chrome', p: inHole, tex: 'phillips', t: 900,
  // R1: it turns out (three turns) as it lifts to its own well on the mat.
  when: [{ o: 'shield', is: 'off', v: false }, { o: id, is: 'tray', p: onMat, v: true, spin: 3 }, { o: id, is: 'in', p: inHole, spin: -3 }],
  // The shaft shows how long it is, which is the whole point of keeping screws in order.
  kids: [{ s: ['cyl', 0.0015, 0.0015, id === 'screw-long' ? 0.011 : 0.004], c: 0x9ca3af, m: 'chrome', p: [0, id === 'screw-long' ? -0.0063 : -0.0029, 0] }],
});

/** Where the probe tips touch the battery's pads (bench space). */
const TP_VBAT: Vec = [-0.029, 0.8118, 0.04];
const TP_GND: Vec = [-0.019, 0.8118, 0.04];
/** What the meter shows: a healthy cell, a flat one, an overcharged swollen one, a USB charger, open and short circuits. */
const METER: Record<string, string> = { zero: '0.00 V', good: '3.84 V', flat: '2.71 V', high: '4.46 V', usb: '5.08 V', open: 'OL Ω', short: '0.3 Ω' };

export const phoneBench: SceneDef = {
  id: 'phone-bench',
  // R1: close in on the phone, like looking down at your own bench, so parts are big enough to recognise.
  camera: { at: [-0.02, 0.8, 0.03], height: 1.27, dist: 0.62, narrow: 1.0 },
  light: [-0.05, 0.86, 0.1],
  props: [
    ...room(0xe4e7eb, 0x5d7d8c),
    { s: ['box', 1.1, 0.004, 0.8], c: 0x1e5f8a, m: 'rubber', p: [0, 0.778, 0.02], tex: 'esd-mat' },
    { s: ['rbox', 0.26, 0.018, 0.4, 0.01], id: 'heat-pad', c: 0x4b5563, m: 'rubber', p: [-0.05, 0.786, 0.05], when: [{ o: 'heat-pad', is: 'on', c: 0xea580c, glow: 0x3a1500 }] },
    {
      p: PHONE, kids: [
        // The frame: a back plate with a rim, so the parts sit down inside it.
        { s: ['rbox', 0.168, 0.006, 0.328, 0.003], c: 0x1f2328, m: 'metal', p: [0, -0.001, 0] },
        { s: ['box', 0.004, 0.02, 0.32], c: 0x30363d, m: 'metal', p: [-0.078, 0.01, 0] },
        { s: ['box', 0.004, 0.02, 0.32], c: 0x30363d, m: 'metal', p: [0.078, 0.01, 0] },
        { s: ['box', 0.16, 0.02, 0.004], c: 0x30363d, m: 'metal', p: [0, 0.01, -0.158] },
        { s: ['box', 0.16, 0.02, 0.004], c: 0x30363d, m: 'metal', p: [0, 0.01, 0.158] },
        { s: ['box', 0.004, 0.006, 0.04], id: 'phone-power', c: 0x9aa5b1, m: 'metal', p: [0.082, 0.012, -0.06], when: [{ o: 'phone-power', is: 'off', c: 0x4b5563 }] },

        // The board, with its chips; a wrong screw leaves a scorch mark.
        {
          s: ['box', 0.13, 0.002, 0.12], id: 'board', c: 0x0f2a1d, m: 'board', p: [0, 0.003, -0.085], tex: 'pcb-phone',
          when: [{ o: 'board', is: ['wet', 'corroded'], tex: 'pcb-phone:wet' }],
          kids: [
            // R1: the processor's metal shield can, standing up off the board.
            { s: ['rbox', 0.052, 0.0022, 0.05, 0.0008], c: 0xc3c9d0, m: 'chrome', p: [-0.029, 0.002, -0.021] },
            { s: ['rbox', 0.026, 0.0016, 0.02, 0.0006], c: 0x15181c, m: 'plastic', p: [0.019, 0.0018, -0.035], tex: 'chip:PMIC' },
            { s: ['cyl', 0.009, 0.009, 0.004], c: 0x0f172a, m: 'glass', p: [-0.04, 0.003, -0.045] }, // camera
            // Where a long screw went through: a brown scorch with a black centre, right under the board hole.
            { s: ['cyl', 0.01, 0.01, 0.0006], c: 0x92400e, m: 'board', p: [-0.035, 0.0013, 0.05], v: false, when: [{ o: 'board', is: 'marked', v: true }],
              kids: [{ s: ['cyl', 0.004, 0.004, 0.0008], c: 0x0c0a09, p: [0, 0.0004, 0] }] },
          ],
        },

        // The battery: a black pouch with yellow pull tabs; swollen, it bulges and lifts the screen.
        {
          s: ['rbox', 0.12, 0.006, 0.15, 0.002], id: 'battery', c: 0x2b2d31, m: 'plastic', p: [0, 0.005, 0.07], tex: 'battery',
          when: [{ o: 'battery', is: ['swollen', 'smoking'], tex: 'battery:swollen' }, { o: 'battery', is: 'smoking', c: 0x3f3f46 }, { o: 'battery', is: 'out', p: local(-0.3, 0.808, 0.24) }, { o: 'battery', is: 'bin', p: local(0.36, 0.86, -0.24), v: false }],
          kids: [
            // R1: its flex tail to the board, with the two gold pads you measure it on.
            { s: ['box', 0.022, 0.0006, 0.02], c: 0xd97706, m: 'plastic', p: [0.026, 0.0026, -0.083] },
            { s: ['cyl', 0.0028, 0.0028, 0.0008], id: 'tp-vbat', c: 0xd4a63c, m: 'metal', p: [0.021, 0.0032, -0.08] },
            { s: ['cyl', 0.0028, 0.0028, 0.0008], id: 'tp-gnd', c: 0xd4a63c, m: 'metal', p: [0.031, 0.0032, -0.08] },
            // Swollen: the pouch domes up in the middle (a low cap of a big sphere).
            { s: ['dome', 0.055, 0.012], c: 0x3a3b40, m: 'plastic', p: [0, 0.003, 0.0], v: false, when: [{ o: 'battery', is: ['swollen', 'smoking', 'out'], v: true }] },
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
        screw('screw-short', [-0.035, 0.0105, -0.035], local(-0.335, 0.8145, -0.205)),
        screw('screw-long', [0.035, 0.0105, -0.035], local(-0.305, 0.8145, -0.205)),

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
    { s: ['rbox', 0.16, 0.004, 0.32, 0.0015], id: 'screen-new', c: 0x0f172a, m: 'glass', p: [0.22, 0.8, 0.2], tex: 'screen-part', kids: [{ s: ['box', 0.02, 0.0008, 0.05], c: 0xd97706, p: [0.03, 0, -0.18] }], when: [{ o: 'screen-new', is: ['connected', 'in'], v: false }] },

    // Tools.
    { s: ['cyl', 0.035, 0.04, 0.03], id: 'suction-cup', c: 0x3b82f6, m: 'rubber', model: 'suction-cup.glb', p: [0.21, 0.81, -0.13], t: 600, when: [{ o: 'suction-cup', is: 'on', p: [-0.02, 0.84, 0.13] }], kids: [{ s: ['cyl', 0.008, 0.008, 0.06], c: 0x1e3a8a, p: [0, 0.04, 0] }] },
    { s: ['box', 0.012, 0.004, 0.14], id: 'spudger', c: 0x111827, model: 'spudger.glb', p: [0.3, 0.8, -0.03] },
    { s: ['box', 0.006, 0.004, 0.11], id: 'tweezers', c: 0xc0c4c8, m: 'chrome', p: [0.36, 0.8, 0.07] },
    {
      s: ['cyl', 0.018, 0.018, 0.07], id: 'iso', c: 0xdbeafe, m: 'glass', see: 0.25, p: [0.17, 0.837, -0.3],
      when: [{ o: 'iso', is: 'used', p: [0.17, 0.837, -0.27], r: [0, 0, -0.35] }],
      kids: [{ s: ['cyl', 0.008, 0.008, 0.02], c: 0x1d4ed8, p: [0, 0.045, 0] }],
    },
    {
      s: ['box', 0.05, 0.02, 0.08], id: 'usb-meter', c: 0xe5e7eb, model: 'usb-meter.glb', p: [-0.2, 0.805, 0.28],
      when: [{ o: 'usb-meter', is: 'plugged', p: [-0.05, 0.805, 0.27] }],
      kids: [
        { s: ['box', 0.035, 0.002, 0.025], c: 0x0b3d2c, p: [0, 0.011, -0.015] },
        // The reading: dark until plugged in; green normal, red high, amber nothing flowing.
        {
          s: ['box', 0.024, 0.0008, 0.008], id: 'meter-reading', c: 0x0b3d2c, m: 'screen', p: [0, 0.0122, -0.016],
          when: [{ o: 'meter-reading', is: 'normal', c: 0x22c55e, tex: 'lcd:1.85 A' }, { o: 'meter-reading', is: 'high', c: 0xef4444, tex: 'lcd:3.92 A' }, { o: 'meter-reading', is: 'zero', c: 0xf59e0b, tex: 'lcd:0.00 A' }],
        },
      ],
    },
    {
      s: ['rbox', 0.14, 0.008, 0.1, 0.004], id: 'tray', c: 0xf1f3f5, m: 'rubber', model: 'screw-tray.glb', tex: 'screw-mat', p: [-0.32, 0.805, -0.18],
    },
    {
      s: ['cyl', 0.06, 0.055, 0.08], id: 'fire-bin', c: 0xb91c1c, m: 'metal', p: [0.36, 0.84, -0.24],
      kids: [
        { s: ['cyl', 0.056, 0.056, 0.004], c: 0xd6c08f, m: 'fabric', p: [0, 0.035, 0] }, // sand
        { s: ['box', 0.07, 0.006, 0.09], c: 0x27272a, p: [0, 0.04, 0], v: false, when: [{ o: 'fire-bin', is: 'full', v: true }] },
      ],
    },
    strap(-0.13, -0.24),
    // R1: a precision Phillips screwdriver, and the new battery waiting in its bag.
    {
      s: ['cyl', 0.0065, 0.0065, 0.085], id: 'screwdriver', c: 0xdc2626, m: 'rubber', p: [0.09, 0.8, 0.3], r: [0, 0.5, Math.PI / 2],
      kids: [{ s: ['cyl', 0.0018, 0.0018, 0.06], c: 0xc0c4c8, m: 'chrome', p: [0, -0.07, 0] }, { s: ['cone', 0.0018, 0.006], c: 0xc0c4c8, m: 'chrome', p: [0, -0.103, 0], r: [Math.PI, 0, 0] }],
    },
    {
      s: ['rbox', 0.12, 0.006, 0.15, 0.002], id: 'battery-new', c: 0x2b2d31, m: 'plastic', p: [0.05, 0.8, -0.25], tex: 'battery', t: 650,
      when: [{ o: 'battery-new', is: 'in', p: [PHONE[0], PHONE[1] + 0.005, PHONE[2] + 0.07] }],
    },
    // R1: the multimeter, for measuring the battery on its two gold pads (red on VBAT, black on GND).
    ...multimeter([-0.34, 0.78, 0.03], METER, { vbat: TP_VBAT }, { gnd: TP_GND }),
  ],
};
