import { driver, room, socket, strap, type PropNode, type SceneDef } from '../kit';

/**
 * The PC bench (Sprint 4; rebuilt in Sprint W3.1): a tower with a side panel that comes off. Inside, a motherboard
 * with the CPU cooler, four memory slots (A1 holds the faulty stick), a graphics card whose light shows the PC is
 * running, the power supply and its cables, a drive cage and a rear fan. On the desk: monitor, keyboard and mouse,
 * a desk lamp, the new RAM in its tray and the tools. Same object ids as before, so TS-S01 is unchanged.
 */
export const pcBench: SceneDef = {
  id: 'pc-bench',
  camera: { at: [-0.28, 1.0, -0.05], height: 1.45, dist: 1.25, narrow: 1.7 }, // R1: close enough to see the memory
  light: [-0.3, 1.2, 0.4],
  props: [
    ...room(),
    ...socket(),
    {
      p: [-0.45, 1.05, -0.1], r: [0, -0.7, 0], kids: [
        // An open shell: the right side is the removable panel, so the inside stays hidden until it comes off.
        { s: ['box', 0.01, 0.52, 0.55], c: 0x56606b, m: 'metal', p: [-0.205, 0, 0] },
        { s: ['box', 0.42, 0.01, 0.55], c: 0x56606b, m: 'metal', p: [0, 0.255, 0] },
        { s: ['box', 0.42, 0.01, 0.55], c: 0x56606b, m: 'metal', p: [0, -0.255, 0] },
        { s: ['box', 0.42, 0.52, 0.01], c: 0x56606b, m: 'metal', p: [0, 0, 0.27] },
        { s: ['box', 0.42, 0.52, 0.01], c: 0x56606b, m: 'metal', p: [0, 0, -0.27] },
        // Motherboard on the far wall: CPU cooler and fan, four memory slots (A1 is the one), a graphics card,
        // the power supply at the bottom with its cable bundle, a drive cage and a rear case fan.
        // C2: on the Detailed and Cinematic looks the board is a real model (fitted to this shape, turned so its memory
        // slots sit where slot A1 is); the cooler and the three empty slots are the shape's decoration, so the model
        // replaces them too. Slot A1 and the sticks stay: they move with the scenario.
        {
          s: ['box', 0.01, 0.42, 0.45], c: 0x1b1f24, m: 'board', p: [-0.17, 0.0, 0], tex: 'mobo', face: 'side', model: 'pc-motherboard.glb', fit: [Math.PI / 2, 0, -Math.PI / 2],
          kids: [
            { s: ['box', 0.06, 0.1, 0.1], c: 0x9ca3af, m: 'metal', p: [0.035, 0.11, 0.1] }, // cooler fins, over the CPU
            { s: ['cyl', 0.045, 0.045, 0.012], c: 0x111827, p: [0.07, 0.11, 0.1], r: [0, 0, Math.PI / 2] }, // cooler fan
            // R1: four memory slots standing off the board, each with a latch at both ends. A1 is the first.
            ...[-0.05, -0.07, -0.09].map((z): PropNode => ({ s: ['box', 0.012, 0.17, 0.01] as PropNode['s'], c: 0x1f2937, p: [0.011, 0.075, z] })),
          ],
        },
        {
          s: ['box', 0.012, 0.17, 0.01], id: 'slot-a1', c: 0x111111, p: [-0.159, 0.075, -0.044],
          kids: [0.088, -0.088].map((y): PropNode => ({
            s: ['box', 0.016, 0.012, 0.012], c: 0xf1f5f9, p: [0.004, y, 0], t: 300,
            when: [{ o: 'ram-old', is: ['released', 'out'], r: [0, 0, y > 0 ? -0.7 : 0.7] }, { o: 'ram-new', is: 'in', r: [0, 0, 0] }],
          })),
        },
        // C3: the graphics card is an MCS-made model, stretched to a real card's proportions (the AI made it too short).
        { s: ['box', 0.12, 0.03, 0.3], c: 0x111827, m: 'metal', p: [-0.1, -0.06, 0.02], model: 'pc-gpu.glb', fit: [0, -Math.PI / 2, -Math.PI / 2], fitBox: [0.11, 0.045, 0.26], fitStretch: true }, // graphics card
        { s: ['box', 0.004, 0.02, 0.24], c: 0x22c55e, glow: 0x0b5d26, p: [-0.04, -0.05, 0.02], when: [{ o: 'monitor', is: ['off', 'beeps'], c: 0x14532d, glow: 0 }] },
        { s: ['box', 0.36, 0.12, 0.2], c: 0x1f2937, m: 'metal', p: [0.0, -0.19, -0.14], model: 'pc-psu.glb', fit: [0, Math.PI / 2, 0], tex: 'label:POWER SUPPLY 500 W|AC IN 220-240V ~ 3A 50Hz|+12V 41A  +5V 20A  +3.3V 20A|DANGER: high voltage inside', face: 'side' }, // power supply
        { s: ['box', 0.1, 0.02, 0.06], c: 0xfacc15, p: [-0.05, -0.12, 0.0], r: [0, 0, 0.4] }, // its cable bundle
        { s: ['box', 0.12, 0.08, 0.15], c: 0x6b7280, m: 'metal', p: [0.0, -0.16, 0.17] }, // drive cage
        { s: ['cyl', 0.06, 0.06, 0.02], c: 0x111827, p: [0, 0.12, -0.26], r: [Math.PI / 2, 0, 0] }, // rear fan
        // The sticks stand in slot A1: green boards with chips; the faulty one has a scorched chip.
        { s: ['box', 0.045, 0.16, 0.004], id: 'ram-old', c: 0x0f5132, m: 'board', p: [-0.142, 0.075, -0.044], tex: 'rot:ram:burnt', face: 'front', t: 300, when: [{ o: 'ram-old', is: 'released', p: [-0.13, 0.075, -0.044] }, { o: 'ram-old', is: 'out', v: false }] },
        { s: ['box', 0.045, 0.16, 0.004], id: 'ram-new', c: 0x0f5132, m: 'board', p: [-0.142, 0.075, -0.044], tex: 'rot:ram:new', face: 'front', v: false, model: 'ram-ddr4.glb', fit: [0, 0, Math.PI / 2], when: [{ o: 'ram-new', is: 'in', v: true }] },
        { s: ['box', 0.42, 0.52, 0.012], c: 0x111827, p: [0, 0, 0.278] }, // front bezel
        { s: ['box', 0.3, 0.004, 0.004], c: 0x3b82f6, glow: 0x1e4fd8, p: [0, -0.2, 0.285], when: [{ o: 'monitor', is: 'off', c: 0x1e293b, glow: 0 }] }, // light strip
        { s: ['cyl', 0.03, 0.03, 0.02], id: 'pc-power', c: 0x9aa5b1, p: [0, 0.15, 0.29], r: [Math.PI / 2, 0, 0], when: [{ o: 'monitor', is: ['ok', 'beeps'], c: 0x60a5fa }] },
        { s: ['box', 0.01, 0.5, 0.53], id: 'case-panel', c: 0x3a424b, m: 'metal', tex: 'vents', face: 'side', p: [0.215, 0, 0], when: [{ o: 'case-panel', is: 'open', p: [0.5, -0.25, 0.1], r: [0, 0, Math.PI / 2] }] },
        {
          s: ['box', 0.08, 0.06, 0.06], id: 'psu-cable', c: 0x111418, m: 'rubber', p: [0.1, -0.17, -0.3], when: [{ o: 'psu-cable', is: 'loose', p: [0.1, -0.17, -0.36] }],
          kids: [{ s: ['cyl', 0.012, 0.012, 0.5], c: 0x111418, p: [0, 0, -0.27], r: [Math.PI / 2, 0, 0] }],
        },
      ],
    },
    {
      p: [0.35, 1.12, -0.35], kids: [
        { s: ['box', 0.62, 0.38, 0.04], id: 'monitor', c: 0x1d2228 },
        // R1: the desktop when it starts, the firmware's memory error when it beeps.
        { s: ['box', 0.56, 0.32, 0.01], id: 'monitor', c: 0x050608, m: 'screen', p: [0, 0, 0.021], face: 'front', tex: 'screen:off', when: [{ o: 'monitor', is: 'ok', tex: 'monitor' }, { o: 'monitor', is: 'beeps', tex: 'monitor:beeps' }] },
        { s: ['box', 0.06, 0.2, 0.06], c: 0x1d2228, p: [0, -0.27, 0] },
      ],
    },
    // Keyboard, mouse and a desk lamp.
    {
      s: ['box', 0.44, 0.02, 0.14], c: 0x1f2937, p: [0.35, 0.8, 0.05], model: 'desk-keyboard.glb', fit: [0, 0, 0],
      kids: [0.0, 0.03, -0.03].map((z): PropNode => ({ s: ['box', 0.4, 0.006, 0.022] as PropNode['s'], c: 0x374151, m: 'rubber' as const, p: [0, 0.012, z] })),
    },
    { s: ['rbox', 0.06, 0.03, 0.1, 0.014], c: 0x1f2937, p: [0.68, 0.805, 0.08], model: 'desk-mouse.glb', fit: [0, 0, 0] },
    { s: ['cyl', 0.06, 0.07, 0.02], c: 0x111827, p: [0.85, 0.8, -0.35] },
    { s: ['cyl', 0.01, 0.01, 0.45], c: 0x9ca3af, m: 'chrome', p: [0.85, 1.02, -0.35], r: [0.25, 0, 0] },
    { s: ['cone', 0.08, 0.1], c: 0x111827, p: [0.85, 1.25, -0.27], r: [2.4, 0, 0] },
    { s: ['box', 0.32, 0.015, 0.12], c: 0x0ea5e9, see: 0.4, p: [0.55, 0.795, 0.3] }, // the antistatic tray
    { s: ['box', 0.28, 0.004, 0.07], id: 'ram-new', c: 0x0f5132, m: 'board', p: [0.55, 0.806, 0.3], tex: 'ram:new', model: 'ram-ddr4.glb', fit: [-Math.PI / 2, 0, 0], when: [{ o: 'ram-new', is: 'in', v: false }] },
    strap(0.95, 0.32, 'esd-wrist-strap.glb'),
    driver(0, 0.35, 0xf59e0b, 'screwdriver', 'screwdriver-phillips.glb'),
  ],
};
