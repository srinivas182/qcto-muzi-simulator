import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { momentsOf, moodOf, scoreRun, simReducer, startRun, transcriptOf, type ScenarioContent, type SimState } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';

const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] };
const call = {
  scene: 'phone-call', pass_mark: 70, job: null, variants: [], steps: [
    { ...base, id: 'greet', type: 'choose', moment: 'greet', line: '', prompt: 'Answer the call.', options: ['Good morning, service desk.', 'Yes?'], answer: 0, wrong: [{ on: 'option:1', effect: 'customer', message: 'She is unsure who she reached.' }] },
    { ...base, id: 'verify', type: 'choose', moment: 'verify', critical: true, line: 'Please reset my password.', prompt: 'What first?', options: ['Reset it now.', 'Check who she is first.'], answer: 1 },
    { ...base, id: 'close', type: 'choose', moment: 'close', line: 'Thanks!', prompt: 'Close.', options: ['Anything else I can help with?', 'Bye.'], answer: 0 },
  ],
} as unknown as ScenarioContent;

describe('conversation kit', () => {
  it('mood, transcript and moments come from the same run the server scores', () => {
    let s = startRun(call, 'job');
    for (const index of [1, 0, 0, 1, 0]) s = simReducer(simReducer(s, { type: 'choose', index, t: 1 }), { type: 'dismiss' });
    expect(moodOf(s)).toBe(1); // wrong, right, wrong, right, right: -1 +1 -1 +1 +1
    expect(transcriptOf(s).map((x) => x.reply)).toEqual(['Good morning, service desk.', 'Check who she is first.', 'Anything else I can help with?']);
    expect(momentsOf(s)).toEqual([{ moment: 'greet', step: 'greet', ok: false }, { moment: 'verify', step: 'verify', ok: false }, { moment: 'close', step: 'close', ok: true }]);
    // Resetting the password before checking who it is fails the real job, even though the call ended well.
    expect(scoreRun(call, s.events, 'job')).toMatchObject({ completed: true, critical: true, passed: false });
  });

  it('shows the customer, their words and how they feel, and the replies as buttons', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    let last: SimState | null = null;
    render(<I18nProvider><SimRunner content={call} mode="practice" customer={null} onMove={(s) => { last = s; }} onDone={(s) => { last = s; }} onQuit={vi.fn()} /></I18nProvider>);
    expect(screen.getByText('Phone call')).toBeInTheDocument();
    expect(screen.getByText('The customer feels calm.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /3D/ })).toBeNull(); // no 3D or 2D switch in a conversation
    fireEvent.click(screen.getByRole('button', { name: 'Yes?' }));
    expect(screen.getByRole('alert')).toHaveTextContent('She is unsure who she reached.');
    expect(screen.getByText('The customer feels annoyed.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Good morning, service desk.' }));
    expect(screen.getByText('Please reset my password.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Check who she is first.' }));
    expect(screen.getByText('Thanks!')).toBeInTheDocument();
    expect(screen.getAllByText('Good morning, service desk.')).toHaveLength(1); // now in the transcript, no longer a button
    fireEvent.click(screen.getByRole('button', { name: 'Anything else I can help with?' }));
    expect(last!.done).toBe(true);
    expect(scoreRun(call, last!.events, 'practice').score).toBe(92);
  });
  it('with AI roleplay on, the learner types their own words; a failure falls back to the scripted replies', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    let last: SimState | null = null;
    const roleplay = vi.fn()
      .mockResolvedValueOnce({ turn: '11111111-1111-4111-8111-111111111111', ok: true, reply: 'Hi, it’s Lerato.', feedback: null })
      .mockResolvedValueOnce({ turn: '22222222-2222-4222-8222-222222222222', ok: false, reply: 'You didn’t check who I am?', feedback: 'Check her identity first.' })
      .mockRejectedValueOnce(new Error('503'));
    render(<I18nProvider><SimRunner content={call} mode="job" customer={null} roleplay={roleplay} onMove={(s) => { last = s; }} onDone={(s) => { last = s; }} onQuit={vi.fn()} /></I18nProvider>);
    expect(screen.queryByRole('button', { name: 'Yes?' })).toBeNull(); // typing first; the replies are one tap away
    const box = screen.getByLabelText('Say it your own way');
    fireEvent.change(box, { target: { value: 'Morning, IT desk here!' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));
    expect(await screen.findByText('Hi, it’s Lerato.')).toBeInTheDocument();
    expect(screen.getByText('Morning, IT desk here!')).toBeInTheDocument(); // the learner's own words in the transcript
    expect(roleplay).toHaveBeenCalledWith('greet', 'Morning, IT desk here!', null);

    fireEvent.change(screen.getByLabelText('Say it your own way'), { target: { value: 'Done, reset.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('“You didn’t check who I am?” Check her identity first.');
    fireEvent.change(screen.getByLabelText('Say it your own way'), { target: { value: 'Let me check.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));
    expect(await screen.findByText(/The AI customer isn’t available right now/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Check who she is first.' })); // scripted replies take over
    fireEvent.click(screen.getByRole('button', { name: 'Anything else I can help with?' }));
    expect(last!.done).toBe(true);
    expect(last!.events.filter((e) => e.turn).map((e) => e.value)).toEqual(['0', 'x']);
    expect(scoreRun(call, last!.events, 'job')).toMatchObject({ completed: true, critical: true, passed: false }); // a wrong typed reply on a critical step counts
  });
});
