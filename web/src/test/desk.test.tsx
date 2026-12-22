import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { normaliseTyped, scoreRun, type ScenarioContent, type SimState } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';
import { evaluate, resolve, runCommand } from '../sim/desk/kit';

const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] };

describe('desktop kit: pure parts', () => {
  it('evaluates simple spreadsheet formulas for display, safely', () => {
    const cells: Record<string, number> = { B2: 41250, B3: 38900, B4: 45120, B5: -1270 };
    const c = (r: string) => cells[r] ?? 0;
    expect(evaluate('=SUM(B2:B5)', c)).toBe('124000');
    expect(evaluate('=b2+b3 + b4+b5', c)).toBe('124000');
    expect(evaluate('=AVERAGE(B2:B4)', c)).toBe('41756.67');
    expect(evaluate('=(B2-B3)*2', c)).toBe('4700');
    expect(evaluate('=alert(1)', c)).toBe('#ERROR');
    expect(evaluate('hello', c)).toBe('hello');
  });

  it('answers the terminal from the scene’s script, and says when a command is unknown', () => {
    expect(runCommand({ 'ipconfig /renew': 'IPv4 10.20.4.57' }, '  IPCONFIG   /renew ')).toBe('IPv4 10.20.4.57');
    expect(runCommand({}, 'rm -rf /')).toMatch(/'rm' is not a command here/);
    // SL-1: a missing command word or a typo is answered with the command to type.
    expect(runCommand({ 'ping 10.20.4.1': 'Reply' }, '10.20.4.1')).toBe('Not a command. Did you mean: ping 10.20.4.1');
    expect(runCommand({ 'ping 10.20.4.1': 'Reply' }, 'pign 10.20.4.1')).toBe('Not a command. Did you mean: ping 10.20.4.1');
  });

  it('typed answers match without case or extra spaces, on the device and the server', () => {
    expect(normaliseTyped('  =sum( B2 : B5 ) ')).toBe('=sum(b2:b5)');
    expect(normaliseTyped('ipconfig  /renew')).toBe('ipconfig /renew');
    const content = { scene: 'office-desk', pass_mark: 70, job: null, variants: [], steps: [{ ...base, id: 'total', type: 'type', target: 'cell-b6', prompt: 'Total', answers: ['=SUM(B2:B5)', '=B2+B3+B4+B5'] }] } as unknown as ScenarioContent;
    expect(scoreRun(content, [{ step: 'total', action: 'type', value: 'cell-b6=124000', t: 1 }, { step: 'total', action: 'type', value: 'cell-b6= =sum(b2:b5) ', t: 2 }], 'practice')).toMatchObject({ completed: true, score: 75 });
    expect(scoreRun(content, [{ step: 'total', action: 'type', value: 'mail-body==SUM(B2:B5)', t: 1 }], 'practice').completed).toBe(false); // right text, wrong place
  });

  it('elements change with the scenario state', () => {
    expect(resolve({ hidden: true, when: [{ o: 'crm-record', is: 'shown', hidden: false }] }, { 'crm-record': 'shown' }).hidden).toBe(false);
    expect(resolve({ badge: 'External', tone: 'warn', when: [{ o: 'mail-phish', is: 'reported', badge: 'Reported', tone: 'good' }] }, { 'mail-phish': 'reported' })).toMatchObject({ badge: 'Reported', tone: 'good' });
  });
});

describe('desktop kit: a run', () => {
  beforeEach(() => localStorage.clear());

  it('a learner reports the phishing mail, totals the sheet with a formula, and every move is scored', async () => {
    const content = { scene: 'office-desk', pass_mark: 70, job: null, variants: [], steps: [
      { ...base, id: 'phish', type: 'tap', target: 'mail-report', prompt: 'Deal with the suspicious email safely.', sets: { 'mail-phish': 'reported' }, wrong: [{ on: 'mail-phish', effect: 'none', message: 'Never open links in a suspicious email.' }] },
      { ...base, id: 'total', type: 'type', target: 'cell-b6', prompt: 'Total the sales in B6 with a formula.', answers: ['=SUM(B2:B5)'] },
      { ...base, id: 'saveit', type: 'tap', target: 'sheet-save', prompt: 'Save the spreadsheet.', sets: { 'sheet-save': 'saved' } },
    ] } as unknown as ScenarioContent;
    let last: SimState | null = null;
    const { SimRunner } = await import('../components/sim/SimRunner');
    render(<I18nProvider><SimRunner content={content} mode="practice" customer={null} onMove={(s) => { last = s; }} onDone={(s) => { last = s; }} onQuit={vi.fn()} /></I18nProvider>);

    fireEvent.click(await screen.findByRole('button', { name: /URGENT: your mailbox is full/ }));
    expect(await screen.findByText('Never open links in a suspicious email.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Report phishing' }));
    expect(await screen.findByText('Reported')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('tab', { name: /Sales Q3.xlsx/ }));
    fireEvent.click(screen.getByRole('button', { name: 'B6' }));
    const cell = screen.getByRole('textbox', { name: 'B6' });
    fireEvent.change(cell, { target: { value: '= sum(b2:b5)' } });
    fireEvent.submit(cell.closest('form')!);
    expect(await screen.findByText('124000')).toBeInTheDocument(); // the formula's result shows in the cell
    fireEvent.click(within(screen.getByRole('tabpanel')).getByRole('button', { name: 'Save' }));
    expect(last!.done).toBe(true);
    expect(scoreRun(content, last!.events, 'practice')).toMatchObject({ completed: true, score: 92 });
  });
});
