import * as Linking from 'expo-linking';
import { act, cleanup, fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { mockApi, seed, session } from './helpers';

jest.mock('expo-linking', () => ({ ...jest.requireActual('expo-linking'), openURL: jest.fn(async () => true) }));

const settle = () => act(async () => { jest.advanceTimersByTime(1000); });
afterEach(async () => { await settle(); cleanup(); });

const wallet = [{ enrolment_id: 'e1', programme: 'Technical Support', class: 'TS February', documents: [
  { key: 'letter', state: 'ready', url: '/enrolments/e1/acceptance-letter', number: 'DOC-2027-000012', issued_at: '2027-02-01T09:00:00Z' },
  { key: 'induction', state: 'to_sign', url: null, sign: '/learn/enrolments/e1/induction' },
] }];

describe('SF-4e-2 my documents in the app', () => {
  it('opens a ready document through a one-time link', async () => {
    await seed({ signedIn: true });
    const url = 'https://ubuntu.example.test/api/v1/learn/documents/file/abc';
    const calls = mockApi({ '/session': { data: session() }, '/learn/documents': { data: wallet }, '/learn/documents/link': { data: { url, expires_in: 300 } } });
    await renderRouter('./app', { initialUrl: '/documents' });
    expect(await screen.findByText('Letter of registration and acceptance')).toBeOnTheScreen();
    expect(screen.getByText("Sign it on the academy's website: open My documents there.")).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByRole('button', { name: 'Open' })));
    await waitFor(() => expect(Linking.openURL).toHaveBeenCalledWith(url));
    expect(JSON.parse(String(calls.find((c) => c.path === '/learn/documents/link')!.init.body))).toEqual({ enrolment_id: 'e1', key: 'letter' });
  });
});
