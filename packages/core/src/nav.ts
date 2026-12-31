import type { NavItem } from './types';

/** Group menu items by section, keeping their configured order. */
export function sections(items: NavItem[]): [string, NavItem[]][] {
  const map = new Map<string, NavItem[]>();
  for (const item of items) map.set(item.section, [...(map.get(item.section) ?? []), item]);
  return [...map.entries()];
}

/**
 * Pages that sit under another menu item than their path says (Varad, 31 Dec 2026: inside a course the menu
 * highlighted Home, not Courses). A course and everything in it belongs to Courses; check-in and practical work
 * belong to Attendance.
 */
const UNDER: [string, string][] = [
  ['/learn/enrolments/', '/learn/courses/'],
  ['/learn/check-in', '/learn/attendance'],
  ['/learn/practical', '/learn/attendance'],
];

/** The menu item a path belongs to (longest matching path). */
export function activeItem(items: NavItem[], pathname: string): NavItem | undefined {
  const alias = UNDER.find(([from]) => pathname.startsWith(from));
  // Only when that menu item is there (a staff menu has no Courses item).
  const path = alias && items.some((i) => i.path === alias[1].replace(/\/$/, '')) ? alias[1] + pathname.slice(alias[0].length) : pathname;
  return [...items]
    .filter((i) => path === i.path || path.startsWith(i.path + '/'))
    .sort((a, b) => b.path.length - a.path.length)[0];
}
