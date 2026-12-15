import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { ScenarioContent } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';
import { generate } from '../sim/netbuild/engine';
import { netBuildSteps } from '../sim/netbuild/practice';

/** U2-4b: a small office built end to end on the floor plan, by touch. */
describe('network builder', () => {
  const content = (kind: 'build' | 'fix', level: 1 | 2 | 3 | 4, seed: number, fault: 'dhcp-off' | null = null): ScenarioContent => ({
    scene: 'net-build', pass_mark: 70, job: null, variants: [{ id: 'c1', start: {} }],
    steps: netBuildSteps({ id: 'c1', kind, level, seed, fault }),
    netbuild: { ticket: null, cases: [{ id: 'c1', kind, level, seed, fault }] },
  } as ScenarioContent);
  const plan = () => screen.getAllByRole('region').find((r) => r.getAttribute('aria-label') === 'Server cupboard')!.parentElement!;
  const tile = (name: string) => within(plan()).getByRole('button', { name: new RegExp(`^${name}`) });
  const cable = (a: string, b: string) => { fireEvent.click(tile(a)); fireEvent.click(screen.getByRole('button', { name: 'Cable from here' })); fireEvent.click(tile(b)); };

  it('cables the office, sets DHCP and a fixed printer address, tests with ping and hands over', async () => {
    const c = generate('build', 1, 11);
    const { SimRunner } = await import('../components/sim/SimRunner');
    const onDone = vi.fn();
    render(<I18nProvider><SimRunner content={content('build', 1, 11)} mode="job" customer={null} onMove={vi.fn()} onDone={onDone} onQuit={vi.fn()} /></I18nProvider>);
    expect(await screen.findByText('Cable the office: every device to a switch, the switches to the router.')).toBeInTheDocument();
    // A PC can't plug into another PC.
    cable('PC 1', 'PC 2');
    expect(screen.getByRole('alert')).toHaveTextContent('not to each other');
    cable('Router', 'Switch 1');
    for (const d of ['PC 1', 'PC 2', 'PC 3', 'Printer']) cable('Switch 1', d);
    expect(await screen.findByText(/Give everyone an address/)).toBeInTheDocument(); // cabling ticked itself
    fireEvent.click(tile('Router'));
    fireEvent.click(screen.getByRole('checkbox', { name: 'Hand out addresses (DHCP)' }));
    fireEvent.click(tile('Printer'));
    fireEvent.click(screen.getByRole('radio', { name: 'Use a fixed address' }));
    fireEvent.change(screen.getByRole('textbox', { name: 'IP address' }), { target: { value: `10.0.${c.net}.20` } });
    fireEvent.change(screen.getByRole('textbox', { name: 'Default gateway' }), { target: { value: `10.0.${c.net}.1` } });
    expect(await screen.findByText(/Test it: from a PC/)).toBeInTheDocument();
    fireEvent.click(tile('PC 1'));
    fireEvent.click(screen.getByRole('button', { name: 'Ping the internet' }));
    fireEvent.click(screen.getByRole('button', { name: 'Ping the Printer' }));
    expect(screen.getByRole('log', { name: 'Ping results' })).toHaveTextContent('PC 1 → Printer: reply');
    fireEvent.change(await screen.findByRole('textbox', { name: /handover note/ }), { target: { value: 'Cabled everything to Switch 1, DHCP on, printer fixed at .20.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Close the ticket' }));
    await waitFor(() => expect(onDone).toHaveBeenCalled());
    const [state] = onDone.mock.calls[0]!;
    expect(state.events.filter((e: { action: string }) => e.action === 'type').map((e: { value: string }) => e.value.split('=')[0])).toEqual(['connect', 'address', 'test', 'note']);
  });

  it('a fix job: name the fault, then fix it (DHCP was off)', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    render(<I18nProvider><SimRunner content={content('fix', 3, 11, 'dhcp-off')} mode="practice" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    fireEvent.click(await screen.findByRole('button', { name: 'The router is not handing out addresses (DHCP is off)' }));
    expect(await screen.findByText('Fix it.')).toBeInTheDocument();
    fireEvent.click(tile('Router'));
    fireEvent.click(screen.getByRole('checkbox', { name: 'Hand out addresses (DHCP)' }));
    expect(await screen.findByText(/Test it: from a PC/)).toBeInTheDocument();
  });
});
