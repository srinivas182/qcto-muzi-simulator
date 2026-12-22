import { act, fireEvent, render, screen } from '@testing-library/react-native';
import { I18nProvider } from '../src/lib/i18n';
import { SettingsProvider } from '../src/lib/settings';
import { AcademyProvider } from '../src/lib/academy';
import { ThemeProvider } from '../src/ui/theme';
import { LessonView } from '../src/lesson/LessonView';
import type { LessonBlock } from '@simuwork/core';

/** SL-3: on the phone, a lesson shows its plan, then one part at a time; each point can carry an example. */
describe('lesson pages', () => {
  const blocks: LessonBlock[] = [
    { id: 'b1', type: 'narration', script: 'Thandi’s PC works again. Now you tell her.', audio_asset_id: null },
    { id: 'b2', type: 'keypoints', items: ['Say what was wrong', 'Say what you did'], examples: ['“A small part was loose.”', '“I pushed it back in.”'] },
    { id: 'b3', type: 'check', prompt: 'Which one would Thandi understand?', options: ['POST failed', 'A part was loose. I fixed it.'], answer: 1, explain: 'Simple words.', outcome: null },
  ];
  it('shows the plan, turns the pages with Next and Back, and shows each point with its example', async () => {
    await render(
      <SettingsProvider><I18nProvider><AcademyProvider><ThemeProvider>
        <LessonView blocks={blocks} assets={{}} scenarios={{}} dataSaver onAnswer={() => undefined} onTry={() => undefined} />
      </ThemeProvider></AcademyProvider></I18nProvider></SettingsProvider>,
    );
    expect(await screen.findByText('In this lesson')).toBeOnTheScreen();
    expect(screen.getByText('2. Learn 2 points, each with an example')).toBeOnTheScreen();
    expect(screen.getByText('Part 1 of 3')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Next: the steps')));
    expect(screen.getByText('Part 2 of 3')).toBeOnTheScreen();
    expect(screen.getByText(/A small part was loose/)).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Next: a question')));
    expect(screen.getByText('Which one would Thandi understand?')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Back')));
    expect(screen.getByText('Part 2 of 3')).toBeOnTheScreen();
  });
});
