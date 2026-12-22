import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import * as fs from 'node:fs';
import { DESK_INPUTS, GLOSSARY, glossaryGroup, glossaryParts, sentenceTooLong, guideLine, simReducer, startRun, typedAdvice, typedMoves, type LearnScenario, type ScenarioContent } from '@simuwork/core';
import { DESK_SCENES } from '../sim/desk/scenes';
import type { Block } from '../sim/desk/kit';
import { mockApi, nav, renderAt, session } from './harness';

/** SL-1 (Srini, 22 Dec 2026): simulators a learner who struggles with reading can finish without help. */
const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [] as string[], sets: {}, wrong: [] };
const desk: ScenarioContent = {
  scene: 'helpdesk-desk', pass_mark: 70, variants: [], job: { minutes: 8, customer: 'Nomsa, the Durban branch manager: 14 staff have no VPN.' },
  steps: [
    { ...base, id: 'ping', type: 'type', target: 'term', prompt: 'Test the branch network. Use the command prompt.', answers: ['ping 10.20.4.1'] },
    // How AI-built content wrote a note step: "pick up" the note box and put it on the ticket.
    { ...base, id: 'note', type: 'place', target: 'ticket-note', slot: 'ticket-102', prompt: 'Write a short work note.' },
  ],
};

describe('SL-1 simple simulators: the shared rules', () => {
  it('knows every box a learner types into on each desk screen (checked against the screens)', () => {
    const found: Record<string, string[]> = {};
    for (const [id, sc] of Object.entries(DESK_SCENES)) {
      const ids: string[] = [];
      for (const app of sc.apps) for (const b of app.blocks as Block[]) {
        if (b.kind === 'field' || b.kind === 'console' || b.kind === 'code' || b.kind === 'flight') ids.push(b.id);
        if (b.kind === 'grid') for (const row of b.rows) for (const c of row) if (typeof c !== 'string') ids.push(c.id);
      }
      if (ids.length) found[id] = ids;
    }
    expect(found).toEqual(DESK_INPUTS);
    // The server's copy (it fixes AI drafts to fit the screen) is the same list.
    const php = fs.readFileSync(`${process.cwd()}/../api/app/Learning/PlainWords.php`, 'utf8');
    const server = Object.fromEntries([...php.matchAll(/'([a-z-]+-desk)' => \[([^\]]*)\]/g)].map((m) => [m[1], [...m[2]!.matchAll(/'([^']+)'/g)].map((x) => x[1])]));
    expect(server).toEqual(DESK_INPUTS);
  });

  it('SL-2: marks job words once, with the meaning for that kind of job', () => {
    expect(glossaryParts('Test whether the branch PC can ping its gateway. Then ping again.', 'it')).toEqual([
      { text: 'Test whether the branch PC can ' }, { text: 'ping', meaning: GLOSSARY.it.ping }, { text: ' its ' },
      { text: 'gateway', meaning: GLOSSARY.it.gateway }, { text: '. Then ping again.' },
    ]);
    expect(glossaryParts('Create a branch and commit.', 'code').filter((p) => p.meaning).map((p) => p.text)).toEqual(['branch', 'commit']);
    expect(glossaryParts('Switch off the wall socket switch.', 'it').some((p) => p.meaning)).toBe(false); // not a network switch
    expect(glossaryParts('The ram stick', 'it').some((p) => p.meaning)).toBe(false); // capitals only for RAM
    expect(glossaryGroup('git')).toBe('code');
    expect(sentenceTooLong('Open the ticket. Set the priority.', 18)).toBeNull();
    expect(sentenceTooLong('a '.repeat(20).trim() + '.', 18)).toBe(20);
  });

  it('says what to change in a nearly right answer', () => {
    expect(typedAdvice('10.20.4.1', ['ping 10.20.4.1'])).toEqual({ key: 'sim.near.missingStart', values: { typed: '10.20.4.1', word: 'ping', answer: 'ping 10.20.4.1' } });
    expect(typedAdvice('pign 10.20.4.1', ['ping 10.20.4.1'])?.key).toBe('sim.near.spelling');
    expect(typedAdvice('ping', ['ping 10.20.4.1'])?.key).toBe('sim.near.missingEnd');
    expect(typedAdvice('ping 10.20.4.1 now', ['ping 10.20.4.1'])?.key).toBe('sim.near.extra');
    expect(typedAdvice('/renew ipconfig', ['ipconfig /renew'])?.key).toBe('sim.near.order');
    expect(typedAdvice('  ', ['ping 10.20.4.1'])?.key).toBe('sim.near.empty');
    expect(typedAdvice('PING   10.20.4.1', ['ping 10.20.4.1'])).toBeNull(); // right
    expect(typedAdvice('shutdown now', ['ping 10.20.4.1'])).toBeNull(); // nothing specific to say
  });

  it('never asks to "pick up" a box on a screen, and writing in it does the step', () => {
    const name = (id: string) => id;
    expect(guideLine('helpdesk-desk', desk.steps[1]!, null, name)).toEqual({ key: 'sim.guide.writeIn', values: { name: 'ticket-note' } });
    expect(guideLine('pc-bench', { ...base, id: 'x', type: 'place', target: 'ram-new', slot: 'slot-a1', prompt: '' }, null, name).key).toBe('sim.guide.pick');
    let s = startRun(desk, 'practice', null);
    s = simReducer(s, { type: 'type', object: 'term', text: 'ping 10.20.4.1', t: 1 });
    for (const a of typedMoves('helpdesk-desk', s.steps[s.step], 'ticket-note', '14 users, no VPN. Router answers.', 2)) s = simReducer(s, a);
    expect(s.done).toBe(true);
    expect(s.events.map((e) => e.action)).toEqual(['type', 'place']); // scored on the server exactly as before
  });
});

describe('SL-1 simple simulators: a learner plays', () => {
  const scenario: LearnScenario = { id: 's9', code: 'TS-S04', title: 'A whole branch without VPN', summary: 'Test and escalate.', minutes: 8, content_version: 1, locale: 'en', lessons: {}, results: { practice: null, job: null }, content: desk };
  const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });
  beforeEach(() => { localStorage.clear(); (globalThis as { briefOn?: boolean }).briefOn = true; });
  afterEach(() => { (globalThis as { briefOn?: boolean }).briefOn = false; });

  it('opens with the job story, then guides with a "Type it" button and a box to write in', async () => {
    mockApi({ '/learn/enrolments/e1/scenarios/s9': { data: scenario } }, learner());
    renderAt('/learn/enrolments/e1/simulators/s9');
    fireEvent.click(await screen.findByRole('button', { name: 'Show me how' }));
    expect(await screen.findByText('Your job')).toBeInTheDocument();
    expect(screen.getByText(/Nomsa, the Durban branch manager/)).toBeInTheDocument();
    expect(screen.getByText('2 steps · about 8 min')).toBeInTheDocument();
    expect(screen.getByText('Test the branch network.')).toBeInTheDocument(); // the steps, first sentence each
    fireEvent.click(screen.getByRole('button', { name: 'Start the job' }));

    expect(await screen.findByText('Type this in the command prompt, then tap Enter:')).toBeInTheDocument();
    // SL-2: job words in the step have ⓘ with a one-line meaning.
    fireEvent.click(screen.getByRole('button', { name: 'What is “command prompt”?' }));
    expect(screen.getByRole('note')).toHaveTextContent('command prompt: A black window where you type commands to the computer.');
    fireEvent.click(screen.getByRole('button', { name: 'Type “ping 10.20.4.1” for me' }));
    expect(await screen.findByText('Type in the ticket work note, then tap Enter.')).toBeInTheDocument();
    expect(screen.queryByText(/Pick up/)).toBeNull();
    fireEvent.change(await screen.findByLabelText('Work note'), { target: { value: '14 users, no VPN. Router answers ping.' } });
    fireEvent.submit(screen.getByLabelText('Work note').closest('form')!);
    expect(await screen.findByRole('heading', { name: "You've seen how it's done" })).toBeInTheDocument();
  });

  it('a near miss says exactly what to change, not just "Not quite"', async () => {
    mockApi({ '/learn/enrolments/e1/scenarios/s9': { data: scenario } }, learner());
    renderAt('/learn/enrolments/e1/simulators/s9');
    fireEvent.click(await screen.findByRole('button', { name: 'Show me how' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Start the job' }));
    const prompt = await screen.findByLabelText('Command');
    fireEvent.change(prompt, { target: { value: '10.20.4.1' } });
    fireEvent.submit(prompt.closest('form')!);
    expect(await screen.findByRole('alert')).toHaveTextContent('Almost there. You typed 10.20.4.1. Put ping in front, like this: ping 10.20.4.1');
    expect(screen.getByText(/Not a command. Did you mean: ping 10.20.4.1/)).toBeInTheDocument();
    expect(screen.queryByText('Not quite.')).toBeNull();
  });
});
