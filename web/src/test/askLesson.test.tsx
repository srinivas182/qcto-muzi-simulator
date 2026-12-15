import { fireEvent, render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { describe, expect, it, vi } from 'vitest';
import { AskCoach } from '../components/course/AskCoach';
import { I18nProvider } from '../lib/i18n';

/** U1-3: "Ask about this lesson" answers from the lesson only; without the AI it shows the lesson's own words. */
describe('Ask about this lesson', () => {
  it('shows the matching lesson passage, or says the lesson does not cover it', async () => {
    const replies = [{ answer: 'Always check the power cable first.', left: 29, source: 'lesson' }, { answer: '', left: 28, source: 'lesson' }];
    vi.spyOn(globalThis, 'fetch').mockImplementation(async () => new Response(JSON.stringify({ data: replies.shift() }), { status: 200, headers: { 'Content-Type': 'application/json' } }));
    render(<QueryClientProvider client={new QueryClient()}><I18nProvider><AskCoach eid="e1" lessonId="l1" /></I18nProvider></QueryClientProvider>);
    fireEvent.click(screen.getByRole('button', { name: 'Ask about this lesson' }));
    expect(await screen.findByText('Answers come from this lesson only. Your question is not stored.')).toBeInTheDocument();
    const box = screen.getByRole('textbox');
    fireEvent.change(box, { target: { value: 'Why the cable first?' } });
    fireEvent.submit(box.closest('form')!);
    expect(await screen.findByText('Always check the power cable first.')).toBeInTheDocument();
    expect(screen.getByText('These are the lesson\'s own words that match your question.')).toBeInTheDocument();
    fireEvent.change(box, { target: { value: 'Who won the rugby?' } });
    fireEvent.submit(box.closest('form')!);
    expect(await screen.findByText('This lesson doesn\'t cover that. Ask your trainer.')).toBeInTheDocument();
    vi.restoreAllMocks();
  });
});
