import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, ArrowRight, CircleCheck, RotateCcw } from 'lucide-react';
import { localiseScenario, type ContentLocale, type ScenarioContent, type ScenarioI18n, type SimMode } from '@simuwork/core';
import { SimRunner } from '../../components/sim/SimRunner';
import { Badge, Button, Card, cx, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { ServerRunContext } from '../../sim/workbench/serverRun';
import { draftServerRun } from './coding/authorRun';

type Sim = { id: string; code: string; title: string; content: ScenarioContent & { i18n?: ScenarioI18n }; version: number };
type Health = { locked: boolean; programmes: { code: string; title: string; simulators: Sim[] }[] };
const noop = () => undefined;
const MODES: { id: SimMode | 'guided'; key: 'shl.mode.guided' | 'shl.mode.practice' | 'shl.mode.job' }[] = [
  { id: 'guided', key: 'shl.mode.guided' }, { id: 'practice', key: 'shl.mode.practice' }, { id: 'job', key: 'shl.mode.job' },
];

/**
 * SC-2 (Srini, 21 Dec 2026: "fix simulators before they login as student and test"): HQ plays any live simulator
 * exactly as a learner gets it (the live copy, every cause, guided, practice or the real job) and walks through
 * them one after another. The browser check in CI plays every simulator here too.
 */
export default function SimulatorPlay() {
  const { id = '' } = useParams();
  const { t, locale } = useI18n();
  const navigate = useNavigate();
  // Kept for a few minutes: Previous / Next moves through simulators without reading the whole list again.
  const q = useQuery({ queryKey: ['simulator-health'], queryFn: () => api<{ data: Health }>('/platform/simulator-health'), staleTime: 5 * 60_000 });
  const params = new URLSearchParams(window.location.search);
  const [mode, setMode] = useState<SimMode | 'guided'>((params.get('mode') as SimMode | 'guided' | null) ?? 'guided');
  const [variant, setVariant] = useState<string | null>(params.get('variant'));
  const [run, setRun] = useState(0);
  const [done, setDone] = useState<{ n: number } | null>(null);
  const list = q.data?.data.programmes.flatMap((p) => p.simulators.map((s) => ({ ...s, programme: p }))) ?? [];
  const at = list.findIndex((s) => s.id === id);
  const sim = at >= 0 ? list[at] : undefined;
  if (!q.data) return <Skeleton className="h-96 rounded-2xl" />;
  if (!sim) return <Card className="p-6"><p className="text-[14px] text-ink">{t('shl.notFound')}</p><Link to="/hq/simulators/health" className="mt-2 inline-block font-semibold text-brand hover:underline">{t('shl.title')}</Link></Card>;
  const variants = sim.content.variants ?? [];
  const cause = variants.length > 1 ? (variant && variants.some((v) => v.id === variant) ? variant : variants[0]!.id) : null;
  const content = localiseScenario(sim.content, sim.content.i18n ?? {}, locale as ContentLocale);
  const restart = () => { setDone(null); setRun((n) => n + 1); };
  const go = (to: number) => { const next = list[to]; if (next) { setDone(null); setVariant(null); navigate(`/hq/simulators/health/${next.id}`); } };

  return (
    <div className="sw-in mx-auto max-w-5xl">
      <Link to="/hq/simulators/health" className="mb-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('shl.title')}</Link>
      <div className="mb-3 flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <p className="text-[13px] text-muted">{sim.programme.title} · {t('shl.nOfM', { n: at + 1, m: list.length })}</p>
          <h1 className="text-[22px] font-bold text-ink">{sim.code} · {sim.title} <Badge tone="neutral">v{sim.version}</Badge></h1>
        </div>
        <Button size="sm" variant="secondary" icon={<ArrowLeft className="size-4" />} disabled={at <= 0} onClick={() => go(at - 1)}>{t('shl.prev')}</Button>
        <Button size="sm" variant="secondary" disabled={at >= list.length - 1} onClick={() => go(at + 1)}>{t('shl.next')}<ArrowRight className="size-4" /></Button>
      </div>
      <div className="mb-3 flex flex-wrap items-center gap-2">
        <div role="radiogroup" aria-label={t('shl.mode')} className="inline-flex rounded-xl bg-surface-2 p-1">
          {MODES.map((m) => (
            <button key={m.id} type="button" role="radio" aria-checked={mode === m.id} onClick={() => { setMode(m.id); restart(); }}
              className={cx('h-9 rounded-lg px-3 text-[13px] font-semibold', mode === m.id ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>{t(m.key)}</button>
          ))}
        </div>
        {variants.length > 1 && (
          <label className="flex items-center gap-2 text-[13px] font-semibold text-ink">{t('shl.cause')}
            <select value={cause ?? ''} onChange={(e) => { setVariant(e.target.value); restart(); }} className="h-9 rounded-lg border border-line bg-surface px-2 text-[13px]">
              {variants.map((v) => <option key={v.id} value={v.id}>{v.label || v.id}</option>)}
            </select>
          </label>
        )}
        <Button size="sm" variant="ghost" icon={<RotateCcw className="size-4" />} onClick={restart}>{t('shl.restart')}</Button>
      </div>
      {done && <p role="status" data-sim-done="1" className="mb-3 flex items-center gap-2 rounded-xl bg-[#E8F7EF] px-3 py-2 text-[14px] font-semibold text-[#0E7C66]"><CircleCheck className="size-4" />{t('shl.finished')}</p>}
      <Card className="p-4" data-sim-root="1">
        <ServerRunContext value={content.workbench ? draftServerRun(content.workbench) : null}>
          <SimRunner key={`${sim.id}-${mode}-${cause}-${run}-${locale}`} content={content} mode={mode === 'guided' ? 'practice' : mode} guided={mode === 'guided'} variant={cause}
            customer={content.job?.customer ?? null} onMove={noop} onDone={() => setDone({ n: run })} onQuit={restart} />
        </ServerRunContext>
      </Card>
    </div>
  );
}
