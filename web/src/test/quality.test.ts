import { describe, expect, it } from 'vitest';
import { FINISHES, finishOf } from '../sim/kit';
import { isSlow, loadsModels, medianFrameMs, onWifi, parseChoice, startQuality, stepDown } from '../sim/quality';

const device = { dataSaver: false, hasModels: true, webgl2: true };

describe('3D quality (W1.1)', () => {
  it('C2: auto starts at Cinematic for everyone; its models come on Wi-Fi or without data saver, never over mobile data with it on', () => {
    expect(startQuality('auto', device)).toBe('cinematic');
    expect(startQuality('auto', { ...device, dataSaver: true })).toBe('cinematic');
    expect(loadsModels('cinematic', true, true)).toBe(true); // data saver, but on Wi-Fi
    expect(onWifi({ connection: { type: 'wifi' } })).toBe(true);
    expect(onWifi({ connection: { type: 'cellular' } })).toBe(false);
    expect(onWifi({})).toBe(false);
  });

  it('Detailed needs models and no data saver; otherwise it is Standard', () => {
    expect(startQuality('detailed', device)).toBe('detailed');
    expect(startQuality('detailed', { ...device, dataSaver: true })).toBe('standard');
    expect(startQuality('detailed', { ...device, dataSaver: true, wifi: true })).toBe('detailed');
    expect(startQuality('detailed', { ...device, hasModels: false })).toBe('standard');
  });

  it('Cinematic (C1.1) needs no models of its own; on data saver it keeps the lighting but skips the models', () => {
    expect(startQuality('cinematic', { ...device, dataSaver: true, hasModels: false })).toBe('cinematic');
    expect(loadsModels('cinematic', false)).toBe(true);
    expect(loadsModels('cinematic', true)).toBe(false);
    expect(loadsModels('detailed', false)).toBe(true);
    expect(loadsModels('standard', false)).toBe(false);
    expect(stepDown('cinematic')).toBe('standard');
    expect(parseChoice('cinematic')).toBe('cinematic');
    expect(startQuality('cinematic', { ...device, webgl2: false })).toBe('simple');
  });

  it('a phone without WebGL 2 always gets Simple', () => {
    expect(startQuality('detailed', { ...device, webgl2: false })).toBe('simple');
    expect(startQuality('standard', { ...device, webgl2: false })).toBe('simple');
  });

  it('steps down one level at a time, and reads old or unknown saved values safely', () => {
    expect(stepDown('detailed')).toBe('standard');
    expect(stepDown('standard')).toBe('simple');
    expect(stepDown('simple')).toBe('simple');
    expect(parseChoice('standard')).toBe('standard');
    expect(parseChoice(null)).toBe('auto');
    expect(parseChoice('fancy')).toBe('auto');
  });

  it('judges a phone by its middle frame after warming up, so one hiccup does not count', () => {
    const smooth = [200, 150, 90, 60, ...Array(20).fill(20), 120];
    expect(medianFrameMs(smooth)).toBe(20);
    expect(isSlow(smooth)).toBe(false);
    expect(isSlow([...Array(4).fill(30), ...Array(20).fill(60)])).toBe(true);
    expect(medianFrameMs([])).toBe(0);
  });

  it('every prop has a finish: glass when see-through, plastic otherwise', () => {
    expect(finishOf({ s: ['box', 1, 1, 1] })).toBe('plastic');
    expect(finishOf({ s: ['box', 1, 1, 1], see: 0.6 })).toBe('glass');
    expect(finishOf({ s: ['box', 1, 1, 1], m: 'rubber' })).toBe('rubber');
    for (const f of Object.values(FINISHES)) {
      expect(f.roughness).toBeGreaterThanOrEqual(0);
      expect(f.metalness).toBeLessThanOrEqual(1);
    }
  });
});
