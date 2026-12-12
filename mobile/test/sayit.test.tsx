import { fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import { AcademyProvider } from '../src/lib/academy';
import { I18nProvider } from '../src/lib/i18n';
import { SettingsProvider } from '../src/lib/settings';
import { SayIt } from '../src/sim/SayIt';
import { ThemeProvider } from '../src/ui/theme';
import { mockApi, seed } from './helpers';

/** M1: say a reply in a simulator in the app; the words are matched to the replies on screen. */
describe('Say your reply (app microphone)', () => {
  const replies = ['Good morning, IT service desk, this is Thabo', 'What do you want?', 'Hold on'];
  const wrap = (onPick: (i: number) => void) => render(
    <SettingsProvider><I18nProvider><AcademyProvider><ThemeProvider>
      <SayIt replies={replies} onPick={onPick} />
    </ThemeProvider></AcademyProvider></I18nProvider></SettingsProvider>,
  );

  it('records, sends the clip once, and picks the closest reply', async () => {
    await seed({ signedIn: true });
    const calls = mockApi({ '/learn/listen': { data: { text: 'good morning IT service desk this is Thabo' } } });
    const onPick = jest.fn();
    await wrap(onPick);
    await fireEvent.press(await screen.findByLabelText('Say your reply'));
    await fireEvent.press(await screen.findByLabelText('Stop and send'));
    await waitFor(() => expect(onPick).toHaveBeenCalledWith(0));
    const sent = calls.find((c) => c.path === '/learn/listen')!;
    expect(sent.init.method).toBe('POST');
    expect(sent.init.body).toBeInstanceOf(FormData);
  });

  it('shows what it heard when no reply is a clear match, so the learner taps one', async () => {
    await seed({ signedIn: true });
    mockApi({ '/learn/listen': { data: { text: 'banana' } } });
    const onPick = jest.fn();
    await wrap(onPick);
    await fireEvent.press(await screen.findByLabelText('Say your reply'));
    await fireEvent.press(await screen.findByLabelText('Stop and send'));
    expect(await screen.findByText(/You said: “banana”/)).toBeTruthy();
    expect(onPick).not.toHaveBeenCalled();
  });

  it('when the microphone is not allowed, says how to allow it', async () => {
    await seed({ signedIn: true });
    const audio = jest.requireMock('expo-audio') as { requestRecordingPermissionsAsync: jest.Mock };
    audio.requestRecordingPermissionsAsync.mockResolvedValueOnce({ granted: false });
    await wrap(jest.fn());
    await fireEvent.press(await screen.findByLabelText('Say your reply'));
    expect(await screen.findByText(/microphone is off for this app/)).toBeTruthy();
  });
});
