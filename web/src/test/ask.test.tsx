import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const status = (over = {}) => ({ data: { enabled: true, available: true, left: 30, listen: ['en', 'af', 'zu'], speak: ['en'], ...over } });
const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });

describe('J3a Ask', () => {
  it('answers a learner, with buttons to the right screen and the questions left today', async () => {
    const calls = mockApi({
      '/assistant': status(),
      '/learn/home': { data: { learner: null, enrolments: [] } },
      '/assistant/ask': { data: { answer: 'Start the practice test for unit 3.', links: [{ path: '/learn/enrolments/e1', label: 'My programme' }], left: 29 } },
    }, learner());
    renderAt('/learn');
    fireEvent.click(await screen.findByRole('button', { name: 'Ask' }));
    fireEvent.click(await screen.findByRole('button', { name: 'What should I do next?' }));
    expect(await screen.findByText('Start the practice test for unit 3.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /My programme/ })).toBeInTheDocument();
    expect(screen.getByText('29 questions left today')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Read aloud' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Speak your question' })).toBeInTheDocument();
    const post = calls.mock.calls.find(([u]) => String(u).endsWith('/assistant/ask'))!;
    expect(JSON.parse(post[1]!.body as string)).toMatchObject({ question: 'What should I do next?', page: '/learn', locale: 'en', history: [] });
    // The next question carries the chat so far (kept only in the panel).
    fireEvent.change(screen.getByLabelText('Type your question…'), { target: { value: 'And after that?' } });
    fireEvent.keyDown(screen.getByLabelText('Type your question…'), { key: 'Enter' });
    await waitFor(() => expect(calls.mock.calls.filter(([u]) => String(u).endsWith('/assistant/ask'))).toHaveLength(2));
    const second = calls.mock.calls.filter(([u]) => String(u).endsWith('/assistant/ask'))[1]!;
    expect(JSON.parse(second[1]!.body as string).history).toEqual([{ q: 'What should I do next?', a: 'Start the practice test for unit 3.' }]);
  });

  it('is hidden when the academy switched it off', async () => {
    mockApi({ '/assistant': status({ enabled: false }), '/learn/home': { data: { learner: null, enrolments: [] } } }, learner());
    renderAt('/learn');
    await screen.findAllByRole('link', { name: /home/i });
    await new Promise((r) => setTimeout(r, 50));
    expect(screen.queryByRole('button', { name: 'Ask' })).not.toBeInTheDocument();
  });

  it('is not offered to learners on an assessment screen', async () => {
    mockApi({ '/assistant': status() }, learner());
    renderAt('/learn/enrolments/e1/assessments');
    await screen.findAllByRole('link', { name: /home/i });
    await new Promise((r) => setTimeout(r, 50));
    expect(screen.queryByRole('button', { name: 'Ask' })).not.toBeInTheDocument();
  });

  it('shows staff suggestions and opens with Ctrl+J', async () => {
    mockApi({ '/assistant': status({ speak: [], listen: [] }) }, session({ navigation: nav('admin') }));
    renderAt('/admin');
    await screen.findByRole('button', { name: 'Ask' });
    fireEvent.keyDown(document, { key: 'j', ctrlKey: true });
    expect(await screen.findByRole('button', { name: 'Who has gone quiet this week?' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Speak your question' })).not.toBeInTheDocument();
  });

  it('J3b: suggests a reminder and sends it only after Confirm', async () => {
    const calls = mockApi({
      '/assistant': status({ speak: [], listen: [] }),
      '/assistant/ask': { data: { answer: 'Sipho Ndlovu has not started.', links: [], actions: [{ type: 'remind', enrolment_id: 'e9', learner: 'Sipho Ndlovu' }], left: 59 } },
      '/enrolments/e9/nudge': { data: { sent: true } },
    }, session({ permissions: ['learners.manage', 'classes.view'], navigation: nav('admin') }));
    renderAt('/admin');
    fireEvent.click(await screen.findByRole('button', { name: 'Ask' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Who has gone quiet this week?' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Send Sipho Ndlovu a reminder' }));
    expect(calls.mock.calls.some(([u]) => String(u).endsWith('/nudge'))).toBe(false); // nothing yet
    fireEvent.click(screen.getByRole('button', { name: 'Yes, send it' }));
    expect(await screen.findByText('Reminder sent to Sipho Ndlovu.')).toBeInTheDocument();
    expect(calls.mock.calls.filter(([u]) => String(u).endsWith('/enrolments/e9/nudge'))).toHaveLength(1);
  });

  it('J3b: My classes shows each class with quiet learners and the path', async () => {
    mockApi({ '/teach/classes': { data: { own: true, classes: [{ id: 'c1', name: 'TS February 2027', programme: 'Technical Support', centre: 'Durban', starts_on: '2027-02-01', ends_on: '2027-11-30',
      learners: 12, progress: 41, quiet: 3, units: [{ number: 1, title: 'US 14913: Safety', here: 4, quiet: 2, done: 8 }] }] } } },
    session({ permissions: ['classes.view'], navigation: nav('teach') }));
    renderAt('/teach');
    expect(await screen.findByRole('link', { name: 'TS February 2027' })).toHaveAttribute('href', '/admin/cohorts/c1');
    expect(screen.getByText('3 quiet for 7+ days')).toBeInTheDocument();
    expect(screen.getByText('1. US 14913: Safety')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Class mode/ })).toHaveAttribute('href', '/admin/cohorts/c1/class');
  });
});
