import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

vi.mock('../lib/signingLocation', () => ({ signingLocation: async () => ({ latitude: -26.2485, longitude: 27.854, accuracy: 12, location: 'shared' }) }));

const S = '0f8fad5b-d9cb-469f-a165-70867728950e';
const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });

describe('"I\'m still here" for learners who checked in by signing in (Varad, 25 Dec 2026)', () => {
  it('asks on the Check in page and sends the answer with the location', async () => {
    const sent: Record<string, unknown>[] = [];
    mockApi({
      '/learn/attendance/still-here': { data: [{ session_id: S, class: 'TS March', ping: { id: 'p1', until: '2027-03-10T08:03:00Z' }, answered: false }] },
      [`/learn/attendance-sessions/${S}/still-here`]: (i?: RequestInit) => { sent.push(JSON.parse(String(i?.body))); return { data: [{ session_id: S, class: 'TS March', ping: { id: 'p1', until: '' }, answered: true }] }; },
      '/learn/attendance/phone': { data: { active: null, pending: null } },
    }, learner());
    renderAt('/learn/check-in');
    expect(await screen.findByText('Your facilitator asks: are you still here?')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: "I'm still here" }));
    await waitFor(() => expect(sent[0]).toMatchObject({ latitude: -26.2485, accuracy: 12 }));
    expect(await screen.findByText("Thanks, you're marked as still here.")).toBeInTheDocument();
  });

  it('says how far away the learner is when the answer comes from outside the centre', async () => {
    mockApi({
      '/learn/attendance/still-here': { data: [{ session_id: S, class: 'TS March', ping: { id: 'p1', until: '' }, answered: false }] },
      [`/learn/attendance-sessions/${S}/still-here`]: () => new Response(JSON.stringify({ message: 'x', errors: { location: ['too_far:840'] } }), { status: 422, headers: { 'Content-Type': 'application/json' } }),
      '/learn/attendance/phone': { data: { active: null, pending: null } },
    }, learner());
    renderAt('/learn/check-in');
    fireEvent.click(await screen.findByRole('button', { name: "I'm still here" }));
    expect(await screen.findByText(/about 840 m from the centre/)).toBeInTheDocument();
  });
});
