import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, ArrowRight, BellRing, Box, Briefcase, CalendarCheck, ClipboardCheck, Clock, Gavel, Inbox, KeyRound, Radio, Users } from 'lucide-react';
import type { MyClass, StaffTodayData } from '@simuwork/core';
import { useSignedIn } from '../../app/access';
import { Button, Card, cx, LoadFailed, Skeleton, useToast } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { ProviderBoard } from './ProviderBoard';
import { intlLocale } from '@simuwork/core';

/**
 * R1 (13 Dec 2026, "each role dashboard … best user experience like the leaders"): a provider's home shows what each
 * person has to do today, only the parts their role can use (GET /staff/today, the same call as the staff app):
 *  - manager: learners, attendance this week, learners below 80%, simulator runs this week;
 *  - facilitator: my classes (progress, quiet learners, class mode) and today's registers;
 *  - assessor: runs, observations and tests waiting, the next few to judge; moderator: open moderations;
 *  - mentor: workplace days to confirm.
 */
export function StaffToday() {
  const { t, locale } = useI18n();
  const session = useSignedIn();
  const has = (id: string) => session.navigation.some((n) => n.id === id);
  const q = useQuery({ queryKey: ['staff-today'], queryFn: () => api<{ data: StaffTodayData }>('/staff/today') });
  const classes = useQuery({ queryKey: ['teach-classes'], enabled: has('teach'), queryFn: async () => (await api<{ data: { own: boolean; classes: MyClass[] } }>('/teach/classes')).data });
  const d = q.data?.data;
  const time = (iso: string) => new Date(iso).toLocaleTimeString(intlLocale(locale), { hour: '2-digit', minute: '2-digit' });
  if (q.isError) return <Card className="mb-8 p-0"><LoadFailed error={q.error} onRetry={() => void q.refetch()} /></Card>;
  if (!d) return <Skeleton className="mb-8 h-40 rounded-2xl" />;
  const assessing = d.assess ? d.assess.runs + d.assess.observe + d.assess.mark : 0;

  return (
    <div className="mb-10 grid gap-6">
      {/* U5-2 (preview T1): the board replaces the older needs, numbers and class cards. */}
      {d.board ? <ProviderBoard d={{ ...d, board: d.board }} /> : (d.needs || d.live) && <NeedsToday needs={d.needs ?? []} live={d.live ?? null} seats={d.seats ?? null} />}
      {d.numbers && !d.board && (
        <section aria-label={t('r1.numbers')} className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          {([
            [Users, t('sa.learners'), String(d.numbers.learners), false, '/admin/learners'],
            [CalendarCheck, t('sa.attendance'), d.numbers.attendance_week === null ? '–' : `${d.numbers.attendance_week}%`, false, '/teach/attendance'],
            [AlertTriangle, t('sa.atRisk'), String(d.numbers.at_risk), d.numbers.at_risk > 0, '/admin/reports'],
            [Box, t('sa.runs'), String(d.numbers.runs_week), false, '/admin/reports'],
          ] as const).map(([Icon, label, value, warn, to]) => (
            <Link key={label} to={to} className={cx('rounded-2xl border p-4 transition hover:border-brand', warn ? 'border-[#F5C26B] bg-[#FFF7E6] dark:bg-[#9A5B00]/20' : 'border-line bg-surface')}>
              <span className="flex items-center gap-2 text-[13px] text-muted"><Icon className={cx('size-4', warn ? 'text-[#B25E00]' : 'text-brand')} />{label}</span>
              <span className="mt-1 block text-[26px] font-bold tracking-tight text-ink">{value}</span>
            </Link>
          ))}
        </section>
      )}

      <div className="grid gap-6 lg:grid-cols-[3fr_2fr]">
        <div className="grid content-start gap-6">
          {!d.board && classes.data && classes.data.classes.length > 0 && (
            <section>
              <Head title={t('mc.title')} to="/teach" more={t('r1.all')} />
              <div className="grid gap-3 sm:grid-cols-2">
                {classes.data.classes.slice(0, 4).map((c) => (
                  <Card key={c.id} className="p-4">
                    <p className="truncate text-[12px] font-semibold text-muted">{c.programme} · {c.centre}</p>
                    <Link to={`/admin/cohorts/${c.id}`} className="block truncate text-[16px] font-bold text-ink hover:text-brand">{c.name}</Link>
                    <div className="mt-2 flex items-center gap-3">
                      <span className="h-2 flex-1 overflow-hidden rounded-full bg-surface-2"><span className="block h-full rounded-full bg-brand" style={{ width: `${c.progress}%` }} /></span>
                      <span className="text-[13px] font-semibold tabular-nums text-ink">{c.progress}%</span>
                    </div>
                    <p className="mt-1.5 flex flex-wrap gap-x-3 text-[12px] text-muted">
                      <span>{t('mc.learners', { n: c.learners })}</span>
                      {c.quiet > 0 && <span className="flex items-center gap-1 font-semibold text-[#B25E00]"><Clock className="size-3.5" />{t('mc.quiet', { n: c.quiet })}</span>}
                    </p>
                    <div className="mt-3 flex gap-2">
                      <Link to={`/admin/cohorts/${c.id}/class`} className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-brand px-3 text-[12px] font-semibold text-white hover:brightness-110"><Radio className="size-3.5" />{t('mc.classMode')}</Link>
                      <Link to={`/admin/cohorts/${c.id}/progress`} className="inline-flex h-8 items-center rounded-lg border border-line px-3 text-[12px] font-semibold text-ink hover:border-brand">{t('mc.grid')}</Link>
                    </div>
                  </Card>
                ))}
              </div>
            </section>
          )}

          {d.registers && (
            <section>
              <Head title={t('r1.registers')} to="/teach/attendance" more={t('r1.all')} />
              <Card className="overflow-hidden p-0">
                {d.registers.length === 0 ? <p className="px-4 py-5 text-[14px] text-muted">{(d.classes ?? []).length === 0 ? t('at.noClasses') : t('r1.noRegisters')}</p> : (
                  <ul className="divide-y divide-line">
                    {d.registers.map((r) => (
                      <li key={r.id}>
                        <Link to={`/teach/attendance/${r.id}`} className="flex items-center gap-3 px-4 py-3 hover:bg-surface-2">
                          <CalendarCheck className="size-5 shrink-0 text-brand" />
                          <span className="min-w-0 flex-1"><span className="block truncate font-semibold text-ink">{r.cohort.name}{r.title ? ` · ${r.title}` : ''}</span>
                            <span className="block text-[12px] text-muted">{time(r.starts_at)}–{time(r.ends_at)} · {t('at.countLine', { present: r.counts.present + r.counts.late, total: r.counts.present + r.counts.late + r.counts.absent + r.counts.waiting })}</span></span>
                          <span className={cx('text-[12px] font-bold', r.closed ? 'text-muted' : 'text-[#0B7A5C]')}>{t(r.closed ? 'at.closed' : 'at.open')}</span>
                        </Link>
                      </li>
                    ))}
                  </ul>
                )}
              </Card>
            </section>
          )}
        </div>

        <div className="grid content-start gap-6">
          {d.assess && (
            <section>
              <Head title={t('sa.assessTitle')} to="/assess" more={t('r1.all')} />
              <Card className="p-4">
                <p className="flex items-center gap-2 text-[14px] text-ink"><Inbox className="size-5 text-brand" />{assessing === 0 ? t('sa.assessNone') : t('sa.assessCounts', { runs: d.assess.runs, observe: d.assess.observe, mark: d.assess.mark })}</p>
                {d.assess.next.length > 0 && (
                  <ul className="mt-3 grid gap-1">
                    {d.assess.next.map((r) => (
                      <li key={r.id}>
                        <Link to={`/assess/runs/${r.id}`} className="flex items-center gap-2.5 rounded-lg px-2 py-1.5 hover:bg-surface-2">
                          <ClipboardCheck className="size-4 shrink-0 text-muted" />
                          <span className="min-w-0 flex-1"><span className="block truncate text-[13px] font-semibold text-ink">{r.learner}</span><span className="block truncate text-[12px] text-muted">{r.task.title} · {r.cohort}</span></span>
                          {r.critical ? <span className="text-[11px] font-bold text-[#B42318]">{t('sa.critical')}</span> : r.score !== null && <span className="text-[12px] tabular-nums text-muted">{r.score}%</span>}
                        </Link>
                      </li>
                    ))}
                  </ul>
                )}
              </Card>
            </section>
          )}
          {d.moderation && (
            <section>
              <Head title={t('r1.moderation')} to="/moderate" more={t('r1.all')} />
              <Card className="p-4">
                <p className="flex items-center gap-2 text-[14px] text-ink"><Gavel className="size-5 text-brand" />{t('r1.moderationOpen', { n: d.moderation.open })}</p>
                <ul className="mt-2 grid gap-1">
                  {d.moderation.next.map((m) => (
                    <li key={m.id}><Link to={`/moderate/${m.id}`} className="block truncate rounded-lg px-2 py-1.5 text-[13px] text-ink hover:bg-surface-2">{m.learner} · <span className="text-muted">{m.reason}</span></Link></li>
                  ))}
                </ul>
              </Card>
            </section>
          )}
          {d.mentor_days !== undefined && (
            <Link to="/mentor" className="flex items-center gap-3 rounded-2xl border border-line bg-surface p-4 hover:border-brand">
              <Briefcase className="size-5 text-brand" />
              <span className="flex-1"><span className="block font-semibold text-ink">{t('sa.mentorTitle')}</span><span className="block text-[13px] text-muted">{d.mentor_days > 0 ? t('sa.mentorCount', { n: d.mentor_days }) : t('sa.mentorDone')}</span></span>
              <ArrowRight className="size-4 text-muted" />
            </Link>
          )}
        </div>
      </div>
    </div>
  );
}

const NEED_ICON = { quiet: BellRing, registers: CalendarCheck, judge: Gavel, assessments: ClipboardCheck, workplace: Briefcase, seats_ending: KeyRound, seats_free: Users } as const;

/** U3-1: "Needs you today" with one-click actions, who is learning right now, and the seats. */
function NeedsToday({ needs, live, seats }: { needs: NonNullable<StaffTodayData['needs']>; live: StaffTodayData['live'] | null; seats: StaffTodayData['seats'] | null }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const nudge = useMutation({
    mutationFn: async () => (await api<{ data: { sent: number; skipped: number } }>('/staff/today/nudge-quiet', { method: 'POST' })).data,
    onSuccess: (r) => { toast(t('r1.n.sent', { n: r.sent, skipped: r.skipped })); void qc.invalidateQueries({ queryKey: ['staff-today'] }); },
    onError: () => toast(t('common.error'), 'error'),
  });
  return (
    <div className="grid gap-4 lg:grid-cols-[3fr_2fr]">
      <section aria-label={t('r1.n.title')} className="rounded-2xl border border-line bg-surface p-4">
        <h2 className="text-[16px] font-bold text-ink">{t('r1.n.title')}</h2>
        {needs.length === 0 ? <p className="mt-2 text-[14px] text-muted">{t('r1.n.none')}</p> : (
          <ul className="mt-2 divide-y divide-line">
            {needs.map((n) => {
              const Icon = NEED_ICON[n.id];
              return (
                <li key={n.id} className="flex flex-wrap items-center gap-3 py-2.5">
                  <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand"><Icon className="size-4" /></span>
                  <span className="min-w-0 flex-1 text-[14px] text-ink">{t(`r1.n.${n.id}`, { n: n.count })}</span>
                  {n.action === 'nudge' && <Button size="sm" icon={<BellRing className="size-4" />} loading={nudge.isPending} onClick={() => nudge.mutate()}>{t('r1.n.remind')}</Button>}
                  <Link to={n.to} className="inline-flex items-center gap-1 text-[13px] font-semibold text-brand hover:underline">{t('r1.n.open')}<ArrowRight className="size-3.5" /></Link>
                </li>
              );
            })}
          </ul>
        )}
      </section>
      <div className="grid content-start gap-4">
        {live && (
          <section aria-label={t('r1.n.live')} className="rounded-2xl border border-line bg-surface p-4">
            <h2 className="flex items-center gap-2 text-[16px] font-bold text-ink"><span className={cx('size-2.5 rounded-full', live.count > 0 ? 'animate-pulse bg-[#16A34A]' : 'bg-line')} />{t('r1.n.live')} · {live.count}</h2>
            {live.count === 0 ? <p className="mt-1 text-[13px] text-muted">{t('r1.n.nobody')}</p> : (
              <ul className="mt-2 grid gap-1.5 text-[13px] text-ink">
                {live.people.map((p, i) => <li key={i} className="flex justify-between gap-2"><span className="min-w-0 truncate"><b>{p.name}</b> · {p.activity}</span><span className="shrink-0 text-muted">{t(p.mode === 'job' ? 'r1.n.job' : p.mode === 'practice' ? 'r1.n.practice' : 'r1.n.lesson')} · {t('lp.minutes', { n: p.minutes })}</span></li>)}
              </ul>
            )}
          </section>
        )}
        {seats && (
          <Link to="/admin/licences" className="rounded-2xl border border-line bg-surface p-4 hover:border-brand">
            <span className="flex items-center gap-2 text-[13px] text-muted"><KeyRound className="size-4 text-brand" />{t('r1.n.seats')}</span>
            <span className="mt-1 block text-[22px] font-bold text-ink">{seats.used} / {seats.total}</span>
            <span className="mt-1.5 block h-2 overflow-hidden rounded-full bg-surface-2"><span className="block h-full rounded-full bg-brand" style={{ width: `${seats.total ? Math.min(100, (100 * seats.used) / seats.total) : 0}%` }} /></span>
          </Link>
        )}
      </div>
    </div>
  );
}

function Head({ title, to, more }: { title: string; to: string; more: string }) {
  return (
    <div className="mb-3 flex items-baseline justify-between">
      <h2 className="text-[16px] font-bold text-ink">{title}</h2>
      <Link to={to} className="text-[13px] font-semibold text-brand hover:underline">{more}</Link>
    </div>
  );
}
