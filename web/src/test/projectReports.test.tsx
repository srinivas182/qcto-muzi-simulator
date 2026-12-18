import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';
import { project } from './fixtures-project';

const withReports = {
  ...project,
  sla: [...project.sla, { key: 'report_1', label: 'Quarterly report 1', due_on: '2027-05-16', done_on: null }],
  tranches: [{ ...project.tranches[0]!, ready: true, pack_downloaded_at: null }, { ...project.tranches[0]!, id: 't2', name: 'Tranche 2', ready: false }],
};

/** U7-5a: reports from live data and claim packs on the project page. */
describe('U7-5a reports and claim packs', () => {
  it('makes a final report with issues and downloads a claim pack only when the tranche is ready', async () => {
    const calls = mockApi({
      '/projects/p1': { data: withReports },
      '/projects/p1/reports': (init?: RequestInit) => (init?.method === 'POST' ? { data: { id: 'd1', number: 'DOC-0009', subject: 'report_1', status: 'final', missing: [], created_at: null } } : { data: [] }),
      '/projects/p1/reports/d1/file': {},
      '/projects/p1/tranches/t1/claim-pack': {},
    }, session({ permissions: ['projects.view', 'projects.manage'], navigation: nav('admin.projects') }));
    renderAt('/admin/projects/p1');
    const card = await screen.findByRole('listitem', { name: 'Quarterly report 1' });
    fireEvent.click(within(card).getByRole('button', { name: 'Final' }));
    fireEvent.change(within(card).getByLabelText('Issues and actions this quarter'), { target: { value: 'One learner left for a job.' } });
    fireEvent.click(within(card).getByRole('button', { name: 'Make final report' }));
    await waitFor(() => {
      const post = calls.mock.calls.find(([u, i]) => String(u).endsWith('/projects/p1/reports') && (i as RequestInit | undefined)?.method === 'POST');
      expect(JSON.parse(String((post![1] as RequestInit).body))).toEqual({ key: 'report_1', final: true, issues: 'One learner left for a job.' });
    });

    const box = within(screen.getByLabelText('Reports and claim packs'));
    expect(box.getByRole('listitem', { name: 'Tranche 2' })).toHaveTextContent('2 evidence items still open');
    fireEvent.click(within(box.getByRole('listitem', { name: 'Tranche 1' })).getByRole('button', { name: 'Claim pack' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/tranches/t1/claim-pack'))).toBe(true));
  });
});
