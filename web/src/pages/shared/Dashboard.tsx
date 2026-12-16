import { lazy, Suspense, useState } from 'react';
import { Link } from 'react-router';
import { ArrowUpRight, BarChart3, Palette, Plus, ScrollText, ShieldCheck } from 'lucide-react';
import { useSignedIn } from '../../app/access';
import { Card, cx } from '../../components/ui';
import { navIcon } from '../../lib/icons';
import { sectionKey, useI18n } from '../../lib/i18n';
import { can } from '../../lib/session';
import { greetingKey } from '../../lib/time';

// W11: HQ's set-up checklist, loaded only for HQ staff who manage settings.
const SetupChecklist = lazy(() => import('../hq/SetupChecklist'));
// R1–R2 (13 Dec 2026): what each role has to do today, HQ's platform at a glance.
const HqToday = lazy(() => import('../hq/HqToday'));
const StaffToday = lazy(async () => ({ default: (await import('./StaffToday')).StaffToday }));

/** HQ and provider home: greeting, today's work for this person's roles, set-up checklist and every area they can open. */
export default function Dashboard() {
  const session = useSignedIn();
  const { t, tx } = useI18n();
  const hq = session.area === 'platform';
  const [hour] = useState(() => new Date().getHours());
  const first = session.user.name.split(' ')[0] ?? session.user.name;
  const academy = session.tenant?.branding.display_name ?? '';

  const setup = [
    !hq && can(session, 'branding.manage') && { to: '/admin/branding', icon: Palette, title: t('home.setupBrand'), body: t('home.setupBrandBody') },
    can(session, hq ? 'roles.manage_platform' : 'roles.manage_tenant') && { to: hq ? '/hq/roles' : '/admin/roles', icon: ShieldCheck, title: t('home.setupRoles'), body: t('home.setupRolesBody') },
    can(session, hq ? 'audit.view_all' : 'audit.view_tenant') && { to: hq ? '/hq/audit' : '/admin/audit', icon: ScrollText, title: t('home.setupAudit'), body: t('home.setupAuditBody') },
  ].filter(Boolean) as { to: string; icon: typeof Palette; title: string; body: string }[];

  const areas = session.navigation.slice(1);

  return (
    <div className="sw-in">
      <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
          <p className="text-[13px] font-semibold text-muted">{hq ? t('auth.hqTitle') : academy}</p>
          <h1 className="mt-1 text-[28px] font-bold tracking-tight text-ink">{t(greetingKey(hour), { name: first })}</h1>
          <p className="mt-1 max-w-xl text-[14px] text-muted">{hq ? t('home.hqLead') : t('home.adminLead', { academy })}</p>
        </div>
        {/* U5-2 (preview T1): the two things a provider does most, one click from home. */}
        {!hq && (
          <div className="flex flex-wrap gap-2">
            {can(session, 'learners.manage') && <Link to="/admin/learners?add=1" className="inline-flex h-10 items-center gap-1.5 rounded-xl border border-line bg-surface px-4 text-[14px] font-semibold text-ink hover:border-brand"><Plus className="size-4" />{t('pv.addLearners')}</Link>}
            {can(session, 'reports.view') && <Link to="/admin/reports" className="inline-flex h-10 items-center gap-1.5 rounded-xl bg-brand px-4 text-[14px] font-semibold text-white hover:brightness-110"><BarChart3 className="size-4" />{t('pv.buildReport')}</Link>}
          </div>
        )}
      </div>

      <Suspense fallback={null}>{hq ? <HqToday /> : <StaffToday />}</Suspense>

      {hq && can(session, 'settings.manage') && <Suspense fallback={null}><SetupChecklist /></Suspense>}

      {hq && setup.length > 0 && (
        <section className="mb-10">
          <h2 className="mb-3 text-[13px] font-bold uppercase tracking-[0.12em] text-muted">{t('home.setup')}</h2>
          <div className="grid gap-4 md:grid-cols-3">
            {setup.map(({ to, icon: Icon, title, body }) => (
              <Link key={to} to={to} className="group">
                <Card className="h-full p-5 transition group-hover:-translate-y-0.5 group-hover:border-brand/40 group-hover:shadow-lg">
                  <div className="flex items-start justify-between">
                    <span className="flex size-10 items-center justify-center rounded-xl bg-brand-soft text-brand"><Icon className="size-5" /></span>
                    <ArrowUpRight className="size-4 text-muted transition group-hover:text-brand" />
                  </div>
                  <h3 className="mt-4 text-[15px] font-bold text-ink">{title}</h3>
                  <p className="mt-1 text-[14px] text-muted">{body}</p>
                </Card>
              </Link>
            ))}
          </div>
        </section>
      )}

      {hq && <section>
        <div className="mb-3 flex items-baseline justify-between">
          <h2 className="text-[13px] font-bold uppercase tracking-[0.12em] text-muted">{t('home.quickLinks')}</h2>
        </div>
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
          {areas.map((item) => {
            const Icon = navIcon(item.icon);
            return (
              <Link key={item.id} to={item.path} className={cx('group flex items-center gap-3 rounded-2xl border border-line bg-surface p-4 transition hover:border-brand/40 hover:bg-brand-soft')}>
                <Icon className="size-5 shrink-0 text-muted transition group-hover:text-brand" aria-hidden />
                <div className="min-w-0">
                  <div className="truncate text-[14px] font-semibold text-ink">{tx('nav.' + item.id, item.label)}</div>
                  <div className="truncate text-[12px] text-muted">{tx(sectionKey(item.section), item.section)}</div>
                </div>
              </Link>
            );
          })}
        </div>
      </section>}
    </div>
  );
}
