import { describe, expect, it } from 'vitest';
import { activeItem } from '@simuwork/core';
import type { NavItem } from '@simuwork/core';

const item = (id: string, path: string): NavItem => ({ id, path, label: id, section: 'Learn', icon: 'house' });
const learner = [item('learn', '/learn'), item('learn.courses', '/learn/courses'), item('learn.attendance', '/learn/attendance')];

describe('activeItem (Varad, 31 Dec 2026)', () => {
  it('highlights Courses inside a course, and Attendance on check-in and practical work', () => {
    expect(activeItem(learner, '/learn/enrolments/e1/logbook')?.id).toBe('learn.courses');
    expect(activeItem(learner, '/learn/enrolments/e1')?.id).toBe('learn.courses');
    expect(activeItem(learner, '/learn/check-in')?.id).toBe('learn.attendance');
    expect(activeItem(learner, '/learn/practical')?.id).toBe('learn.attendance');
    expect(activeItem(learner, '/learn')?.id).toBe('learn');
  });
  it('keeps the longest match when the menu has no such item', () => {
    expect(activeItem([item('learn', '/learn')], '/learn/enrolments/e1')?.id).toBe('learn');
  });
});
