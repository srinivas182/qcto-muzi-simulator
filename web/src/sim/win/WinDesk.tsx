/**
 * U2-4c: the Windows fix-it desk. A user's Windows PC (made by the Windows engine from the case's seed) with one
 * fault. The learner opens the tools a technician uses: Device Manager, Services, Task Manager (processes and start-up
 * apps), Storage with Disk Cleanup, Event Viewer and Windows Security, and fixes it safely. Dangerous moves (ending a
 * system process, deleting the user's documents, switching off the antivirus) are reported as critical mistakes: they
 * fail a real job. The steps: the fault, the tool that showed it, fix it (ticked by the engine), check it, the note.
 */
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AlertTriangle, CheckCircle2, Cpu, HardDrive, Lightbulb, ListTree, RefreshCw, Shield, Ticket, Wrench, X, ScrollText, Cog } from 'lucide-react';
import type { ScenarioContent, ScenarioStep, SimMode, WinJob } from '@simuwork/core';
import { Button, cx, inputClass } from '../../components/ui';
import { useI18n } from '../../lib/i18n';
import { act, generate, healthy, VERIFY_ACTION, WIN_FAULT_LABEL, WIN_FAULTS, WIN_TOOLS, type WinAction, type WinState, type WinTool } from './engine';
import { practiceContent } from './practice';

const TOOL_ICON: Record<WinTool, typeof Cpu> = { 'Device Manager': ListTree, Services: Cog, 'Task Manager': Cpu, Storage: HardDrive, 'Event Viewer': ScrollText, 'Windows Security': Shield };

export default function WinDesk({ job, variant, step, stepIndex, steps, mode, hintsUsed, mistakes = 0, timer, onHint, onType, onQuit, practiceRun }: {
  job: WinJob; variant: string | null; step: ScenarioStep; stepIndex: number; steps: ScenarioStep[]; mode: SimMode; hintsUsed: number; mistakes?: number; timer?: ReactNode;
  onHint: () => void; onType: (object: string, text: string) => void; onQuit: () => void;
  practiceRun?: (content: ScenarioContent, onDone: () => void, onQuit: () => void) => ReactNode;
}) {
  const { t } = useI18n();
  const k = job.cases.find((x) => x.id === variant) ?? job.cases[0]!;
  const c = useMemo(() => generate(k.fault, k.seed), [k.fault, k.seed]);
  const [s, setS] = useState<WinState>(() => structuredClone(c.start));
  const [tool, setTool] = useState<WinTool>('Event Viewer');
  const [said, setSaid] = useState<string | null>(null);
  const [clean, setClean] = useState({ temp: false, recycle: false, updates: false, documents: false });
  const [text, setText] = useState('');
  const [fresh, setFresh] = useState<{ content: ScenarioContent; n: number } | null>(null);
  const reported = useRef(0);
  const target = 'target' in step ? step.target : '';
  const hints = step.hints.slice(0, hintsUsed);
  const ok = healthy(c, s);

  useEffect(() => {
    // A dangerous move is a wrong (critical) answer to "fix it"; each is reported once.
    if (target === 'fix' && s.harm.length > reported.current) { reported.current = s.harm.length; onType('fix', `harm:${s.harm[s.harm.length - 1]}`); return; }
    if (target === 'fix' && ok) onType('fix', 'fixed');
    if (target === 'verify' && s.verified) onType('verify', 'ok');
  }, [target, ok, s.harm, s.verified, onType]);

  const run = (a: WinAction) => { const r = act(c, s, a); setS(r.state); setSaid(r.said); };

  if (fresh && practiceRun) {
    return (
      <div className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center gap-2 rounded-2xl border border-line bg-surface-2 px-4 py-3">
          <RefreshCw className="size-5 shrink-0 text-brand" /><p className="min-w-0 flex-1 text-[14px] font-semibold text-ink">{t('tsd.win.freshRun')}</p>
          <Button size="sm" variant="ghost" onClick={() => setFresh(null)}>{t('tsd.net.backToJob')}</Button>
        </div>
        <div key={fresh.n}>{practiceRun(fresh.content, () => setFresh(null), () => setFresh(null))}</div>
      </div>
    );
  }

  const row = 'flex flex-wrap items-center gap-2 border-b border-line px-3 py-2 text-[12.5px] last:border-0';
  const panel = (() => {
    switch (tool) {
      case 'Device Manager':
        return s.devices.map((d) => (
          <div key={d.id} className={row}>
            {d.ok ? <CheckCircle2 className="size-4 text-[#0B7A5C]" /> : <AlertTriangle className="size-4 text-[#B45309]" aria-label={t('tsd.win.warning')} />}
            <span className="min-w-0 flex-1"><b>{d.name}</b> <span className="text-muted">· {d.group}{d.ok ? '' : ` · ${t('tsd.win.code28')}`}</span></span>
            <Button size="sm" variant="secondary" onClick={() => run({ type: 'update-driver', device: d.id, how: 'auto' })}>{t('tsd.win.searchAuto')}</Button>
            <Button size="sm" variant="secondary" onClick={() => run({ type: 'update-driver', device: d.id, how: 'disk' })}>{t('tsd.win.browse')}</Button>
          </div>
        ));
      case 'Services':
        return s.services.map((v) => (
          <div key={v.id} className={row}>
            <span className="min-w-0 flex-1"><b>{v.name}</b> <span className="text-muted">· {v.running ? t('tsd.win.running') : t('tsd.win.stopped')} · {v.start}</span></span>
            <select aria-label={t('tsd.win.startType', { name: v.name })} value={v.start} onChange={(e) => run({ type: 'service-mode', id: v.id, start: e.target.value as WinState['services'][number]['start'] })} className={cx(inputClass, 'h-8 w-32 text-[12px]')}>
              <option>Automatic</option><option>Manual</option><option>Disabled</option>
            </select>
            {v.running ? <Button size="sm" variant="secondary" onClick={() => run({ type: 'service-stop', id: v.id })}>{t('tsd.win.stop')}</Button>
              : <Button size="sm" variant="secondary" onClick={() => run({ type: 'service-start', id: v.id })}>{t('tsd.win.start')}</Button>}
          </div>
        ));
      case 'Task Manager':
        return (
          <>
            <p className="px-3 pt-2 text-[11.5px] font-bold text-muted">{t('tsd.win.processes')}</p>
            {[...s.processes].sort((a, b) => b.cpu - a.cpu).map((p) => (
              <div key={p.id} className={row}>
                <span className="min-w-0 flex-1"><b>{p.name}</b> <span className="text-muted">· {p.cpu}% CPU{p.path ? ` · ${p.path}` : ''}</span></span>
                <Button size="sm" variant="secondary" onClick={() => run({ type: 'end-task', id: p.id })}>{t('tsd.win.endTask')}</Button>
              </div>
            ))}
            <p className="px-3 pt-3 text-[11.5px] font-bold text-muted">{t('tsd.win.startup')}</p>
            {s.startup.map((x) => (
              <div key={x.id} className={row}>
                <span className="min-w-0 flex-1"><b>{x.name}</b> <span className="text-muted">· {t('tsd.win.impact', { impact: x.impact })} · {x.on ? t('tsd.win.enabled') : t('tsd.win.disabled')}</span></span>
                <Button size="sm" variant="secondary" onClick={() => run({ type: 'startup', id: x.id, on: !x.on })}>{x.on ? t('tsd.win.disable') : t('tsd.win.enable')}</Button>
              </div>
            ))}
          </>
        );
      case 'Storage':
        return (
          <div className="p-3 text-[12.5px]">
            <p><b>C:</b> {t('tsd.win.free', { free: s.disk.size - s.disk.used, size: s.disk.size })}</p>
            <div className="mt-1 h-2 rounded-full bg-surface-2"><div className={cx('h-2 rounded-full', s.disk.used / s.disk.size > 0.9 ? 'bg-[#B42318]' : 'bg-brand')} style={{ width: `${Math.round((100 * s.disk.used) / s.disk.size)}%` }} /></div>
            <p className="mt-3 font-bold">{t('tsd.win.cleanup')}</p>
            {(['temp', 'recycle', 'updates', 'documents'] as const).map((f) => (
              <label key={f} className="mt-1 flex items-center gap-2"><input type="checkbox" checked={clean[f]} onChange={(e) => setClean({ ...clean, [f]: e.target.checked })} />{t(`tsd.win.clean.${f}`, { gb: s.disk[f] })}</label>
            ))}
            <Button size="sm" className="mt-2" onClick={() => { run({ type: 'cleanup', ...clean }); setClean({ temp: false, recycle: false, updates: false, documents: false }); }}>{t('tsd.win.cleanNow')}</Button>
          </div>
        );
      case 'Event Viewer':
        return c.events.map((e) => (
          <div key={e.id} className={row}>
            <span className={cx('w-20 shrink-0 font-semibold', e.level === 'Error' ? 'text-[#B42318]' : e.level === 'Warning' ? 'text-[#B45309]' : 'text-muted')}>{e.level}</span>
            <span className="w-12 shrink-0 text-muted">{e.time}</span>
            <span className="min-w-0 flex-1"><b>{e.source}</b> · {e.text}</span>
          </div>
        ));
      case 'Windows Security':
        return (
          <div className="flex flex-col gap-2 p-3 text-[12.5px]">
            <p>{s.quarantined ? t('tsd.win.clean2') : s.scanned ? t('tsd.win.scanned') : t('tsd.win.notScanned')}</p>
            <div className="flex gap-2">
              <Button size="sm" variant="secondary" onClick={() => run({ type: 'scan' })}>{t('tsd.win.scan')}</Button>
              <Button size="sm" variant="secondary" onClick={() => run({ type: 'quarantine' })}>{t('tsd.win.quarantine')}</Button>
            </div>
          </div>
        );
    }
  })();

  return (
    <div className="flex flex-col gap-3">
      <div className="rounded-2xl border border-line bg-surface p-4">
        <div className="flex flex-wrap items-center gap-2">
          <Ticket className="size-5 shrink-0 text-brand" />
          <p className="min-w-0 flex-1 text-[14px] font-semibold text-ink">{job.ticket?.text ?? t('tsd.win.ticket', { user: c.user, company: c.company })}</p>
          {timer}
          <Button size="sm" variant="ghost" icon={<X className="size-4" />} onClick={onQuit}>{t('sim.quit')}</Button>
        </div>
        <p className="mt-1 text-[12px] text-muted">{t('tsd.win.pc', { pc: c.pc, user: c.user, company: c.company })}</p>
        <div className="mt-3 rounded-xl bg-brand-soft p-3">
          <p className="text-[12px] font-bold text-brand">{t('tsd.net.step', { n: stepIndex + 1, total: steps.length })}</p>
          <p className="mt-0.5 text-[15px] font-semibold text-ink">{step.prompt}</p>
          {mistakes > 0 && <p className="mt-1 text-[13px] font-semibold text-[#B45309]">{t('tsd.win.notYet')}</p>}
          {hints.map((h) => <p key={h} className="mt-1 flex gap-1.5 text-[13px] text-ink"><Lightbulb className="mt-0.5 size-4 shrink-0 text-[#B45309]" />{h}</p>)}
          {target === 'fault' && <div className="mt-2 grid gap-1.5 sm:grid-cols-2">{WIN_FAULTS.map((f) => <button key={f} type="button" onClick={() => onType('fault', WIN_FAULT_LABEL[f])} className="rounded-lg border-[1.5px] border-line bg-surface px-3 py-2 text-left text-[13px] font-semibold text-ink hover:border-brand">{WIN_FAULT_LABEL[f]}</button>)}</div>}
          {target === 'evidence' && <div className="mt-2 flex flex-wrap gap-1.5">{WIN_TOOLS.map((w) => <button key={w} type="button" onClick={() => onType('evidence', w)} className="rounded-lg border-[1.5px] border-line bg-surface px-3 py-1.5 text-[13px] font-semibold text-ink hover:border-brand">{w}</button>)}</div>}
          {target === 'verify' && <Button size="sm" className="mt-2" icon={<Wrench className="size-4" />} onClick={() => run({ type: 'verify' })}>{VERIFY_ACTION[c.fault]}</Button>}
          {target === 'note' && (
            <form className="mt-2 flex flex-col gap-2" onSubmit={(e) => { e.preventDefault(); if (text.trim().length >= 10) onType('note', text.trim()); }}>
              <textarea value={text} onChange={(e) => setText(e.target.value)} rows={3} maxLength={600} aria-label={step.prompt} className={cx(inputClass, 'h-auto py-2')} placeholder={t('tsd.win.notePh')} />
              <Button size="sm" type="submit" disabled={text.trim().length < 10}>{t('tsd.net.closeTicket')}</Button>
            </form>
          )}
          {mode === 'practice' && step.hints.length > hintsUsed && <button type="button" onClick={onHint} className="mt-2 text-[13px] font-semibold text-brand hover:underline">{t('tsd.net.hint')}</button>}
        </div>
      </div>

      <div className="overflow-hidden rounded-2xl border border-line bg-surface">
        <div role="tablist" aria-label={t('tsd.win.tools')} className="flex flex-wrap gap-1 border-b border-line bg-surface-2 p-1.5">
          {WIN_TOOLS.map((w) => { const Icon = TOOL_ICON[w]; return (
            <button key={w} type="button" role="tab" aria-selected={tool === w} onClick={() => { setTool(w); setSaid(null); }}
              className={cx('inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-[12.5px] font-semibold', tool === w ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}><Icon className="size-4" />{w}</button>
          ); })}
        </div>
        {said && <p role="status" className="border-b border-line bg-[#FFF8E6] px-3 py-2 text-[12.5px] font-semibold text-ink">{said}</p>}
        <div role="tabpanel" aria-label={tool} className="max-h-[360px] overflow-y-auto">{panel}</div>
        {mode === 'practice' && practiceRun && <div className="border-t border-line p-2"><Button size="sm" variant="ghost" icon={<RefreshCw className="size-4" />} onClick={() => setFresh({ content: practiceContent(job), n: 1 })}>{t('tsd.win.newFault')}</Button></div>}
      </div>
    </div>
  );
}
