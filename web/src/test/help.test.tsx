import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { HelpButton } from '../components/learn/HelpButton';
import { Providers, createQueryClient } from '../app/Providers';

describe('HELP-1 the learner\'s "I need help"', () => {
  it('asks with an optional note, then shows it is waiting and can be taken back', async () => {
    const send = vi.fn(async () => undefined);
    const { rerender } = render(<Providers client={createQueryClient()}><HelpButton open={null} send={send} /></Providers>);
    fireEvent.click(screen.getByRole('button', { name: 'I need help' }));
    fireEvent.change(screen.getByLabelText('What do you need help with? (optional)'), { target: { value: 'The cable will not click' } });
    fireEvent.click(screen.getByRole('button', { name: 'Ask for help' }));
    await waitFor(() => expect(send).toHaveBeenCalledWith(true, 'The cable will not click'));
    rerender(<Providers client={createQueryClient()}><HelpButton open={{ at: '2027-03-10T08:00:00Z', note: 'The cable will not click' }} send={send} /></Providers>);
    expect(screen.getByText('Your facilitator can see you need help.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: "I'm fine now" }));
    await waitFor(() => expect(send).toHaveBeenLastCalledWith(false, null));
  });

  it('ONE-1: names the class the request goes to, waiting or not', () => {
    const send = vi.fn(async () => undefined);
    const { rerender } = render(<Providers client={createQueryClient()}><HelpButton open={null} send={send} label="Tech support Dec2026 · 16:56" /></Providers>);
    expect(screen.getByText('Tech support Dec2026 · 16:56')).toBeInTheDocument();
    rerender(<Providers client={createQueryClient()}><HelpButton open={{ at: '2027-03-10T08:00:00Z', note: null }} send={send} label="Tech support Dec2026 · 16:56" /></Providers>);
    expect(screen.getByText('Tech support Dec2026 · 16:56')).toBeInTheDocument();
  });
});
