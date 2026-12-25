import { readdirSync, readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import en from '@simuwork/core/locales/en';
import { partOf } from '@simuwork/core/locales/parts';
import { splitLocale } from '../../plugins/localeParts';

const core = `${process.cwd()}/../packages/core/src/locales`;

describe('language parts', () => {
  for (const lang of ['zu', 'af', 'xh']) {
    it(`${lang}: the learner, staff and HQ parts together are the whole file, with no overlap`, () => {
      const src = readFileSync(`${core}/${lang}.ts`, 'utf8');
      const learner = splitLocale(src, 'learner');
      const account = splitLocale(src, 'account'); // OB-5c: joining, consent and account settings
      const play = splitLocale(src, 'play');
      const staff = splitLocale(src, 'staff');
      const qa = splitLocale(src, 'qa');
      const site = splitLocale(src, 'site'); // WT-1: website builder, applications, openings, legal pages
      const flow = splitLocale(src, 'flow'); // U7: apply to exit
      const hq = splitLocale(src, 'hq');
      const hqcode = splitLocale(src, 'hqcode');
      const sims = splitLocale(src, 'sims'); // U2-4c: the Technical Support desks' words load with the desks
      expect(Object.keys(learner).filter((k) => k in account || k in play || k in staff || k in qa || k in site || k in flow || k in hq || k in hqcode || k in sims)).toEqual([]);
      expect(Object.keys(play).filter((k) => k in sims)).toEqual([]);
      expect(sims['tsd.win.scan']).toBeTruthy();
      expect(Object.keys(hq).filter((k) => k in hqcode)).toEqual([]);
      expect(hqcode['cj.check']).toBeTruthy();
      expect(play['sim.showMe']).toBeTruthy();
      expect(account['consent.terms']).toBeTruthy();
      expect([...Object.keys(learner), ...Object.keys(account), ...Object.keys(play), ...Object.keys(staff), ...Object.keys(qa), ...Object.keys(site), ...Object.keys(flow), ...Object.keys(hq), ...Object.keys(hqcode), ...Object.keys(sims)].sort()).toEqual(Object.keys(en).sort());
      expect(qa['rv.signOff']).toBeTruthy();
      expect(flow['pj.title']).toBeTruthy();
      expect(Object.keys(qa).filter((k) => k in flow || k in site)).toEqual([]);
      expect(site['wb.trust']).toBeTruthy();
      expect(hq['ss.preview']).toBeTruthy();
      expect(learner['common.cancel']).toBeTruthy();
    });
  }

  it('every text a learner screen uses is in the learner part', () => {
    const dir = `${process.cwd()}/src`;
    const files = [...readdirSync(`${dir}/pages/learn`, { recursive: true, encoding: 'utf8' }).filter((f) => f.endsWith('.tsx')).map((f) => `${dir}/pages/learn/${f}`), `${dir}/components/qcto/QctoDetailsDrawer.tsx`];
    // PE-1b: a screen that loads the sims part itself (needSims, then waits for simsReady) may use it.
    const keys = files.flatMap((f) => { const src = readFileSync(f, 'utf8'); const own = src.includes('needSims()') && src.includes('simsReady'); return [...src.matchAll(/\bt\('([a-z][\w.]+)'/g)].map((m) => m[1]!).filter((k) => !(own && partOf(k) === 'sims')); });
    expect(keys.length).toBeGreaterThan(20);
    expect(keys.filter((k) => partOf(k) !== 'learner' && partOf(k) !== 'account' && partOf(k) !== 'play')).toEqual([]); // both always load (the sims part loads with the desks)
  });

  it('provider screens never need the HQ part', () => {
    const dir = `${process.cwd()}/src`;
    const walk = (d: string): string[] => readdirSync(d, { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? walk(`${d}/${e.name}`) : [`${d}/${e.name}`]));
    const files = walk(dir).filter((f) => /\.tsx?$/.test(f) && !f.includes('/pages/hq/') && !f.includes('/test/'));
    const keys = files.flatMap((f) => [...readFileSync(f, 'utf8').matchAll(/\bt\('([a-z][\w.]+)'/g)].map((m) => m[1]!));
    expect(keys.filter((k) => partOf(k) === 'hq')).toEqual([]);
  });
});
