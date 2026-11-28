import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { AlertTriangle, Check, CircleDashed, Factory, Sparkles } from 'lucide-react';
import { Badge, Card, cx, EmptyState, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import type { MessageKey } from '@simuwork/core/locales/en';
import { useI18n } from '../../lib/i18n';

type Level = 'ready' | 'published' | 'reviewed' | 'draft' | null;
type Gate = { gate: 'why' | 'reading' | 'sme' | 'languages' | 'outcome' | 'empty'; steps?: string[]; missing?: string[]; words_per_sentence?: number; long_words?: number };
type Item = { id: string; kind: 'lesson' | 'scenario'; code: string; title: string; status: string; reviewed_by: string | null; ai: boolean; gates: Gate[]; ready: boolean };
type Row = { code: string; statement: string; duty_area: string; lesson: Level; simulator: Level; questions: { published: number; draft: number }; translations: 'all' | 'some' | 'none' | null; items: string[] };
type Board = {
  version: number | null;
  summary: { outcomes: number; with_lesson: number; with_simulator: number; with_questions: number; ready: number; items: number; items_ready: number };
  duty_areas: { id: string; number: number; title: string; outcomes: string[] }[];
  outcomes: Row[]; items: Item[];
};

const TONE: Record<NonNullable<Level>, string> = { ready: 'bg-[#0B7A5C] text-white', published: 'bg-[#D1FAE5] text-[#065F46]', reviewed: 'bg-[#DBEAFE] text-[#1E3A8A]', draft: 'bg-[#FEF3C7] text-[#7A4B00]' };

/**
 * HQ programme page → Production (Sprint 6.4): every QCTO outcome by duty area, with its lesson, simulator,
 * questions and translations; gaps in red. Below, each lesson and scenario with the gates it still has to pass.
 */
export function ProductionTab({ code }: { code: string }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['production', code], queryFn: () => api<{ data: Board }>(`/platform/programmes/${code}/production`) });
  if (!q.data) return <Skeleton className="h-64 rounded-2xl" />;
  const b = q.data.data;
  if (!b.version) return <Card><EmptyState icon={<Factory className="size-6" />} title={t('pb.empty')} body={t('pb.emptyBody')} /></Card>;
  const byCode = new Map(b.outcomes.map((r) => [r.code, r]));
  const items = new Map(b.items.map((i) => [i.id, i]));
  const s = b.summary;
  const tiles: [MessageKey, number][] = [['pb.withLesson', s.with_lesson], ['pb.withSimulator', s.with_simulator], ['pb.withQuestions', s.with_questions], ['pb.ready', s.ready]];
  const cell = (level: Level, label: string) => (
    <span className={cx('inline-flex h-7 min-w-[5.5rem] items-center justify-center gap-1 rounded-md px-2 text-[12px] font-semibold', level ? TONE[level] : 'bg-[#FDECEC] text-[#9B1C1C]')} title={label}>
      {level ? (level === 'ready' ? <Check className="size-3.5" /> : null) : <CircleDashed className="size-3.5" />}{t(level ? `pb.l.${level}` : 'pb.l.gap')}
    </span>
  );
  const href = (i: Item) => `/hq/programmes/${code}/${i.kind === 'lesson' ? 'lessons' : 'scenarios'}/${i.id}`;

  return (
    <div className="space-y-6">
      <p className="text-[14px] text-muted">{t('pb.lead', { n: b.version })}</p>
      <div className="grid gap-3 sm:grid-cols-4">
        {tiles.map(([k, n]) => (
          <Card key={k} className="p-4">
            <p className="text-[12px] font-semibold uppercase tracking-wide text-muted">{t(k)}</p>
            <p className="mt-1 text-[26px] font-bold tabular-nums text-ink">{n}<span className="text-[15px] font-semibold text-muted"> / {s.outcomes}</span></p>
          </Card>
        ))}
      </div>

      {b.duty_areas.map((d) => (
        <Card key={d.id} className="overflow-x-auto p-0">
          <h3 className="border-b border-line px-5 py-3 text-[15px] font-bold text-ink">{t('pb.dutyArea', { n: d.number })} · {d.title}</h3>
          <table className="w-full min-w-[720px] text-left text-[13px]">
            <thead className="text-[12px] text-muted">
              <tr><th className="px-5 py-2 font-semibold">{t('pb.outcome')}</th><th className="px-2 py-2 font-semibold">{t('pb.lesson')}</th><th className="px-2 py-2 font-semibold">{t('pb.simulator')}</th><th className="px-2 py-2 font-semibold">{t('pb.questions')}</th><th className="px-2 py-2 font-semibold">{t('pb.translations')}</th></tr>
            </thead>
            <tbody>
              {d.outcomes.map((c) => {
                const r = byCode.get(c)!;
                const qn = r.questions.published + r.questions.draft;
                return (
                  <tr key={c} className="border-t border-line align-top">
                    <td className="px-5 py-2.5"><span className="font-mono text-[12px] font-semibold text-ink">{c}</span><p className="text-muted">{r.statement}</p></td>
                    <td className="px-2 py-2.5">{cell(r.lesson, t('pb.lesson'))}</td>
                    <td className="px-2 py-2.5">{cell(r.simulator, t('pb.simulator'))}</td>
                    <td className="px-2 py-2.5"><span className={cx('inline-flex h-7 items-center rounded-md px-2 text-[12px] font-semibold', r.questions.published ? 'bg-[#D1FAE5] text-[#065F46]' : qn ? 'bg-[#FEF3C7] text-[#7A4B00]' : 'bg-[#FDECEC] text-[#9B1C1C]')}>{t('pb.qCount', { n: r.questions.published, d: r.questions.draft })}</span></td>
                    <td className="px-2 py-2.5">{r.translations === null ? <span className="text-muted">—</span> : <span className={cx('inline-flex h-7 items-center rounded-md px-2 text-[12px] font-semibold', r.translations === 'all' ? 'bg-[#D1FAE5] text-[#065F46]' : r.translations === 'some' ? 'bg-[#FEF3C7] text-[#7A4B00]' : 'bg-[#FDECEC] text-[#9B1C1C]')}>{t(`pb.tr.${r.translations}`)}</span>}</td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </Card>
      ))}

      <Card className="p-0">
        <h3 className="border-b border-line px-5 py-3 text-[15px] font-bold text-ink">{t('pb.gates', { ready: s.items_ready, n: s.items })}</h3>
        {b.items.length === 0 ? <p className="px-5 py-4 text-[14px] text-muted">{t('pb.noItems')}</p> : (
          <ul>
            {b.items.map((i) => (
              <li key={i.id} className="border-t border-line first:border-t-0">
                <Link to={href(i)} className="flex flex-wrap items-start gap-3 px-5 py-3 hover:bg-surface-2">
                  <span className={cx('mt-0.5 grid size-6 shrink-0 place-items-center rounded-full text-white', i.ready ? 'bg-[#0B7A5C]' : 'bg-[#B45309]')}>{i.ready ? <Check className="size-3.5" /> : <AlertTriangle className="size-3.5" />}</span>
                  <span className="min-w-0 flex-1">
                    <span className="flex flex-wrap items-center gap-2"><span className="font-mono text-[12px] font-semibold text-ink">{i.code}</span><span className="font-semibold text-ink">{i.title}</span>
                      <Badge tone={i.status.startsWith('published') ? 'success' : 'neutral'}>{t(`pb.s.${i.status}` as MessageKey)}</Badge>
                      {i.ai && !i.reviewed_by && <Badge tone="warning"><Sparkles className="mr-1 inline size-3" />{t('pb.aiDraft')}</Badge>}
                    </span>
                    {i.ready ? <span className="text-[13px] text-muted">{t('pb.allGates')}</span> : (
                      <span className="mt-1 flex flex-wrap gap-1.5">
                        {i.gates.map((g) => <span key={g.gate} className="rounded-md bg-[#FDECEC] px-2 py-0.5 text-[12px] font-medium text-[#9B1C1C]">{gateText(t, g)}</span>)}
                      </span>
                    )}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Card>
      {items.size > 0 && <p className="text-[12px] text-muted">{t('pb.readingNote')}</p>}
    </div>
  );
}

function gateText(t: ReturnType<typeof useI18n>['t'], g: Gate): string {
  switch (g.gate) {
    case 'why': return t('pb.g.why', { n: g.steps?.length ?? 0 });
    case 'reading': return t('pb.g.reading', { wps: g.words_per_sentence ?? 0 });
    case 'languages': return t('pb.g.languages', { list: (g.missing ?? []).map((l) => l.toUpperCase()).join(', ') });
    case 'sme': return t('pb.g.sme');
    case 'outcome': return t('pb.g.outcome');
    default: return t('pb.g.empty');
  }
}
