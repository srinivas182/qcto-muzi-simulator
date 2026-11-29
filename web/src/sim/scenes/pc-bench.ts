import { driver, room, socket, strap, type SceneDef } from '../kit';

/** The PC bench (Sprint 4), now as kit data: the same objects, places and looks as before. */
export const pcBench: SceneDef = {
  id: 'pc-bench',
  camera: { at: [0, 0.95, -0.1], height: 1.75, dist: 2.3, narrow: 2.9 },
  light: [-0.3, 1.2, 0.4],
  props: [
    ...room(),
    ...socket(),
    {
      p: [-0.45, 1.05, -0.1], r: [0, -0.7, 0], kids: [
        // An open shell: the right side is the removable panel, so the inside stays hidden until it comes off.
        { s: ['box', 0.01, 0.52, 0.55], c: 0x2b3138, m: 'metal', p: [-0.205, 0, 0] },
        { s: ['box', 0.42, 0.01, 0.55], c: 0x2b3138, m: 'metal', p: [0, 0.255, 0] },
        { s: ['box', 0.42, 0.01, 0.55], c: 0x2b3138, m: 'metal', p: [0, -0.255, 0] },
        { s: ['box', 0.42, 0.52, 0.01], c: 0x2b3138, m: 'metal', p: [0, 0, 0.27] },
        { s: ['box', 0.42, 0.52, 0.01], c: 0x2b3138, m: 'metal', p: [0, 0, -0.27] },
        { s: ['box', 0.01, 0.42, 0.45], c: 0x1f5f3a, m: 'board', p: [-0.17, 0, 0] },
        { s: ['box', 0.03, 0.02, 0.3], id: 'slot-a1', c: 0x111111, p: [-0.15, 0.05, 0] },
        { s: ['box', 0.02, 0.09, 0.28], id: 'ram-old', c: 0x2e7d32, m: 'board', p: [-0.14, 0.1, 0], when: [{ o: 'ram-old', is: 'out', v: false }] },
        { s: ['box', 0.02, 0.09, 0.28], id: 'ram-new', c: 0x43a047, m: 'board', p: [-0.14, 0.1, 0], v: false, when: [{ o: 'ram-new', is: 'in', v: true }] },
        { s: ['cyl', 0.03, 0.03, 0.02], id: 'pc-power', c: 0x9aa5b1, p: [0, 0.15, 0.28], r: [Math.PI / 2, 0, 0] },
        { s: ['box', 0.01, 0.5, 0.53], id: 'case-panel', c: 0x3a424b, m: 'metal', p: [0.215, 0, 0], when: [{ o: 'case-panel', is: 'open', p: [0.5, -0.25, 0.1], r: [0, 0, Math.PI / 2] }] },
        {
          s: ['box', 0.08, 0.06, 0.06], id: 'psu-cable', c: 0x111418, m: 'rubber', p: [0.1, -0.17, -0.3], when: [{ o: 'psu-cable', is: 'loose', p: [0.1, -0.17, -0.36] }],
          kids: [{ s: ['cyl', 0.012, 0.012, 0.5], c: 0x111418, p: [0, 0, -0.27], r: [Math.PI / 2, 0, 0] }],
        },
      ],
    },
    {
      p: [0.35, 1.12, -0.35], kids: [
        { s: ['box', 0.62, 0.38, 0.04], id: 'monitor', c: 0x1d2228 },
        { s: ['box', 0.56, 0.32, 0.01], id: 'monitor', c: 0x050608, m: 'screen', p: [0, 0, 0.021], when: [{ o: 'monitor', is: 'ok', c: 0x1d6fe0 }, { o: 'monitor', is: 'beeps', c: 0x5a0d10 }] },
        { s: ['box', 0.06, 0.2, 0.06], c: 0x1d2228, p: [0, -0.27, 0] },
      ],
    },
    { s: ['box', 0.28, 0.01, 0.09], id: 'ram-new', c: 0x43a047, m: 'board', p: [0.55, 0.795, 0.3], when: [{ o: 'ram-new', is: 'in', v: false }] },
    strap(),
    driver(),
  ],
};
