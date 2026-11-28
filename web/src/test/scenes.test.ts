import { readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { SCENE_INFO, SCENES, touchableIn } from '@simuwork/core';
import { idsIn, look, modelKb } from '../sim/kit';
import { SCENE_DEFS } from '../sim/scenes';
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
    for (const [id, info] of Object.entries(SCENE_INFO).filter(([, v]) => v.kit !== 'talk')) {
      const drawn = info.kit === 'desk' ? deskIds(DESK_SCENES[id]!) : idsIn(SCENE_DEFS[id]!);
      expect([...drawn].sort(), id).toEqual(Object.keys(info.objects).sort());
      for (const [obj, o] of Object.entries(info.objects)) {
        expect(Object.values(o.label).every((l) => l.trim() !== ''), `${id}/${obj}`).toBe(true);
      }
      if (info.kit !== 'desk') expect(modelKb(SCENE_DEFS[id]!), id).toBe(info.detail_kb ?? 0); // the Detailed switch shows the real download
    }
  });

  it('looks follow the scenario state (pc-bench side panel, phone battery connector)', () => {
    const pc = SCENE_DEFS['pc-bench']!.props.find((n) => n.kids?.some((k) => k.id === 'case-panel'))!.kids!.find((k) => k.id === 'case-panel')!;
    expect(look(pc, SCENES['pc-bench']!)).toMatchObject({ p: [0.215, 0, 0], v: true });
    expect(look(pc, { ...SCENES['pc-bench'], 'case-panel': 'open' }).p).toEqual([0.5, -0.25, 0.1]);
    const phone = SCENE_DEFS['phone-bench']!.props.find((n) => n.kids?.some((k) => k.id === 'battery-plug'))!.kids!.find((k) => k.id === 'battery-plug')!;
    expect(look(phone, SCENES['phone-bench']!).v).toBe(false); // hidden under the screen
    expect(look(phone, { ...SCENES['phone-bench'], 'screen-old': 'out' }).v).toBe(true);
    expect(look(phone, { ...SCENES['phone-bench'], 'screen-old': 'out', 'battery-plug': 'disconnected' }).p).toEqual([0.03, 0.02, 0.08]);
  });

  it('shown-only objects (screens, lamps) are not offered as buttons', () => {
    expect(touchableIn('pc-bench')).not.toContain('monitor');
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
