import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import type { ScenarioContent } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';

/** P2b-3: the Git simulator screen. */
describe('Git simulator', () => {
  const job = JSON.parse(readFileSync(join(__dirname, '../../../api/database/data/git/G01.json'), 'utf8')) as { content: { git: object } };
  const content = { scene: 'git-terminal', pass_mark: 70, job: null, variants: [], git: job.content.git,
    steps: [{ id: 'gitdone', type: 'type', target: 'git', prompt: 'Do it.', answers: ['pass'], hints: ['git add .'], why: '', outcome: 'JSP-PM01-PA0401', lesson: null, critical: false, only: [], sets: {}, wrong: [] }] } as unknown as ScenarioContent;
  const type = (cmd: string) => { const box = screen.getByLabelText('Git command'); fireEvent.change(box, { target: { value: cmd } }); fireEvent.keyDown(box, { key: 'Enter' }); };

  it('runs commands, shows the goals being met, and passes when every goal is met', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    const onDone = vi.fn();
    render(<I18nProvider><SimRunner content={content} mode="practice" customer={null} onMove={vi.fn()} onDone={onDone} onQuit={vi.fn()} /></I18nProvider>);
    expect(await screen.findByText('YOUR TASK · GIT')).toBeInTheDocument();
    expect(screen.getAllByText('0 of 3 goals')[0]).toBeInTheDocument();
    type('git status');
    expect(screen.getAllByText(/Untracked files:/).length).toBeGreaterThan(0);
    type('git add .');
    type('git commit -m "Add the fee table"');
    expect(screen.getAllByText(/\[main [0-9a-f]{7}\] Add the fee table/).length).toBeGreaterThan(0);
    expect(screen.getAllByText('3 of 3 goals')[0]).toBeInTheDocument();
    fireEvent.click(screen.getAllByRole('button', { name: /Check my work/ })[0]!);
    expect(onDone).toHaveBeenCalled();
  });

  it('a wrong command explains itself in the terminal', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    render(<I18nProvider><SimRunner content={content} mode="job" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    await screen.findByText('YOUR TASK · GIT');
    type('git comit -m "x"');
    expect(screen.getAllByText(/is not a git command here/).length).toBeGreaterThan(0);
    expect(screen.queryByText(/of 3 goals/)).not.toBeInTheDocument(); // a real job shows the goals only when you check
    fireEvent.click(screen.getAllByRole('button', { name: /Check my work/ })[0]!);
    expect(screen.getByRole('alert')).toHaveTextContent('Not every goal is met yet');
  });
});
