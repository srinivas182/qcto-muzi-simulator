import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { CohortDetail, CohortItem } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const base: CohortItem = {
  id: 'c1', name: 'Machine Learning', centre: { id: 'ce1', name: 'Rajeev Centre 2' }, programme: { id: 'p1', code: 'js', title: 'JavaScript Programmer' },
  version: 1, starts_on: '2026-12-01', ends_on: '2027-02-28', qcto_type: 'qualification', qcto_submitted_at: null, qcto_due_on: '2027-01-04', qcto_days_left: 5, qcto_qualification_id: null, readiness_type: '4', join_open: true, archived: false, learners: 2, counts: { enrolled: 2 }, facilitators: [],
};
const detail: CohortDetail = { ...base, join_code: 'ABCD2345', free_seats: 10, enrolments: [
  { id: 'e1', learner: { id: 'l1', name: 'Goli Hathi', id_masked: '••••1234', status: 'active' }, status: 'enrolled', holds_seat: true, progress: 0, seat_taken_at: '2026-12-20T09:00:00Z', started_at: null, ended_at: null, reason: null, seat_returns_on: '2027-01-08' },
  { id: 'e2', learner: { id: 'l2', name: 'Pinku Sharma', id_masked: '••••5678', status: 'active' }, status: 'enrolled', holds_seat: true, progress: 0, seat_taken_at: '2026-12-20T09:00:00Z', started_at: null, ended_at: null, reason: null, seat_returns_on: '2027-01-08' },
] };
const phone = (id: string, status: 'active' | 'pending') => ({ id, label: 'Chrome on Windows', status, at: '2026-12-25T08:00:00Z' });

/** OB-17: Varad's learner observations, 25 Dec 2026 (part 2). */
describe('OB-17 learner round 2', () => {
  it('#3 #7 a waiting phone that is another learner\'s cannot be approved; no phone says "No phone yet"', async () => {
    mockApi({
      '/cohorts/c1': { data: detail },
      '/cohorts/c1/phones': { data: [
        { enrolment_id: 'e1', name: 'Goli Hathi', active: null, pending: phone('d1', 'pending'), pending_same_as: 'Sonu Bhide' },
        { enrolment_id: 'e2', name: 'Pinku Sharma', active: null, pending: null },
      ] },
    }, session({ permissions: ['classes.view', 'learners.view', 'attendance.mark'], navigation: nav('admin', 'admin.cohorts') }));
    renderAt('/admin/cohorts/c1');
    expect(await screen.findByText(/This phone is already Sonu Bhide's check-in phone/)).toBeInTheDocument();
    const goli = screen.getByText(/This phone is already Sonu Bhide/).closest('li')!;
    expect(within(goli).queryByRole('button', { name: /Approve/ })).toBeNull();
    expect(within(goli).getByRole('button', { name: 'Decline' })).toBeInTheDocument();
    expect(screen.getByText('No phone yet')).toBeInTheDocument();
  });

  it('#4 the staff bell lists what waits, with where to go', async () => {
    mockApi({
      '/staff/today': { data: {} },
      '/staff/alerts': { data: { total: 3, items: [
        { kind: 'phones', count: 1, to: '/admin/cohorts/c1', cohort: 'Machine Learning' },
        { kind: 'countersign', count: 2, to: '/admin/cohorts/c1', cohort: 'Machine Learning' },
      ] } },
    }, session({ permissions: ['classes.view', 'learners.manage', 'attendance.mark'], navigation: nav('admin', 'admin.cohorts') }));
    renderAt('/admin');
    fireEvent.click(await screen.findByRole('button', { name: 'To do: 3' }));
    expect(screen.getByRole('link', { name: /1 check-in phone\(s\) to approve/ })).toHaveAttribute('href', '/admin/cohorts/c1');
    expect(screen.getByRole('link', { name: /2 induction checklist\(s\) to countersign/ })).toBeInTheDocument();
  });

  it('#5 a checklist link that is not yours says so instead of loading forever', async () => {
    mockApi({ '/learn/enrolments/e9/induction': () => new Response(JSON.stringify({ message: 'Not found' }), { status: 404, headers: { 'Content-Type': 'application/json' } }) },
      session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e9/induction');
    expect(await screen.findByText('This checklist is not yours, or it no longer exists', {}, { timeout: 5000 })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'My documents' })).toHaveAttribute('href', '/learn/documents');
  });
});
