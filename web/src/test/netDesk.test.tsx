import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { ScenarioContent } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';
import { generate } from '../sim/net/engine';
import { practiceContent } from '../sim/net/practice';

/** U2-4a: a network troubleshooting job played end to end at the command prompt. */
describe('command-line troubleshooter', () => {
  const job = { ticket: { text: 'Nothing on the network works on my PC.' }, cases: [] };
  const type = (cmd: string) => {
    fireEvent.change(screen.getByRole('textbox', { name: 'Type a command' }), { target: { value: cmd } });
    fireEvent.submit(screen.getByRole('textbox', { name: 'Type a command' }).closest('form')!);
  };

  it('diagnoses with ipconfig, names the evidence, fixes with netsh, proves it with ping and closes the ticket', async () => {
    const c = generate('gateway', 23);
    const content: ScenarioContent = practiceContent(job, 'gateway', 23);
    const { SimRunner } = await import('../components/sim/SimRunner');
    const onDone = vi.fn();
    render(<I18nProvider><SimRunner content={content} mode="job" customer={null} onMove={vi.fn()} onDone={onDone} onQuit={vi.fn()} /></I18nProvider>);
    expect(await screen.findByText('Find out what is wrong with the connection. What is the fault?')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'New fault (practice)' })).toBeNull(); // practice only
    type('ipconfig /all');
    const log = screen.getByRole('log', { name: 'Command prompt output' });
    expect(log).toHaveTextContent(`Default Gateway . . . . . . . . . : 10.0.${c.office.net}.254`);
    type('ifconfig');
    expect(log).toHaveTextContent("'ifconfig' is not recognized");
    // A wrong diagnosis first, then the right one.
    fireEvent.click(screen.getByRole('button', { name: 'The DNS server is wrong' }));
    expect(await screen.findByText('Not yet. Look again at what the commands tell you.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'The default gateway is wrong' }));
    fireEvent.click(await screen.findByRole('button', { name: 'ipconfig' }));
    expect(await screen.findByText('Fix it at the PC.')).toBeInTheDocument();
    type('netsh interface ip set address "Ethernet" dhcp');
    expect(await screen.findByText(/Prove it works/)).toBeInTheDocument(); // the engine ticked the fix
    type(`ping ${c.office.fileName}`);
    type('ping www.gov.za');
    fireEvent.change(await screen.findByRole('textbox', { name: /Close the ticket/ }), { target: { value: 'The gateway was typed in wrong. I set the PC back to automatic and checked the file server and a website.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Close the ticket' }));
    await waitFor(() => expect(onDone).toHaveBeenCalled());
    const [state] = onDone.mock.calls[0]!;
    expect(state.events.filter((e: { action: string }) => e.action === 'type').map((e: { value: string }) => e.value.split('=')[0])).toEqual(['fault', 'fault', 'evidence', 'fix', 'test', 'note']);
  });

  it('a cable fault is fixed at the PC itself, and practice offers a new fault on the spot', async () => {
    const content: ScenarioContent = practiceContent(job, 'cable', 11);
    const { SimRunner } = await import('../components/sim/SimRunner');
    render(<I18nProvider><SimRunner content={content} mode="practice" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    await screen.findByText('Find out what is wrong with the connection. What is the fault?');
    type('ipconfig');
    expect(screen.getByRole('log', { name: 'Command prompt output' })).toHaveTextContent('Media disconnected');
    expect(screen.getByRole('button', { name: 'Plug the network cable in' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'New fault (practice)' }));
    expect(await screen.findByText('A new fault on a new PC: practice only, not saved.')).toBeInTheDocument();
    expect(within(screen.getAllByRole('log')[0]!).getByText(/Microsoft Windows/)).toBeInTheDocument();
  });
});
