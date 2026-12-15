import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { ScenarioContent } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';
import { generate } from '../sim/shift/engine';
import { shiftSteps } from '../sim/shift/practice';

/** U2-4d: a help-desk shift: priorities, the first ticket, and a ticket opening its own desk inside the shift. */
describe('help-desk shift', () => {
  const content = (level: 1 | 2 | 3 | 4, seed: number): ScenarioContent => ({
    scene: 'helpdesk-shift', pass_mark: 70, job: null, variants: [{ id: 'c1', start: {} }],
    steps: shiftSteps('c1', level, seed), shift: { ticket: null, cases: [{ id: 'c1', level, seed }] },
  } as ScenarioContent);

  it('sets each priority, picks the P1 ticket first, opens it at its desk and comes back to the queue', async () => {
    const s = generate(1, 11);
    const { SimRunner } = await import('../components/sim/SimRunner');
    render(<I18nProvider><SimRunner content={content(1, 11)} mode="practice" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    expect(await screen.findByRole('list', { name: 'Ticket queue' })).toBeInTheDocument();
    // A wrong priority is a mistake; the right one shows on the ticket.
    const wrong = s.tickets[0]!.priority === 'P4' ? 'P1' : 'P4';
    fireEvent.click(screen.getByRole('button', { name: wrong }));
    expect(await screen.findByText(/Not yet. Read the ticket again/)).toBeInTheDocument();
    for (const t of s.tickets) {
      fireEvent.click(screen.getByRole('button', { name: t.priority }));
    }
    expect(await screen.findByText('Which ticket do you work on first?')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: `Work on ${s.order[0]} first` }));
    fireEvent.click(await screen.findByRole('button', { name: `Open ${s.order[0]}` }));
    expect(await screen.findByText(new RegExp(`Working on ${s.order[0]}`))).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Back to the queue' }));
    expect(await screen.findByRole('list', { name: 'Ticket queue' })).toBeInTheDocument();
  });
});
