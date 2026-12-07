import { describe, expect, it } from 'vitest';
import { newlineIndent, runTests, verdict } from '../sim/desk/code';
import { batteryUsed, checkPlan, flightVerdict, type Waypoint } from '../sim/desk/flight';
import { DESK_SCENES, VAT_TESTS } from '../sim/desk/scenes';

const ALL = [...VAT_TESTS.visible, ...VAT_TESTS.hidden];
const GOOD = "function withVat(price) {\n  if (typeof price !== 'number' || Number.isNaN(price) || price < 0) throw new Error('Invalid price');\n  return Math.round(price * 115) / 100;\n}";

describe('code editor (Sprint 11.1)', () => {
  it('runs the starter code against the tests and explains each failure', () => {
    const r = runTests(DESK_SCENES['code-desk']!.apps[1]!.blocks[0]!.kind === 'code' ? (DESK_SCENES['code-desk']!.apps[1]!.blocks[0] as { starter: string }).starter : '', VAT_TESTS.visible);
    expect(r.error).toBeNull();
    expect(r.results.map((x) => x.ok)).toEqual([true, true, false, false]);
    expect(r.results[2]).toMatchObject({ expected: '11.49', got: '11.4885' });
    expect(verdict(r)).toBe('fail:2/4');
  });

  it('a correct answer passes the visible and the hidden tests', () => {
    const r = runTests(GOOD, ALL);
    expect(r.results.every((x) => x.ok)).toBe(true);
    expect(verdict(r)).toBe('pass');
  });

  it('hidden tests catch code written only for the visible ones', () => {
    const cheat = "function withVat(p) { if (p === 100) return 115; if (p === 0) return 0; if (p === 9.99) return 11.49; throw new Error('no'); }";
    expect(verdict(runTests(cheat, VAT_TESTS.visible))).toBe('pass');
    expect(verdict(runTests(cheat, ALL))).toBe('fail:5/7');
  });

  it('reports syntax errors and keeps console output', () => {
    expect(runTests('function withVat( {', ALL).error).toMatch(/SyntaxError/);
    expect(runTests("console.log('hi', 2); function withVat(p) { return p; }", [{ name: 'x', call: 'withVat(1)', expect: 1 }]).logs).toEqual(['hi 2']);
  });

  it('indents after an opening bracket', () => {
    expect(newlineIndent('function f() {')).toBe('\n  ');
    expect(newlineIndent('  if (x) {')).toBe('\n    ');
    expect(newlineIndent('  return 1;')).toBe('\n  ');
  });
});

describe('flight planner (Sprint 11.2)', () => {
  const block = DESK_SCENES['flight-desk']!.apps[1]!.blocks[0]!;
  const map = (block as { map: Parameters<typeof checkPlan>[0] }).map;
  const ok = (wps: Waypoint[]) => Object.fromEntries(checkPlan(map, wps).map((c) => [c.key, c.ok]));
  const roofs = [{ x: 380, y: 420, h: 60 }, { x: 480, y: 370, h: 60 }, { x: 580, y: 420, h: 60 }];

  it('a safe plan around the school passes every rule', () => {
    const plan = [{ x: 330, y: 700, h: 60 }, ...roofs, { x: 640, y: 560, h: 60 }, { x: 660, y: 800, h: 40 }];
    expect(checkPlan(map, plan).filter((c) => !c.ok)).toEqual([]);
    expect(flightVerdict(checkPlan(map, plan))).toBe('ok');
  });

  it('flying straight over the school breaks the people rule', () => {
    expect(ok(roofs)).toMatchObject({ targets: true, people: false });
    expect(flightVerdict(checkPlan(map, roofs))).toBe('fail:people');
  });

  it('each rule catches its own mistake', () => {
    const around = (extra: Waypoint[]) => [{ x: 330, y: 700, h: 60 }, ...roofs, ...extra, { x: 640, y: 560, h: 60 }, { x: 660, y: 800, h: 40 }];
    expect(ok([{ x: 330, y: 700, h: 60 }, roofs[0]!])).toMatchObject({ targets: false });
    expect(ok(around([{ x: 760, y: 420, h: 60 }]))).toMatchObject({ nofly: false });
    expect(ok(around([{ x: 100, y: 300, h: 60 }]))).toMatchObject({ vlos: false });
    expect(ok(around([{ x: 580, y: 420, h: 140 }]))).toMatchObject({ height: false });
    const zigzag = around(Array.from({ length: 12 }, (_, i) => ({ x: i % 2 ? 150 : 640, y: 380 + i * 10, h: 100 })));
    expect(ok(zigzag)).toMatchObject({ battery: false });
  });

  it('a longer route uses more battery, and the reserve is shown honestly', () => {
    const near = batteryUsed(map, [{ x: 500, y: 700, h: 30 }]);
    const far = batteryUsed(map, [{ x: 500, y: 400, h: 30 }]);
    expect(far).toBeGreaterThan(near);
    expect(checkPlan(map, [{ x: 500, y: 400, h: 30 }]).find((c) => c.key === 'battery')!.detail).toBe(`${100 - far}%`);
  });
});
