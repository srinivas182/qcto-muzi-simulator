import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { ScenarioContent } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';
import { generate } from '../sim/soc/engine';
import { practiceContent } from '../sim/soc/practice';

/** P4-1: a log investigation played end to end with the engine's own answers. */
describe('log desk', () => {
  const job = { task: { title: 'Find the attack.', detail: 'Office computers use 10.0.1.x addresses.' }, ticket: { from: 'Lindiwe', role: 'IT manager', text: 'Please check the logs.' }, cases: [] };

  it('finds the attack step by step: IP from a click, technique, first line, detail, response, note', async () => {
    const content: ScenarioContent = practiceContent(job, 'bruteforce', 11);
    const a = generate('bruteforce', 11).answers;
    const { SimRunner } = await import('../components/sim/SimRunner');
    const onDone = vi.fn();
    const onMove = vi.fn();
    render(<I18nProvider><SimRunner content={content} mode="job" customer={null} onMove={onMove} onDone={onDone} onQuit={vi.fn()} /></I18nProvider>);
    expect(await screen.findByText('Which IP address is attacking?')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'New logs' })).toBeNull(); // practice only

    // A wrong IP first, then a click on the attacker's IP fills the answer.
    fireEvent.change(screen.getByRole('textbox', { name: 'Which IP address is attacking?' }), { target: { value: '10.0.1.20' } });
    fireEvent.click(screen.getByRole('button', { name: 'Check' }));
    expect(await screen.findByText('Not right yet. Look at the logs again.')).toBeInTheDocument();
    fireEvent.click(screen.getAllByRole('button', { name: a.ip })[0]!);
    expect(screen.getByRole('textbox', { name: 'Which IP address is attacking?' })).toHaveValue(a.ip);
    fireEvent.click(screen.getByRole('button', { name: 'Check' }));

    fireEvent.click(await screen.findByRole('button', { name: a.technique }));
    // The first line: the search shows only the attacker's lines; click the first, then confirm.
    const line = await screen.findByRole('button', { name: new RegExp(`^${a.first} `) });
    fireEvent.click(line);
    fireEvent.click(screen.getByRole('button', { name: 'Confirm this line' }));
    fireEvent.change(await screen.findByRole('textbox', { name: 'Which account did the attacker get into?' }), { target: { value: a.detail } });
    fireEvent.click(screen.getByRole('button', { name: 'Check' }));
    fireEvent.click(await screen.findByRole('button', { name: a.action }));
    fireEvent.change(await screen.findByRole('textbox', { name: /Your incident note/ }), { target: { value: `Brute force from ${a.ip}: ${a.detail} was taken over, so I reset the password.` } });
    fireEvent.click(screen.getByRole('button', { name: 'Send the note' }));
    await waitFor(() => expect(onDone).toHaveBeenCalled());
    const [state] = onDone.mock.calls[0]!;
    expect(state.done).toBe(true);
    expect(state.events.filter((e: { action: string }) => e.action === 'type').map((e: { value: string }) => e.value.split('=')[0])).toEqual(['ip', 'ip', 'technique', 'first', 'detail', 'action', 'why']);
  });

  it('practice offers fresh logs, played on the spot and never reported', async () => {
    const content: ScenarioContent = { ...practiceContent(job, 'portscan', 3) };
    const { SimRunner } = await import('../components/sim/SimRunner');
    const onMove = vi.fn();
    render(<I18nProvider><SimRunner content={content} mode="practice" customer={null} onMove={onMove} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    fireEvent.click(await screen.findByRole('button', { name: 'New logs' }));
    expect(await screen.findByText(/Fresh logs with a new attack/)).toBeInTheDocument();
    const logs = screen.getAllByRole('region', { name: 'Logs' });
    expect(logs).toHaveLength(1);
    expect(within(logs[0]!).getByText(/of \d+ lines/)).toBeInTheDocument();
    onMove.mockClear();
    fireEvent.click(screen.getByRole('button', { name: 'Back to the job' }));
    expect(await screen.findByText('Which IP address is attacking?')).toBeInTheDocument();
  });
});
