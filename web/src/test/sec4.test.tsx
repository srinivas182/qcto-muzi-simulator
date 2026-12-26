import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const data = (blocks: { ip: string; reason: string; until: string }[]) => ({
  data: {
    alert_email: false,
    virus_scan: false,
    counts: [{ kind: 'login_failed', day: 12, week: 40 }, { kind: 'trap', day: 3, week: 9 }],
    blocks,
    top: [{ ip: '203.0.113.20', count: 12 }],
    events: [{ id: 'e1', kind: 'trap', ip: '198.51.100.7', country: 'NL', academy: null, who: null, detail: { path: '/.env' }, at: '2026-12-26T10:00:00+02:00' }],
  },
});

describe('SEC-4 HQ → Security', () => {
  it('shows what the attack watch saw and lifts a block', async () => {
    const lifted: string[] = [];
    mockApi({
      '/platform/security': () => data([{ ip: '198.51.100.7', reason: 'trap', until: '2026-12-27T10:00:00+02:00' }]),
      '/platform/security/blocks/198.51.100.7/lift': () => { lifted.push('198.51.100.7'); return data([]); },
    }, session({ area: 'platform', tenant: null, permissions: ['roles.manage_platform'], navigation: nav('hq', 'hq.security') }));
    renderAt('/hq/security');
    expect(await screen.findByRole('heading', { name: 'Security' })).toBeInTheDocument();
    expect(await screen.findByText(/SECURITY_ALERT_EMAIL/)).toBeInTheDocument();
    expect(screen.getByText('Wrong sign-ins')).toBeInTheDocument();
    expect(screen.getByText(/Virus scan of uploads: off/)).toBeInTheDocument();
    expect(screen.getAllByText('Attack paths tried').length).toBeGreaterThan(0);
    fireEvent.click(screen.getByRole('button', { name: 'Lift block' }));
    expect(await screen.findByText('No address is blocked right now.')).toBeInTheDocument();
    await waitFor(() => expect(lifted).toEqual(['198.51.100.7']));
  });
});
