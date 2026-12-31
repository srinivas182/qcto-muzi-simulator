import { Suspense, lazy, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, NavLink, useLocation, useNavigate } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { AccessGuard } from '../../app/access';
import { api } from '../../lib/api';
import { activeItem, sections, intlLocale } from '@simuwork/core';
import { ChevronDown, ChevronsLeft, ChevronsRight, Compass, KeyRound, LogOut, Menu, Search, ShieldAlert } from 'lucide-react';
import { AREA } from '../../lib/area';
import { navIcon } from '../../lib/icons';
import { DetailsGate } from '../learn/DetailsGate';
import { InductionFirst } from '../learn/InductionFirst';
import { LOCALES, sectionKey, useI18n, type Locale } from '../../lib/i18n';
import { homePath, useSignOut } from '../../lib/session';
import { applyTheme, isDark } from '../../lib/theme';
import type { NavItem, Session } from '@simuwork/core';
import { Avatar, cx, Drawer, Kbd } from '../ui';
import { AskButton } from '../assistant/AskButton';
import { CentrePicker } from './CentrePicker';
import { CommandPalette } from './CommandPalette';
import { ConsentGate } from './ConsentGate';
import { LanguageMenu, MenuItem, Popover, ThemeMenu, useChangeLocale } from './Menus';
import { LearnerBar } from './LearnerBar';
import { StaffBell } from './StaffBell';
import type { PaletteItem } from './palette';
import { TOUR_EVENT } from './tourEvent';
// The first-run tour loads after the shell (it is not needed for the first paint): keeps the first load under budget.
const Tour = lazy(() => import('./Tour').then((m) => ({ default: m.Tour })));

const COLLAPSE_KEY = 'sw-nav-collapsed';
const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);

function BrandMark({ session, collapsed }: { session: Session; collapsed: boolean }) {
  const { t } = useI18n();
  const branding = session.tenant?.branding;
  const name = branding?.display_name ?? t('auth.hqTitle');
  return (
    <div className="flex h-16 items-center gap-3 px-4">
      {branding?.logo_url ? (
        <img src={branding.logo_url} alt="" className="size-9 shrink-0 rounded-xl bg-white object-contain p-1" />
      ) : (
        <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand text-[15px] font-bold text-white shadow-inner">
          {name.slice(0, 1)}
        </span>
      )}
      {!collapsed && (
        <div className="min-w-0">
          <div className="truncate text-[15px] font-bold text-white">{name}</div>
          {AREA === 'hq' && <div className="text-[11px] font-semibold uppercase tracking-[0.14em] text-accent">{t('shell.hq')}</div>}
        </div>
      )}
    </div>
  );
}

/** Scroll only the menu (never the page) so the current item is visible. */
function revealInMenu(menu: HTMLElement | null) {
  const el = menu?.querySelector<HTMLElement>('[aria-current="page"]');
  if (!el || !menu || menu.scrollHeight <= menu.clientHeight) return;
  const top = el.offsetTop - menu.offsetTop;
  if (top < menu.scrollTop || top + el.offsetHeight > menu.scrollTop + menu.clientHeight) {
    menu.scrollTop = top - menu.clientHeight / 2;
  }
}

const FOLDED_KEY = 'sw.menu.folded';
/** Folded groups on this device; the first time, HQ's Tools group starts folded so the everyday menu stays short. */
function readFolded(): string[] {
  try { const v = localStorage.getItem(FOLDED_KEY); return v === null ? ['Tools'] : (JSON.parse(v) as string[]); } catch { return ['Tools']; }
}

/**
 * U5-2/U5-3 (approved previews T1 and H1): the everyday pages (a provider: Home, Classes, Learners, Reports, Seats; HQ:
 * Programmes, Providers, Packages, Reviews, Integrations) come first in the side menu; people with only a few pages
 * see them all as they are.
 */
export const TOP_IDS = ['admin', 'admin.cohorts', 'teach', 'admin.learners', 'admin.reports', 'admin.licences', 'assess', 'moderate', 'mentor', 'review',
  'hq.programmes', 'hq.providers', 'hq.prices', 'hq.review', 'hq.settings'];
export const TOP_MAX = 5;

export function topItems(items: NavItem[]): { top: NavItem[]; more: NavItem[] } {
  if (items.length <= TOP_MAX + 1) return { top: [], more: items };
  const has = (id: string) => items.some((i) => i.id === id);
  // A manager's Classes already covers "My classes"; a facilitator without it keeps My classes.
  const ids = TOP_IDS.filter((id) => !(id === 'teach' && has('admin.cohorts')));
  const top = ids.map((id) => items.find((i) => i.id === id)).filter((i): i is NavItem => i !== undefined).slice(0, TOP_MAX);
  return { top, more: items.filter((i) => !top.includes(i)) };
}

/**
 * The side menu. Groups fold (remembered on this device; the group with the current page always stays open), and
 * the menu scrolls on its own with a thin scrollbar that shows only on hover, plus soft edges when there is more.
 */
function NavList({ items, collapsed, onNavigate }: { items: NavItem[]; collapsed: boolean; onNavigate?: () => void }) {
  const { t, tx } = useI18n();
  const location = useLocation();
  const current = activeItem(items, location.pathname);
  const [folded, setFolded] = useState<string[]>(readFolded);
  const toggle = (section: string) => setFolded((f) => {
    const next = f.includes(section) ? f.filter((x) => x !== section) : [...f, section];
    try { localStorage.setItem(FOLDED_KEY, JSON.stringify(next)); } catch { /* private mode */ }
    return next;
  });
  // U5 (Srini, 16 Dec 2026: "always good to have menu left side"): the everyday pages sit first, then the other groups.
  const { top, more: rest } = topItems(items);
  // 20 Dec 2026 (Srini): a number on the menu for what waits for a person (new applications to call).
  const wantsCounts = AREA === 'tenant' && items.some((i) => ['admin.applications', 'admin.cohorts', 'teach'].includes(i.id)); // OB-17: and Classes
  const counts = useQuery({ queryKey: ['nav-counts'], enabled: wantsCounts, refetchInterval: 60_000, staleTime: 30_000, retry: false,
    queryFn: async () => (await api<{ data: Record<string, number> }>('/nav/counts')).data });
  const link = (item: NavItem, label: string) => {
    const Icon = navIcon(item.icon);
    const n = counts.data?.[item.id] ?? 0;
    const active = current?.id === item.id;
    return (
      // A plain Link: NavLink would set aria-current from its own route match, not from activeItem (31 Dec 2026).
      <Link
        to={item.path}
        data-tour={`nav:${item.id}`}
        onClick={onNavigate}
        title={collapsed ? label : undefined}
        aria-current={active ? 'page' : undefined}
        className={cx(
          'group relative flex h-9 items-center gap-3 rounded-xl px-3 text-[14px] font-medium transition',
          active ? 'bg-white/12 text-white' : 'text-white/70 hover:bg-white/[0.07] hover:text-white',
          collapsed && 'justify-center px-0',
        )}
      >
        {active && <span aria-hidden className="absolute left-0 top-2 bottom-2 w-[3px] rounded-full bg-accent" />}
        <Icon className="size-[18px] shrink-0" aria-hidden />
        {!collapsed && <span className="truncate">{label}</span>}
        {n > 0 && (collapsed
          ? <span aria-label={t('apl.waitingN', { n })} className="absolute right-1.5 top-1.5 size-2 rounded-full bg-[#F04438]" />
          : <span aria-label={t('apl.waitingN', { n })} className="ml-auto inline-flex min-w-5 items-center justify-center rounded-full bg-[#F04438] px-1.5 text-[11px] font-bold leading-5 text-white">{n > 99 ? '99+' : n}</span>)}
      </Link>
    );
  };
  const [edges, setEdges] = useState({ top: false, bottom: false });
  const nav = useRef<HTMLElement | null>(null);
  const measure = (el: HTMLElement | null) => {
    if (!el) return;
    const top = el.scrollTop > 2;
    const bottom = el.scrollTop + el.clientHeight < el.scrollHeight - 2;
    setEdges((e) => (e.top === top && e.bottom === bottom ? e : { top, bottom }));
  };  // Bring the current page into view only when the page changes, never while the person is scrolling the menu.
  useEffect(() => { revealInMenu(nav.current); measure(nav.current); }, [location.pathname]); // eslint-disable-line react-hooks/exhaustive-deps


  return (
    <nav aria-label="Main" ref={nav} onScroll={(e) => measure(e.currentTarget)}
      className={cx('sw-menu-scroll flex-1 overflow-y-auto px-3 pb-4', edges.top && 'sw-fade-top', edges.bottom && 'sw-fade-bottom')}>
      {top.length > 0 && (
        <ul aria-label={t('shell.everyday')} className="mb-2 space-y-0.5 border-b border-white/10 pb-3">
          {top.map((item) => <li key={item.id}>{link(item, tx('nav.top.' + item.id, tx('nav.' + item.id, item.label)))}</li>)}
        </ul>
      )}
      {sections(rest).map(([section, list]) => {
        const hasCurrent = list.some((i) => i.id === current?.id);
        const open = collapsed || hasCurrent || !folded.includes(section);
        const title = tx(sectionKey(section), section);
        return (
          <div key={section} className="mt-3 first:mt-0">
            {!collapsed && (
              <button type="button" onClick={() => toggle(section)} aria-expanded={open} disabled={hasCurrent}
                className="group/sec flex w-full items-center justify-between rounded-lg px-3 pb-1 pt-0.5 text-left text-[11px] font-bold uppercase tracking-[0.12em] text-white/45 hover:text-white/70 disabled:hover:text-white/45">
                <span>{title}</span>
                {!hasCurrent && <ChevronDown aria-hidden className={cx('size-3.5 opacity-0 transition group-hover/sec:opacity-100', !open && '-rotate-90 opacity-100')} />}
              </button>
            )}
            {open && (
              <ul className="space-y-0.5">
                {list.map((item) => <li key={item.id}>{link(item, tx('nav.' + item.id, item.label))}</li>)}
              </ul>
            )}
          </div>
        );
      })}
    </nav>
  );
}

function SupportBanner({ session }: { session: Session }) {
  const { t, locale } = useI18n();
  if (!session.support) return null;
  const time = new Date(session.support.expires_at).toLocaleTimeString(intlLocale(locale), { hour: '2-digit', minute: '2-digit' });
  return (
    <div role="status" className="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-[#E8A21B] px-4 py-2 text-center text-[13px] font-semibold text-[#2B1D00]">
      <ShieldAlert className="size-4" aria-hidden />
      <span>{t('shell.support', { name: session.support.staff_name })}</span>
      <span className="font-normal">{t('shell.supportReason', { reason: session.support.reason })} · {t('shell.supportEnds', { time })}</span>
    </div>
  );
}

export function AppShell({ session }: { session: Session }) {
  const { t, tx, locale } = useI18n();
  const navigate = useNavigate();
  const location = useLocation();
  const signOut = useSignOut();
  const changeLocale = useChangeLocale(true);
  const [collapsed, setCollapsed] = useState(() => {
    try {
      return localStorage.getItem(COLLAPSE_KEY) === '1';
    } catch {
      return false;
    }
  });
  const [mobileOpen, setMobileOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);

  const items = session.navigation;
  const learnerOnly = items.length > 0 && items.every((i) => i.id === 'learn' || i.id.startsWith('learn.'));
  const { needStaff, needHq, staffReady } = useI18n();
  useEffect(() => {
    if (items.length > 0 && !learnerOnly) needStaff();
    if (session.area === 'platform') needHq();
  }, [items.length, learnerOnly, needStaff, needHq, session.area]);
  const current = activeItem(items, location.pathname);

  const toggleCollapsed = () =>
    setCollapsed((c) => {
      try {
        localStorage.setItem(COLLAPSE_KEY, c ? '0' : '1');
      } catch {
        /* ignore */
      }
      return !c;
    });

  const doSignOut = useCallback(() => signOut.mutate(undefined, { onSettled: () => navigate('/sign-in', { replace: true }) }), [signOut, navigate]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const typing = e.target instanceof HTMLElement && (e.target.closest('input, textarea, select, [contenteditable]') !== null);
      if ((e.key === 'k' || e.key === 'K') && (e.metaKey || e.ctrlKey)) {
        e.preventDefault();
        setPaletteOpen((o) => !o);
      } else if (e.key === '/' && !typing) {
        e.preventDefault();
        setPaletteOpen(true);
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, []);

  useEffect(() => {
    const root = document.documentElement;
    if (learnerOnly) root.dataset.tabbar = '';
    else delete root.dataset.tabbar;
    return () => {
      delete root.dataset.tabbar;
    };
  }, [learnerOnly]);

  const paletteItems = useMemo<PaletteItem[]>(() => [
    ...items.map<PaletteItem>((i) => ({
      id: 'nav-' + i.id,
      group: 'pages',
      label: tx('nav.' + i.id, i.label),
      hint: tx(sectionKey(i.section), i.section),
      keywords: `${i.label} ${i.section} ${i.path}`,
      run: () => navigate(i.path),
    })),
    { id: 'theme', group: 'actions', label: t('palette.toggleTheme'), keywords: 'dark light mode theme', run: () => applyTheme(isDark() ? 'light' : 'dark') },
    ...(Object.keys(LOCALES) as Locale[]).map<PaletteItem>((l) => ({
      id: 'lang-' + l, group: 'actions', label: t('palette.language', { name: LOCALES[l] }), keywords: 'language ' + l, run: () => changeLocale(l),
    })),
    { id: 'signout', group: 'actions', label: t('common.signOut'), keywords: 'logout log out', run: doSignOut },
  ], [items, t, tx, navigate, changeLocale, doSignOut]);

  return (
    <div className="flex min-h-dvh">
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-[70] focus:rounded-lg focus:bg-surface focus:px-3 focus:py-2 focus:shadow">
        {t('shell.skip')}
      </a>

      {/* 5c-2 (Srini, 20 Dec 2026): learners have the same side menu as everyone else on a computer. */}
      {(
        <aside className={cx('sticky top-0 hidden h-dvh shrink-0 flex-col bg-nav transition-[width] duration-200 lg:flex', collapsed ? 'w-[76px]' : 'w-64')}>
          <BrandMark session={session} collapsed={collapsed} />
          <NavList items={items} collapsed={collapsed} />
          <button
            onClick={toggleCollapsed}
            className="m-3 flex h-9 items-center justify-center gap-2 rounded-xl text-[13px] font-medium text-white/60 hover:bg-white/[0.07] hover:text-white"
            aria-label={collapsed ? t('shell.expand') : t('shell.collapse')}
          >
            {collapsed ? <ChevronsRight className="size-4" /> : <><ChevronsLeft className="size-4" />{t('shell.collapse')}</>}
          </button>
        </aside>
      )}

      <div className="flex min-w-0 flex-1 flex-col">
        <SupportBanner session={session} />
        <header className="sticky top-0 z-30 flex h-16 items-center gap-2 border-b border-line bg-bg/85 px-3 backdrop-blur-md sm:px-5">
          {(
            <button onClick={() => setMobileOpen(true)} className="inline-flex size-10 items-center justify-center rounded-xl text-ink hover:bg-surface-2 lg:hidden" aria-label={t('shell.menu')}>
              <Menu className="size-5" />
            </button>
          )}
          {learnerOnly && <div className="mr-1 min-w-0 shrink sm:mr-4 lg:hidden"><BrandInline session={session} /></div>}
          <div className="hidden min-w-0 items-center gap-2 text-[14px] md:flex">
            {current && !learnerOnly && (
              <>
                <span className="text-muted">{tx(sectionKey(current.section), current.section)}</span>
                <span className="text-line">/</span>
                <span className="truncate font-semibold text-ink">{tx('nav.' + current.id, current.label)}</span>
              </>
            )}
          </div>

          {/* 20 Dec 2026: on a phone the academy name gives way first, so the bar never runs past the screen. */}
          <div className="ml-auto flex shrink-0 items-center gap-1">
            {learnerOnly && AREA === 'tenant' && <LearnerBar />}
            {!learnerOnly && AREA === 'tenant' && <CentrePicker centres={session.centres ?? []} />}
            {!learnerOnly && AREA === 'tenant' && !session.two_step?.blocked && <StaffBell />}
            <button
              onClick={() => setPaletteOpen(true)}
              className="flex h-9 items-center gap-2 rounded-xl border border-line bg-surface px-2.5 text-[13px] text-muted shadow-xs hover:border-brand/40 hover:text-ink sm:w-56 sm:px-3"
              aria-label={t('common.search')}
            >
              <Search className="size-4" aria-hidden />
              <span className="hidden flex-1 text-left sm:inline">{t('common.search')}…</span>
              <span className="hidden items-center gap-0.5 sm:flex"><Kbd>{isMac ? '⌘' : 'Ctrl'}</Kbd><Kbd>K</Kbd></span>
            </button>
            <LanguageMenu signedIn compact />
            <ThemeMenu />
            <Popover
              button={(open, toggle) => (
                <button onClick={toggle} aria-expanded={open} aria-haspopup="menu" aria-label={t('shell.account')} className="ml-1 rounded-full ring-offset-2 ring-offset-bg hover:ring-2 hover:ring-line">
                  <Avatar name={session.user.name} />
                </button>
              )}
            >
              {() => (
                <>
                  <div className="border-b border-line px-2.5 pb-2.5 pt-1.5">
                    <div className="text-[14px] font-semibold text-ink">{session.user.name}</div>
                    <div className="truncate text-[12px] text-muted">{session.user.email ?? session.user.phone}</div>
                    {session.roles?.[0] && <div className="mt-1 truncate text-[12px] font-semibold text-brand">{session.roles.join(', ')}</div>}
                  </div>
                  <div className="pt-1">
                    <MenuItem icon={<KeyRound className="size-4" />} onClick={() => navigate('/account')}>{t('acct.menu')}</MenuItem>
                    <MenuItem icon={<Compass className="size-4" />} onClick={() => window.dispatchEvent(new Event(TOUR_EVENT))}>{t('tour.replay')}</MenuItem>
                    <MenuItem icon={<LogOut className="size-4" />} onClick={doSignOut}>{t('common.signOut')}</MenuItem>
                  </div>
                </>
              )}
            </Popover>
          </div>
        </header>
        {session.otp_test_mode && !learnerOnly && <div role="status" className="bg-[#FFF4DC] px-4 py-1.5 text-center text-[12px] font-semibold text-[#6B4A00]">{t('auth.testModeOn')}{session.tenant && <> · <NavLink to="/admin/test-outbox" className="underline">{t('auth.testOutbox')}</NavLink></>}</div>}
        {/* SEC-1d: during the grace period, a reminder with the date; after it, only My account until it is set up. */}
        {staffReady && session.two_step?.required && !session.two_step.set_up && !session.two_step.blocked && session.two_step.deadline && (
          <div role="status" className="bg-[#FFF4DC] px-4 py-1.5 text-center text-[12.5px] font-semibold text-[#6B4A00]">
            {t('sec.graceBanner', { date: new Date(session.two_step.deadline).toLocaleDateString(intlLocale(locale), { dateStyle: 'medium' }) })} <NavLink to="/account" className="underline">{t('sec.setUpNow')}</NavLink>
          </div>
        )}

        <main id="main" tabIndex={-1} className={cx('mx-auto w-full flex-1 px-4 py-6 outline-none sm:px-6 lg:px-10 lg:py-9', learnerOnly ? 'max-w-[1240px] [--sw-dock:calc(4.4rem+env(safe-area-inset-bottom))] lg:[--sw-dock:0px]' : 'max-w-[1440px]')}>
          {/* U1-2: staff screens wait for the staff text (a few KB, loaded once) so no raw keys flash. */}
          {session.two_step?.blocked && !location.pathname.startsWith('/account') && staffReady ? <TwoStepGate /> : learnerOnly || items.length === 0 || staffReady ? <AccessGuard session={session} /> : <div aria-busy="true" className="h-64 animate-pulse rounded-2xl bg-surface-2" />}
        </main>
        {(learnerOnly || staffReady) && !session.two_step?.blocked && <Suspense fallback={null}><Tour session={session} /></Suspense>}
      </div>

      {learnerOnly && (
        <nav aria-label="Main" className="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-md lg:hidden">
          <ul className="mx-auto flex max-w-md justify-around">
            {items.filter((item) => item.section === 'Learn' && item.id !== 'learn.attendance').slice(0, 4).map((item) => { /* OB-15: the bar stays Home · Courses · Challenges · Me */
              const Icon = navIcon(item.icon);
              const active = current?.id === item.id;
              return (
                <li key={item.id} className="flex-1">
                  <Link to={item.path} data-tour={`nav:${item.id}`} aria-current={active ? 'page' : undefined} className={cx('flex flex-col items-center gap-1 py-2.5 text-[11px] font-semibold', active ? 'text-brand' : 'text-muted')}>
                    <Icon className="size-[22px]" aria-hidden />
                    {tx('nav.' + item.id, item.label)}
                  </Link>
                </li>
              );
            })}
          </ul>
        </nav>
      )}

      <Drawer open={mobileOpen} onClose={() => setMobileOpen(false)} side="left" width="max-w-[300px]" title={session.tenant?.branding.display_name ?? t('auth.hqTitle')}>
        <div className="-mx-6 -my-5 min-h-full bg-nav py-2">
          <NavList items={items} collapsed={false} onNavigate={() => setMobileOpen(false)} />
        </div>
      </Drawer>

      <AskButton session={session} />
      {paletteOpen && <CommandPalette onClose={() => setPaletteOpen(false)} items={paletteItems} />}
      {AREA === 'tenant' && !session.support && session.user.consent_required.length > 0 && <ConsentGate purposes={session.user.consent_required} />}
      <HomeHint session={session} />
      {learnerOnly && AREA === 'tenant' && !session.support && <DetailsGate />}
      {learnerOnly && AREA === 'tenant' && !session.support && <InductionFirst />}
    </div>
  );
}

function BrandInline({ session }: { session: Session }) {
  const b = session.tenant?.branding;
  return (
    <NavLink to={homePath(session)} className="flex min-w-0 items-center gap-2.5">
      {b?.logo_url ? <img src={b.logo_url} alt="" className="size-8 shrink-0 rounded-lg object-contain" /> : <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-brand text-sm font-bold text-white">{(b?.display_name ?? 'S').slice(0, 1)}</span>}
      <span className="min-w-0 truncate text-[15px] font-bold text-ink">{b?.display_name}</span>
    </NavLink>
  );
}

/** Sends people who land on "/" to their own home. */
function HomeHint({ session }: { session: Session }) {
  const location = useLocation();
  const navigate = useNavigate();
  useEffect(() => {
    if (location.pathname === '/') navigate(homePath(session), { replace: true });
  }, [location.pathname, navigate, session]);
  return null;
}

/** SEC-1d: after the grace period, staff without two-step sign-in can only reach My account. */
function TwoStepGate() {
  const { t } = useI18n();
  return (
    <div role="alert" className="mx-auto max-w-lg rounded-2xl border border-line bg-surface p-6 text-center" data-two-step-gate>
      <h1 className="text-[18px] font-bold text-ink">{t('sec.gateTitle')}</h1>
      <p className="mt-2 text-[14.5px] text-muted">{t('sec.gateBody')}</p>
      <NavLink to="/account" className="mt-5 inline-flex rounded-xl bg-brand px-5 py-2.5 text-[15px] font-semibold text-white">{t('sec.setUpNow')}</NavLink>
    </div>
  );
}
