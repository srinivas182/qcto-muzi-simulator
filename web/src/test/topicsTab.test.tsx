import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router';
import { describe, expect, it, vi } from 'vitest';
import { TopicsTab } from '../pages/hq/TopicsTab';
import { useEffect } from 'react';
import { I18nProvider, useI18n } from '../lib/i18n';

function HqWords({ children }: { children: React.ReactNode }) { const { needHq } = useI18n(); useEffect(() => needHq(), [needHq]); return <>{children}</>; }

/** U4-2: the programme as topic cards, and the topic editor with Generate what's missing for that topic. */
describe('U4-2 topic cards', () => {
  it('shows each topic, opens its editor and generates only for its outcomes', async () => {
    const topics = { version: 3, topics: [
      { number: 1, title: 'Boot faults', status: 'partly', questions: 3, outcomes: [{ code: 'TS-US14938-SO1', statement: 'Diagnose a PC that will not start' }],
        lessons: [{ id: 'l1', code: 'L1', title: 'Why a PC won’t boot', status: 'published', video: false, questions: 3 }], simulators: [], feedback: { open: 2, wrong: 1 } },
    ] };
    const posted: unknown[] = [];
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.includes('/topics')) return Response.json({ data: topics });
      if (url.includes('/build/estimate')) return Response.json({ data: { counts: { lesson: 0, simulator: 1, assessment: 1 }, make: { lessons: 0, jobs: 2, questions: 12, repairs: 0 }, estimate: { items: 2, zar: 4.2 }, month: { left: null }, ai: true } });
      if (url.endsWith('/build')) { posted.push(JSON.parse(String(init?.body))); return Response.json({ data: { status: 'running' } }, { status: 202 }); }
      return Response.json({}, { status: 404 });
    });
    render(<QueryClientProvider client={new QueryClient()}><I18nProvider><MemoryRouter><HqWords><TopicsTab code="technical-support" canAuthor /></HqWords></MemoryRouter></I18nProvider></QueryClientProvider>);
    const card = await screen.findByRole('button', { name: /Boot faults.*2 feedback/ }, { timeout: 4000 }); // the HQ words load on first use
    fireEvent.click(card);
    const drawer = await screen.findByRole('dialog');
    expect(within(drawer).getByText('3 questions: the topic quiz needs at least 5.')).toBeInTheDocument();
    expect(within(drawer).getByRole('link', { name: /Why a PC won’t boot/ })).toHaveAttribute('href', '/hq/programmes/technical-support/lessons/l1');
    expect(await within(drawer).findByText(/The build makes 0 lessons, about 2 simulator jobs and about 12 questions.*AI: ≈ R4\.20/)).toBeInTheDocument();
    fireEvent.click(within(drawer).getByRole('button', { name: "Generate what's missing" }));
    await waitFor(() => expect(posted).toHaveLength(1));
    expect(posted[0]).toEqual({ kinds: ['lesson', 'simulator', 'assessment'], outcomes: ['TS-US14938-SO1'], videos: false });
    vi.restoreAllMocks();
  });
});
