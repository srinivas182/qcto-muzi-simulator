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
});
