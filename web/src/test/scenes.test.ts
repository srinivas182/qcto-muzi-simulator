import { readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { SCENE_INFO, SCENES, touchableIn } from '@simuwork/core';
import { idsIn, look } from '../sim/kit';
import { SCENE_DEFS } from '../sim/scenes';
import { loadSceneDef, SCENE_IDS } from '../sim/scenes/load';
import { deskIds } from '../sim/desk/kit';
import { DESK_SCENES } from '../sim/desk/scenes';

const SERVER = resolve(process.cwd(), '../api/resources/scenes.json'); // vitest runs in web/
const KITS = resolve(process.cwd(), '../api/resources/scene-kits.json');

describe('3D scene kit', () => {
  it('every scene draws exactly the objects of its catalogue entry, with labels in all four languages', () => {
    const bench = Object.keys(SCENE_INFO).filter((k) => !SCENE_INFO[k]!.kit || SCENE_INFO[k]!.kit === 'bench');
    const desk = Object.keys(SCENE_INFO).filter((k) => SCENE_INFO[k]!.kit === 'desk');
    expect(Object.keys(SCENE_DEFS).sort()).toEqual(bench.sort());
    expect(Object.keys(DESK_SCENES).sort()).toEqual(desk.sort());
    for (const [id, info] of Object.entries(SCENE_INFO).filter(([, v]) => v.kit !== 'talk' && v.kit !== 'code' && v.kit !== 'git' && v.kit !== 'logs' && v.kit !== 'biz' && v.kit !== 'cli' && v.kit !== 'build' && v.kit !== 'win' && v.kit !== 'shift' && v.kit !== 'safety')) {
      const drawn = info.kit === 'desk' ? deskIds(DESK_SCENES[id]!) : idsIn(SCENE_DEFS[id]!);
      expect([...drawn].sort(), id).toEqual(Object.keys(info.objects).sort());
      for (const [obj, o] of Object.entries(info.objects)) {
        expect(Object.values(o.label).every((l) => l.trim() !== ''), `${id}/${obj}`).toBe(true);
      }
      // The Detailed download size is checked against the real files in models.test.ts.
    }
  });

  it('looks follow the scenario state (pc-bench side panel, phone battery connector)', () => {
    const pc = SCENE_DEFS['pc-bench']!.props.find((n) => n.kids?.some((k) => k.id === 'case-panel'))!.kids!.find((k) => k.id === 'case-panel')!;
    expect(look(pc, SCENES['pc-bench']!)).toMatchObject({ p: [0.215, 0, 0], v: true });
    expect(look(pc, { ...SCENES['pc-bench'], 'case-panel': 'open' }).p).toEqual([0.5, -0.25, 0.1]);
    // The phone (W1.4): parts move as you work, and mistakes leave marks.
    const kids = SCENE_DEFS['phone-bench']!.props.find((n) => n.kids?.some((k) => k.id === 'battery-plug'))!.kids!;
    const part = (id: string) => kids.find((k) => k.id === id)!;
    const start = SCENES['phone-bench']!;
    expect(look(part('battery-plug'), start).r).toEqual([0, 0, 0]);
    expect(look(part('battery-plug'), { ...start, 'battery-plug': 'disconnected' }).r[0]).toBeLessThan(0); // flipped up
    expect(look(part('screen-old'), { ...start, 'screen-old': 'lifted' }).r[2]).toBeGreaterThan(2); // hinged open
    expect(look(part('screen-old'), { ...start, 'screen-old': 'out' }).v).toBe(false);
    const short = part('screw-short');
    expect(look(short, { ...start, shield: 'off' }).v).toBe(false); // gone with the shield...
    expect(look(short, { ...start, shield: 'off', 'screw-short': 'tray' }).v).toBe(true); // ...unless it is on the mat
    expect(look(short, { ...start, shield: 'off', 'screw-short': 'tray' }).p).not.toEqual(look(short, start).p);
    const mark = part('board').kids!.find((k) => k.when?.some((r) => r.is === 'marked'))!;
    expect(look(mark, start).v).toBe(false);
    expect(look(mark, { ...start, board: 'marked' }).v).toBe(true);
  });

  it('C4: every 3D scene loads on its own, and the loaded definition is the same one', async () => {
    expect([...SCENE_IDS].sort()).toEqual(Object.keys(SCENE_DEFS).sort());
    for (const id of SCENE_IDS) expect(await loadSceneDef(id)).toBe(SCENE_DEFS[id]);
    expect(await loadSceneDef('nope')).toBeUndefined();
  });

  it('shown-only objects (screens, lamps) are not offered as buttons', () => {
    expect(touchableIn('phone-bench')).not.toContain('display');
    expect(touchableIn('pc-bench')).toContain('monitor'); // C3b: the stress-test step taps the monitor, also in the No 3D view
    expect(touchableIn('robot-cell')).not.toContain('lamp');
    expect(touchableIn('robot-cell')).toContain('padlock');
  });

  it('the server has the same objects and start states (api/resources/scenes.json)', () => {
    const expected = JSON.stringify(SCENES, null, 2) + '\n';
    const kits = JSON.stringify(Object.fromEntries(Object.entries(SCENE_INFO).map(([k, v]) => [k, v.kit ?? 'bench'])), null, 2) + '\n';
    if (process.env.UPDATE_SCENES) { writeFileSync(SERVER, expected); writeFileSync(KITS, kits); }
    expect(readFileSync(SERVER, 'utf8'), 'Run UPDATE_SCENES=1 npx vitest run scenes in web/ after changing a scene').toBe(expected);
    expect(readFileSync(KITS, 'utf8')).toBe(kits);
  });
});
