/**
 * U2-4a: the command-line troubleshooter. A user's PC at a South African office (made by the network engine from the
 * case's seed) has one fault on its connection. The learner works at a Windows command prompt (ipconfig, ping,
 * nslookup, tracert, arp, netsh) and the PC itself (plug the cable in), then answers step by step: what is wrong,
 * which command showed it, fix it (the engine checks the PC is healthy), prove it works (ping the file server and a
 * name), and a ticket note. Scored through the same steps and events as every simulator. Practice adds hints and
 * "New fault": a fresh seed, practised on the spot and never reported.
 */
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Cable, CheckCircle2, Lightbulb, Monitor, RefreshCw, Ticket, Wifi, X } from 'lucide-react';
import type { NetJob, ScenarioContent, ScenarioStep, SimMode } from '@simuwork/core';
import { Button, cx, inputClass } from '../../components/ui';
import { registerEnglish, useI18n } from '../../lib/i18n';
import enCode from 'virtual:locale/en/code';
import { EVIDENCE, FAULT_LABEL, FAULTS, generate, healthy, plugIn, run, startState, type NetState } from './engine';
import { practiceContent } from './practice';

registerEnglish(enCode);

export default function NetDesk({ job, variant, step, stepIndex, steps, mode, hintsUsed, mistakes = 0, timer, onHint, onType, onQuit, practiceRun }: {
  job: NetJob; variant: string | null; step: ScenarioStep; stepIndex: number; steps: ScenarioStep[]; mode: SimMode; hintsUsed: number; mistakes?: number; timer?: ReactNode;
  onHint: () => void; onType: (object: string, text: string) => void; onQuit: () => void;
  /** Practice only: plays a fresh fault as its own run (never reported). */
  practiceRun?: (content: ScenarioContent, onDone: () => void, onQuit: () => void) => ReactNode;
}) {
  const { t } = useI18n();
  const c = job.cases.find((x) => x.id === variant) ?? job.cases[0]!;
  const net = useMemo(() => generate(c.fault, c.seed), [c.fault, c.seed]);
  const [state, setState] = useState<NetState>(() => startState(net));
  const [lines, setLines] = useState<string[]>(() => ['Microsoft Windows [Version 10.0.22631]', '(c) Microsoft Corporation. All rights reserved.', '', t('code.net.tryHelp'), '']);
  const [cmd, setCmd] = useState('');
  const [history, setHistory] = useState<string[]>([]);
  const [text, setText] = useState('');
  const [fresh, setFresh] = useState<{ content: ScenarioContent; n: number } | null>(null);
  const [freshDone, setFreshDone] = useState(false);
  const screen = useRef<HTMLDivElement>(null);
  const practice = mode === 'practice';
  const target = 'target' in step ? step.target : '';
  const hints = step.hints.slice(0, hintsUsed);
  const prompt = `C:\\Users\\${net.office.user}>`;

  useEffect(() => { const el = screen.current; if (el) el.scrollTop = el.scrollHeight; }, [lines]);
  // The fix and the proof are checked by the engine, not typed: they report as soon as the PC is right.
  const fixed = healthy(net, state);
  useEffect(() => {
    if (target === 'fix' && fixed) onType('fix', 'fixed');
    if (target === 'test' && fixed && state.proved.name && state.proved.server) onType('test', 'ok');
  }, [target, fixed, state.proved.name, state.proved.server, onType]);

  const enter = (raw: string) => {
    const r = run(net, state, raw);
    setHistory((h) => [...h, raw].slice(-30));
    setLines((l) => (r.out[0] === '\f' ? [] : [...l, `${prompt}${raw}`, ...r.out, '']).slice(-400));
    setState(r.state);
    setCmd('');
  };
  const recall = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'ArrowUp' && history.length) { e.preventDefault(); setCmd(history[history.length - 1]!); }
  };

  if (fresh && practiceRun) {
    return (
      <div className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center gap-2 rounded-2xl border border-line bg-surface-2 px-4 py-3">
          <RefreshCw className="size-5 shrink-0 text-brand" />
          <p className="min-w-0 flex-1 text-[14px] font-semibold text-ink">{t('code.net.freshRun')}</p>
          <Button size="sm" variant="ghost" onClick={() => setFresh(null)}>{t('code.net.backToJob')}</Button>
        </div>
        {freshDone ? (
          <div className="rounded-2xl border border-line bg-surface p-5 text-center">
            <CheckCircle2 className="mx-auto size-8 text-[#0B7A5C]" />
            <p className="mt-2 font-semibold text-ink">{t('code.net.freshDone')}</p>
            <div className="mt-3 flex justify-center gap-2">
              <Button size="sm" onClick={() => { setFreshDone(false); setFresh({ content: practiceContent(job), n: fresh.n + 1 }); }}>{t('code.net.another')}</Button>
              <Button size="sm" variant="secondary" onClick={() => setFresh(null)}>{t('code.net.backToJob')}</Button>
            </div>
          </div>
        ) : <div key={fresh.n}>{practiceRun(fresh.content, () => setFreshDone(true), () => setFresh(null))}</div>}
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-3">
      {/* The ticket and the step. */}
      <div className="rounded-2xl border border-line bg-surface p-4">
        <div className="flex flex-wrap items-center gap-2">
          <Ticket className="size-5 shrink-0 text-brand" />
          <p className="min-w-0 flex-1 text-[14px] font-semibold text-ink">{job.ticket?.text ?? t('code.net.ticket', { user: net.office.user, company: net.office.company, town: net.office.town })}</p>
          {timer}
          <Button size="sm" variant="ghost" icon={<X className="size-4" />} onClick={onQuit}>{t('sim.quit')}</Button>
        </div>
        <p className="mt-1 text-[12px] text-muted">{t('code.net.office', { company: net.office.company, town: net.office.town, server: net.office.fileName, ssid: net.office.staffSsid })}</p>
        <div className="mt-3 rounded-xl bg-brand-soft p-3">
          <p className="text-[12px] font-bold text-brand">{t('code.net.step', { n: stepIndex + 1, total: steps.length })}</p>
          <p className="mt-0.5 text-[15px] font-semibold text-ink">{step.prompt}</p>
          {mistakes > 0 && <p className="mt-1 text-[13px] font-semibold text-[#B45309]">{t('code.net.notYet')}</p>}
          {hints.map((h) => <p key={h} className="mt-1 flex gap-1.5 text-[13px] text-ink"><Lightbulb className="mt-0.5 size-4 shrink-0 text-[#B45309]" />{h}</p>)}
          {target === 'fault' && (
            <div className="mt-2 grid gap-1.5 sm:grid-cols-2">
              {FAULTS.map((f) => <button key={f} type="button" onClick={() => onType('fault', FAULT_LABEL[f])} className="rounded-lg border-[1.5px] border-line bg-surface px-3 py-2 text-left text-[13px] font-semibold text-ink hover:border-brand">{FAULT_LABEL[f]}</button>)}
            </div>
          )}
          {target === 'evidence' && (
            <div className="mt-2 flex flex-wrap gap-1.5">
              {EVIDENCE.map((e) => <button key={e} type="button" onClick={() => onType('evidence', e)} className="rounded-lg border-[1.5px] border-line bg-surface px-3 py-1.5 font-mono text-[13px] text-ink hover:border-brand">{e}</button>)}
            </div>
          )}
          {target === 'fix' && <p className="mt-1 text-[13px] text-muted">{t('code.net.fixHow')}</p>}
          {target === 'test' && <p className="mt-1 text-[13px] text-muted">{t('code.net.testHow', { server: net.office.fileName })} {state.proved.server ? '✓' : ''} {state.proved.name ? '✓' : ''}</p>}
          {target === 'note' && (
            <form className="mt-2 flex flex-col gap-2" onSubmit={(e) => { e.preventDefault(); if (text.trim().length >= 10) onType('note', text.trim()); }}>
              <textarea value={text} onChange={(e) => setText(e.target.value)} rows={3} maxLength={600} aria-label={step.prompt} className={cx(inputClass, 'h-auto py-2')} placeholder={t('code.net.notePh')} />
              <Button size="sm" type="submit" disabled={text.trim().length < 10}>{t('code.net.closeTicket')}</Button>
            </form>
          )}
          {practice && step.hints.length > hintsUsed && <button type="button" onClick={onHint} className="mt-2 text-[13px] font-semibold text-brand hover:underline">{t('code.net.hint')}</button>}
        </div>
      </div>

      <div className="grid gap-3 lg:grid-cols-[1fr_240px]">
        {/* The command prompt. */}
        <div className="overflow-hidden rounded-2xl border border-[#1f2937] bg-[#0C0C0C]">
          <div ref={screen} role="log" aria-label={t('code.net.prompt')} className="h-[340px] overflow-y-auto whitespace-pre-wrap px-3 py-2 font-mono text-[12.5px] leading-[1.45] text-[#CCCCCC]">
            {lines.join('\n')}
          </div>
          <form className="flex items-center gap-1 border-t border-[#1f2937] px-3 py-2 font-mono text-[12.5px] text-[#CCCCCC]" onSubmit={(e) => { e.preventDefault(); enter(cmd); }}>
            <span className="shrink-0">{prompt}</span>
            <input value={cmd} onChange={(e) => setCmd(e.target.value)} onKeyDown={recall} autoCapitalize="off" autoCorrect="off" spellCheck={false} aria-label={t('code.net.type')}
              className="min-w-0 flex-1 bg-transparent text-[#FFFFFF] outline-none" />
          </form>
        </div>
        {/* The PC itself. */}
        <div className="flex flex-col gap-2 rounded-2xl border border-line bg-surface p-3 text-[13px]">
          <p className="flex items-center gap-1.5 font-bold text-ink"><Monitor className="size-4" />{state.pc.host}</p>
          <p className="flex items-center gap-1.5 text-muted">{state.pc.wifi ? <Wifi className="size-4" /> : <Cable className="size-4" />}
            {state.pc.wifi ? t('code.net.onWifi', { ssid: state.pc.ssid ?? '—' }) : state.pc.link ? t('code.net.cableIn') : t('code.net.cableOut')}</p>
          {!state.pc.wifi && !state.pc.link && <Button size="sm" variant="secondary" onClick={() => { setState(plugIn(state)); setLines((l) => [...l, t('code.net.plugged'), '']); }}>{t('code.net.plugIn')}</Button>}
          <p className="text-[12px] text-muted">{t('code.net.quick')}</p>
          <div className="flex flex-wrap gap-1">
            {['ipconfig /all', `ping ${net.office.gateway}`, `ping ${net.office.fileName}`, 'nslookup www.gov.za', ...(state.pc.wifi ? ['netsh wlan show interfaces'] : [])].map((q) => (
              <button key={q} type="button" onClick={() => enter(q)} className="rounded-md bg-surface-2 px-2 py-1 font-mono text-[11.5px] text-ink hover:bg-brand-soft">{q}</button>
            ))}
          </div>
          {practice && practiceRun && (
            <Button size="sm" variant="ghost" icon={<RefreshCw className="size-4" />} onClick={() => setFresh({ content: practiceContent(job), n: 1 })}>{t('code.net.newFault')}</Button>
          )}
        </div>
      </div>
    </div>
  );
}
