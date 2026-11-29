import { room, strap, type SceneDef } from '../kit';

/** Cellphone Repair: a phone on a heat pad, with the tools to lift a cracked screen safely. */
export const phoneBench: SceneDef = {
  id: 'phone-bench',
  camera: { at: [0, 0.82, 0.05], height: 1.4, dist: 1.4, narrow: 1.9 },
  light: [0, 1.05, 0.2],
  props: [
    ...room(0xe4e7eb, 0x5d7d8c),
    { s: ['box', 0.42, 0.01, 0.42], id: 'heat-pad', c: 0x6b7280, m: 'rubber', p: [-0.05, 0.795, 0.05], when: [{ o: 'heat-pad', is: 'on', c: 0xf97316, glow: 0x3a1500 }] },
    {
      p: [-0.05, 0.81, 0.05], kids: [
        { s: ['box', 0.16, 0.012, 0.32], c: 0x1f2328, m: 'metal' },
        { s: ['box', 0.006, 0.006, 0.04], id: 'phone-power', c: 0x9aa5b1, p: [0.083, 0, -0.06], when: [{ o: 'phone-power', is: 'off', c: 0x4b5563 }] },
        // The display under the glass shows the phone's state.
        { s: ['box', 0.15, 0.002, 0.3], id: 'display', c: 0x334155, m: 'screen', p: [0, 0.007, 0], when: [{ o: 'display', is: 'off', c: 0x050608 }, { o: 'display', is: 'ok', c: 0x1d6fe0, glow: 0x0a2550 }] },
        { s: ['box', 0.152, 0.003, 0.302], id: 'screen-old', c: 0x94a3b8, m: 'glass', p: [0, 0.01, 0], when: [{ o: 'screen-old', is: 'out', v: false }] },
        { s: ['box', 0.152, 0.003, 0.302], id: 'screen-new', c: 0x0f172a, m: 'glass', p: [0, 0.01, 0], v: false, when: [{ o: 'screen-new', is: 'in', v: true }] },
        // The battery connector is only reachable once the screen is off.
        {
          s: ['box', 0.03, 0.006, 0.02], id: 'battery-plug', c: 0xf5f5f5, p: [0.03, 0.01, 0.05], v: false,
          when: [{ o: 'screen-old', is: 'out', v: true }, { o: 'screen-new', is: 'in', v: false }, { o: 'battery-plug', is: 'disconnected', p: [0.03, 0.02, 0.08] }],
        },
      ],
    },
    { s: ['box', 0.152, 0.003, 0.302], id: 'screen-new', c: 0x0f172a, m: 'glass', p: [0.35, 0.8, 0.15], when: [{ o: 'screen-new', is: 'in', v: false }] },
    { s: ['cyl', 0.035, 0.04, 0.03], id: 'suction-cup', c: 0x3b82f6, m: 'rubber', model: 'suction-cup.glb', p: [0.32, 0.81, -0.12], kids: [{ s: ['cyl', 0.008, 0.008, 0.06], c: 0x1e3a8a, p: [0, 0.04, 0] }] },
    { s: ['box', 0.012, 0.004, 0.14], id: 'spudger', c: 0x111827, model: 'spudger.glb', p: [0.45, 0.8, -0.05] },
    { s: ['box', 0.05, 0.02, 0.08], id: 'usb-meter', c: 0xe5e7eb, model: 'usb-meter.glb', p: [-0.45, 0.805, 0.2], kids: [{ s: ['box', 0.035, 0.002, 0.025], c: 0x0b3d2c, p: [0, 0.011, -0.015] }] },
    {
      s: ['box', 0.14, 0.015, 0.1], id: 'tray', c: 0xd1d5db, m: 'metal', model: 'screw-tray.glb', p: [-0.45, 0.805, -0.12], kids: [
        { s: ['sphere', 0.006], c: 0x6b7280, m: 'chrome', p: [-0.03, 0.01, 0], v: false, when: [{ o: 'tray', is: 'full', v: true }] },
        { s: ['sphere', 0.006], c: 0x6b7280, m: 'chrome', p: [0.02, 0.01, 0.02], v: false, when: [{ o: 'tray', is: 'full', v: true }] },
      ],
    },
    strap(0.6, 0.25),
  ],
};
