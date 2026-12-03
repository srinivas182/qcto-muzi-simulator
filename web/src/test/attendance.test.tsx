import { act, fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import { attendanceLink, attendanceStreak, parseAttendanceQr, type AttendanceRegister, type MyAttendance } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

const S = '0f8fad5b-d9cb-469f-a165-70867728950e';
const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });
const facilitator = () => session({ permissions: ['attendance.mark', 'classes.view'], navigation: nav('admin') });
const mine: MyAttendance = { rate: 75, sessions: [
  { id: 's3', title: null, starts_at: '2027-03-10T07:00:00Z', open: true, status: null },
  { id: 's2', title: null, starts_at: '2027-03-09T07:00:00Z', open: false, status: 'late' },
  { id: 's1', title: null, starts_at: '2027-03-08T07:00:00Z', open: false, status: 'present' },
  { id: 's0', title: null, starts_at: '2027-03-07T07:00:00Z', open: false, status: 'absent' },
] };
const register: AttendanceRegister = {
  id: S, cohort: { id: 'c1', name: 'TS March' }, title: 'Networking', place: 'centre', starts_at: '2027-03-10T07:00:00Z', ends_at: '2027-03-10T10:00:00Z', grace_minutes: 15, closed: false,
  counts: { present: 1, late: 0, absent: 0, waiting: 1, flagged: 1 },
  rows: [
    { enrolment_id: 'e1', name: 'Sipho Ndlovu', status: 'present', flags: ['outside'], source: 'learner', checked_in_at: '2027-03-10T07:02:00Z', distance_m: 1100, reason: null, mark_id: 'm1', selfie: false },
    { enrolment_id: 'e2', name: 'Thandi Mokoena', status: 'waiting', flags: [], source: null, checked_in_at: null, distance_m: null, reason: null, mark_id: null, selfie: false },
  ],
  now: { code: '482913', qr: `simuwork:attend:${S}:482913`, seconds_left: 12 },
};

describe('Attendance helpers', () => {
  it('reads both QR forms and counts the streak, skipping the open session', () => {
    expect(parseAttendanceQr(`simuwork:attend:${S}:123456`)).toEqual({ session_id: S, code: '123456' });
    expect(parseAttendanceQr(attendanceLink('https://ubuntu.simuwork.co.za', S, '654321'))).toEqual({ session_id: S, code: '654321' });
    expect(parseAttendanceQr('https://evil.example/?x=1')).toBeNull();
    expect(attendanceStreak(mine.sessions)).toBe(2);
  });
});

describe('Learner check-in', () => {
  it('opens from the scanned link with the code filled in and celebrates the check-in', async () => {
    const calls = mockApi({ '/learn/attendance/check-in': { data: { status: 'present', flags: [], enrolment_id: 'e1' } } }, learner());
    renderAt(`/learn/check-in?s=${S}&c=482913`);
    expect(await screen.findByDisplayValue('482913')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Check in' }));
    expect(await screen.findByText("You're in!")).toBeInTheDocument();
    const post = calls.mock.calls.find(([u]) => String(u).includes('/learn/attendance/check-in'))!;
    const form = (post[1] as RequestInit).body as FormData;
    expect(form.get('session_id')).toBe(S);
    expect(form.get('code')).toBe('482913');
    expect(form.get('enrolment_id')).toBeNull();
  });

  it('shows my rate, streak and the at-risk warning; offline check-ins wait on the phone', async () => {
    let online = false;
    mockApi({
      '/learn/enrolments/e1/attendance': { data: mine },
      '/learn/attendance/check-in': () => { if (!online) throw new TypeError('Failed to fetch'); return { data: { status: 'present', flags: [] } }; },
    }, learner());
    renderAt('/learn/enrolments/e1/attendance');
    expect(await screen.findByText('75%')).toBeInTheDocument();
    expect(screen.getByText(/Below 80%/)).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Code'), { target: { value: '123 456' } });
    fireEvent.click(screen.getByRole('button', { name: 'Check in' }));
    expect(await screen.findByText('Saved — it sends when you are online')).toBeInTheDocument();
    const saved = JSON.parse(localStorage.getItem('sw.attendance')!) as { offline: boolean; enrolment_id: string; at: string }[];
    expect(saved[0]).toMatchObject({ offline: true, enrolment_id: 'e1' });
    online = true;
    await act(async () => { window.dispatchEvent(new Event('online')); });
    await waitFor(() => expect(localStorage.getItem('sw.attendance')).toBe('[]'));
  });
});

describe('Facilitator register', () => {
  it('shows the rotating code, the flags, and marks a learner by hand with a reason', async () => {
    const calls = mockApi({ [`/attendance-sessions/${S}`]: { data: register }, [`/attendance-sessions/${S}/marks`]: { data: register } }, facilitator());
    renderAt(`/teach/attendance/${S}`);
    expect(await screen.findByText('482 913')).toBeInTheDocument();
    expect(screen.getByText('1100 m from the centre')).toBeInTheDocument();
    fireEvent.click(screen.getAllByRole('button', { name: 'Change' })[1]!);
    const save = screen.getByRole('button', { name: 'Save changes' });
    expect(save).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Reason'), { target: { value: 'Phone battery flat' } });
    fireEvent.click(save);
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).includes('/marks') && (i as RequestInit).method === 'POST')).toBe(true));
    const post = calls.mock.calls.find(([u]) => String(u).includes('/marks'))!;
    expect(JSON.parse(String((post[1] as RequestInit).body))).toEqual({ enrolment_id: 'e2', status: 'present', reason: 'Phone battery flat' });
  });
});
