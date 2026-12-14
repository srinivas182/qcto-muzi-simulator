import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { LessonBlock } from '@simuwork/core';
import { lessonReading } from '@simuwork/core';
import { LessonView } from '../components/lesson/LessonView';
import { I18nProvider } from '../lib/i18n';

/** P3-1: a classroom lesson shows its common mistakes; its question bank is practised in tests, not shown here. */
describe('classroom lesson', () => {
  const blocks: LessonBlock[] = [
    { id: 'mis1', type: 'mistakes', wrongs: ['Opening the case first'], rights: ['Check the cable and the switch'], whys: ['Most "dead" PCs are unplugged.'] },
    { id: 'chk1', type: 'check', prompt: 'What do you check first?', options: ['The cable', 'The motherboard'], answer: 0, explain: 'Simple first.', outcome: null },
    { id: 'chk2', type: 'check', prompt: 'A bank question', options: ['A', 'B'], answer: 0, explain: 'x', outcome: null, bank: true },
  ];

  it('shows each mistake with the right way and why, and leaves the bank out', () => {
    render(<I18nProvider><LessonView blocks={blocks} assets={{}} scenarios={{}} /></I18nProvider>);
    expect(screen.getByText('Common mistakes')).toBeInTheDocument();
    expect(screen.getByText('Opening the case first')).toBeInTheDocument();
    expect(screen.getByText('Check the cable and the switch')).toBeInTheDocument();
    expect(screen.getByText('Most "dead" PCs are unplugged.')).toBeInTheDocument();
    expect(screen.getByText('What do you check first?')).toBeInTheDocument();
    expect(screen.queryByText('A bank question')).toBeNull();
  });

  it('reads the mistakes aloud in order', () => {
    expect(lessonReading([blocks[0]!])[0]!.text).toBe('Opening the case first. Check the cable and the switch. Most "dead" PCs are unplugged.');
  });
});
