import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { ScenarioContent } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';
import { winSteps } from '../sim/win/practice';

/** U2-4c: a Windows PC fixed end to end in the tools, and a dangerous move caught in a real job. */
describe('Windows fix-it desk', () => {
  const content = (fault: 'spooler' | 'malware', seed: number): ScenarioContent => ({
    scene: 'win-desk', pass_mark: 70, job: null, variants: [{ id: 'c1', start: {} }],
    steps: winSteps('c1', fault, seed), win: { ticket: null, cases: [{ id: 'c1', fault, seed }] },
  } as ScenarioContent);

  it('finds the stopped print spooler, starts it, prints a test page and closes the ticket', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    const onDone = vi.fn();
    render(<I18nProvider><SimRunner content={content('spooler', 5)} mode="job" customer={null} onMove={vi.fn()} onDone={onDone} onQuit={vi.fn()} /></I18nProvider>);
    expect(await screen.findByText(/Print Spooler service terminated unexpectedly/)).toBeInTheDocument(); // Event Viewer opens first
    fireEvent.click(screen.getByRole('button', { name: 'The Print Spooler service has stopped' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Services' }));
    expect(await screen.findByText('Fix it, safely.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('tab', { name: /Services/ }));
    fireEvent.click(screen.getAllByRole('button', { name: 'Start' })[0]!);
    expect(screen.getByRole('status')).toHaveTextContent('Print Spooler: started.');
    fireEvent.click(await screen.findByRole('button', { name: 'Print a test page' }));
    fireEvent.change(await screen.findByRole('textbox'), { target: { value: 'The print service had stopped. I started it and a test page printed.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Close the ticket' }));
    await waitFor(() => expect(onDone).toHaveBeenCalled());
    const [state] = onDone.mock.calls[0]!;
    expect(state.events.filter((e: { action: string }) => e.action === 'type').map((e: { value: string }) => e.value.split('=')[0])).toEqual(['fault', 'evidence', 'fix', 'verify', 'note']);
  });

  it('ending a Windows system process is reported as a mistake on the fix', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    render(<I18nProvider><SimRunner content={content('malware', 5)} mode="practice" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    fireEvent.click(await screen.findByRole('button', { name: 'A malicious program is running' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Task Manager' }));
    expect(await screen.findByText('Fix it, safely.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('tab', { name: /Task Manager/ }));
    const csrss = screen.getByText('csrss.exe').closest('div')!;
    fireEvent.click(csrss.querySelector('button')!);
    expect(screen.getByRole('status')).toHaveTextContent('Windows system process');
    expect(await screen.findByText('Not yet. Look again at what the tools show you.')).toBeInTheDocument();
  });
});
