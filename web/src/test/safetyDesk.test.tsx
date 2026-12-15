import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { ScenarioContent } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';
import { generate, hazardsOf } from '../sim/safety/engine';
import { safetySteps } from '../sim/safety/practice';

/** U2-4e: a workshop safety walk end to end, by touch. */
describe('workshop safety walk', () => {
  const content = (level: 1 | 2 | 3 | 4, seed: number): ScenarioContent => ({
    scene: 'safety-walk', pass_mark: 70, job: null, variants: [{ id: 'c1', start: {} }],
    steps: safetySteps('c1'), safety: { ticket: null, cases: [{ id: 'c1', level, seed }] },
  } as ScenarioContent);

  it('tags the hazards, makes them safe, does the maintenance in order and signs the log', async () => {
    const c = generate(1, 11);
    const { SimRunner } = await import('../components/sim/SimRunner');
    const onDone = vi.fn();
    render(<I18nProvider><SimRunner content={content(1, 11)} mode="job" customer={null} onMove={vi.fn()} onDone={onDone} onQuit={vi.fn()} /></I18nProvider>);
    expect(await screen.findByText('Walk the workshop: tap every hazard you see.')).toBeInTheDocument();
    for (const h of hazardsOf(c)) fireEvent.click(screen.getByRole('button', { name: h.text }));
    expect(await screen.findByText('Make each hazard safe: choose the right action.')).toBeInTheDocument();
    for (const h of hazardsOf(c)) {
      const group = screen.getByRole('radiogroup', { name: h.text });
      fireEvent.click(within(group).getByRole('radio', { name: h.actions!.find((a) => a.id === h.right)!.text }));
    }
    expect(await screen.findByText('Do the maintenance job: tap the steps in the right order.')).toBeInTheDocument();
    for (const st of c.procedure.steps) fireEvent.click(screen.getByRole('button', { name: st.text }));
    fireEvent.change(await screen.findByRole('textbox'), { target: { value: 'Made the workshop safe and finished the maintenance job.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Sign the log' }));
    await waitFor(() => expect(onDone).toHaveBeenCalled());
    const [state] = onDone.mock.calls[0]!;
    expect(state.events.filter((e: { action: string }) => e.action === 'type').map((e: { value: string }) => e.value.split('=')[0])).toEqual(['spot', 'act', 'maint', 'log']);
  });

  it('tapping something that is fine is a mistake', async () => {
    const c = generate(2, 23);
    const { SimRunner } = await import('../components/sim/SimRunner');
    render(<I18nProvider><SimRunner content={content(2, 23)} mode="practice" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    fireEvent.click(await screen.findByRole('button', { name: c.items.find((i) => !i.hazard)!.text }));
    expect(screen.getByRole('status')).toHaveTextContent('That one is fine');
  });
});
