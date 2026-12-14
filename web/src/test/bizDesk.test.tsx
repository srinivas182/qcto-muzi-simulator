import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { I18nProvider } from '../lib/i18n';
import { generate, rands } from '../sim/biz/engine';
import { practiceContent } from '../sim/biz/practice';

/** P4-2: a business numbers job played end to end with the engine's answers, typed the way learners type rands. */
describe('business desk', () => {
  const job = { task: { title: 'Advise the owner.', detail: 'Use whole rands.' }, cases: [] };

  it('works through the numbers, reads "R 12 500" as 12500, and ends with advice and a note', async () => {
    const content = practiceContent(job, 5);
    const b = generate(5);
    const { SimRunner } = await import('../components/sim/SimRunner');
    const onDone = vi.fn();
    render(<I18nProvider><SimRunner content={content} mode="job" customer={null} onMove={vi.fn()} onDone={onDone} onQuit={vi.fn()} /></I18nProvider>);
    expect(await screen.findByText(`${b.owner}'s ${b.business} in ${b.place}`)).toBeInTheDocument();
    expect(screen.getAllByText(rands(b.price)).length).toBeGreaterThan(0);
    const answer = async (prompt: RegExp, value: string) => {
      fireEvent.change(await screen.findByRole('textbox', { name: prompt }), { target: { value } });
      fireEvent.click(screen.getByRole('button', { name: 'Check' }));
    };
    await answer(/total fixed costs/, '1');
    expect(await screen.findByText('Not right yet. Check your sum again.')).toBeInTheDocument();
    await answer(/total fixed costs/, rands(Number(b.answers.fixed)).replace('R', 'R '));
    await answer(/each sale contribute/, b.answers.contribution);
    await answer(/break even/, b.answers.breakeven);
    await answer(/Worst case/, b.answers.worst);
    await answer(/start-up capital/, `R${b.answers.capital}`);
    fireEvent.click(await screen.findByRole('button', { name: b.answers.decision }));
    fireEvent.change(await screen.findByRole('textbox', { name: /Your note to the owner/ }), { target: { value: 'The worst case still makes a profit, so start.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send the note' }));
    await waitFor(() => expect(onDone).toHaveBeenCalled());
    expect(onDone.mock.calls[0]![0].done).toBe(true);
  });
});
