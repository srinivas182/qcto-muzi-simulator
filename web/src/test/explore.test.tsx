import { fireEvent, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { SCENE_INFO, touchableIn, type LearnScenario } from '@simuwork/core';
import { PART_INFO } from '../sim/partInfo';
import { mockApi, renderAt } from './harness';

describe('W10 Explore the bench', () => {
  it('every part a learner can touch on a 3D workbench says what it is for', () => {
    const benches = Object.values(SCENE_INFO).filter((s) => (s.kit ?? 'bench') === 'bench');
    expect(benches.length).toBeGreaterThanOrEqual(6);
    for (const b of benches) {
      for (const id of touchableIn(b.id)) expect(PART_INFO[b.id]?.[id], `${b.id}/${id}`).toBeTruthy();
    }
  });

  it('a visitor explores the bench freely, then goes on to the guided run', async () => {
    const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [] as string[], sets: {}, wrong: [] };
    const sc: LearnScenario = {
      id: 's1', code: 'CPR-S02', title: 'A phone that won’t charge', summary: null, minutes: 6, content_version: 1, locale: 'en', lessons: {}, results: { practice: null, job: null },
      content: { scene: 'phone-bench', pass_mark: 70, variants: [], job: null, steps: [{ ...base, id: 'on', type: 'tap', target: 'phone-power', prompt: 'Try to switch it on.' }] },
    };
    mockApi({ '/site/taster': { data: { academy: 'Ubuntu Skills Academy', programme: { title: 'Cellphone Repair', slug: 'cellphone-repair' }, scenario: sc } } });
    renderAt('/try/cellphone-repair');
    fireEvent.click(await screen.findByRole('button', { name: 'Explore the bench' }));
    expect(screen.getByText('0 of 28 parts explored')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'USB power meter' }));
    expect(screen.getByText(/shows the volts and amps the phone draws/)).toBeInTheDocument();
    expect(screen.getByText('1 of 28 parts explored')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Show me how' }));
    expect(await screen.findByText('Tap the phone power button.')).toBeInTheDocument();
  });
});
