/**
 * U2-4b: the network builder. A small office (made by the builder engine from the case's seed): the router on the
 * fibre line, switches, a Wi-Fi access point, PCs, a printer and a file server, by room. The learner cables them
 * (tap one device, then another), sets the router's DHCP, fixed addresses for the printer and server, the Wi-Fi,
 * and tests with ping. Or, in a "fix" job, finds and fixes the fault in a network someone else built. The engine
 * checks each need live; the steps tick themselves when the network is right. Touch-first: no dragging.
 */
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Cable, Check, CircleX, Laptop, Lightbulb, Monitor, Printer, Router, Server, Ticket, Unplug, Wifi, X, Network } from 'lucide-react';
import type { NetBuildJob, ScenarioStep, SimMode } from '@simuwork/core';
import { Button, cx, inputClass } from '../../components/ui';
import { registerEnglish, useI18n } from '../../lib/i18n';
import enCode from 'virtual:locale/en/code';
import { addresses, BUILD_FAULT_LABEL, BUILD_FAULTS, cableProblem, check, done, generate, NEED_LABEL, reaches, wiredUp, type Build, type DevKind } from './engine';

registerEnglish(enCode);

const ICON: Record<DevKind, typeof Router> = { router: Router, switch: Network, ap: Wifi, pc: Monitor, laptop: Laptop, printer: Printer, server: Server };

export default function NetBuildDesk({ job, variant, step, stepIndex, steps, mode, hintsUsed, mistakes = 0, timer, onHint, onType, onQuit }: {
  job: NetBuildJob; variant: string | null; step: ScenarioStep; stepIndex: number; steps: ScenarioStep[]; mode: SimMode; hintsUsed: number; mistakes?: number; timer?: ReactNode;
  onHint: () => void; onType: (object: string, text: string) => void; onQuit: () => void; practiceRun?: unknown;
}) {
  const { t } = useI18n();
  const k = job.cases.find((x) => x.id === variant) ?? job.cases[0]!;
  const c = useMemo(() => generate(k.kind, k.level, k.seed, k.fault), [k.kind, k.level, k.seed, k.fault]);
  const [b, setB] = useState<Build>(() => structuredClone(c.start));
  const [sel, setSel] = useState<string | null>(null);
  const [from, setFrom] = useState<string | null>(null);
  const [msg, setMsg] = useState<string | null>(null);
  const [pings, setPings] = useState<{ line: string; ok: boolean }[]>([]);
  const [proved, setProved] = useState({ internet: false, office: false });
  const [text, setText] = useState('');
  const target = 'target' in step ? step.target : '';
  const hints = step.hints.slice(0, hintsUsed);
  const need = check(c, b);
  const ok = done(c, b);
  const ad = addresses(c, b);
  const dev = (id: string) => c.devices.find((d) => d.id === id)!;
  const rooms = [...new Set(c.devices.map((d) => d.room))];
  const office = c.devices.some((d) => d.id === 'server') ? 'server' : 'printer';

  // The engine ticks the network steps as soon as the network is right.
  useEffect(() => {
    if (target === 'connect' && wiredUp(c, b)) onType('connect', 'wired');
    if ((target === 'address' || target === 'fix') && ok) onType(target, target === 'fix' ? 'fixed' : 'ok');
    if (target === 'test' && ok && proved.internet && proved.office) onType('test', 'ok');
  }, [target, b, ok, proved.internet, proved.office, c, onType]);

  const tap = (id: string) => {
    setMsg(null);
    if (from === null) { setSel(id); return; }
    if (from === id) { setFrom(null); return; }
    const problem = cableProblem(c, b, from, id);
    if (problem) { setMsg(problem); setFrom(null); return; }
    setB({ ...b, cables: [...b.cables, [from, id]] });
    setFrom(null);
  };
  const unplug = (i: number) => setB({ ...b, cables: b.cables.filter((_, j) => j !== i) });
  const setHost = (id: string, h: Partial<Build['conf']['hosts'][string]>) => setB({ ...b, conf: { ...b.conf, hosts: { ...b.conf.hosts, [id]: { ...b.conf.hosts[id]!, ...h } } } });
  const ping = (src: string, to: string) => {
    const good = reaches(c, b, src, to);
    const name = to === 'internet' ? 'www.gov.za' : dev(to).label;
    setPings((p) => [{ line: `${dev(src).label} → ${name}: ${good ? t('code.nb.reply') : t('code.nb.noReply')}`, ok: good }, ...p].slice(0, 8));
    if (good && ok && dev(src).kind !== 'laptop') setProved((x) => ({ internet: x.internet || to === 'internet', office: x.office || to === office }));
  };
  const s = sel ? dev(sel) : null;

  return (
    <div className="flex flex-col gap-3">
      <div className="rounded-2xl border border-line bg-surface p-4">
        <div className="flex flex-wrap items-center gap-2">
          <Ticket className="size-5 shrink-0 text-brand" />
          <p className="min-w-0 flex-1 text-[14px] font-semibold text-ink">{job.ticket?.text ?? t(c.kind === 'fix' ? 'code.nb.fixTicket' : 'code.nb.buildTicket', { company: c.company, town: c.town })}</p>
          {timer}
          <Button size="sm" variant="ghost" icon={<X className="size-4" />} onClick={onQuit}>{t('sim.quit')}</Button>
        </div>
        <p className="mt-1 text-[12px] text-muted">{t('code.nb.office', { company: c.company, town: c.town, net: `10.0.${c.net}.0/24`, router: b.conf.router.lan })}</p>
        <ul className="mt-2 grid gap-1 sm:grid-cols-2" aria-label={t('code.nb.needs')}>
          {c.needs.map((n) => (
            <li key={n} className={cx('flex items-center gap-1.5 text-[12.5px]', need[n] ? 'text-[#0B7A5C]' : 'text-muted')}>
              {need[n] ? <Check className="size-4 shrink-0" /> : <CircleX className="size-4 shrink-0" />}{NEED_LABEL[n]}
            </li>
          ))}
        </ul>
        <div className="mt-3 rounded-xl bg-brand-soft p-3">
          <p className="text-[12px] font-bold text-brand">{t('code.net.step', { n: stepIndex + 1, total: steps.length })}</p>
          <p className="mt-0.5 text-[15px] font-semibold text-ink">{step.prompt}</p>
          {mistakes > 0 && <p className="mt-1 text-[13px] font-semibold text-[#B45309]">{t('code.net.notYet')}</p>}
          {hints.map((h) => <p key={h} className="mt-1 flex gap-1.5 text-[13px] text-ink"><Lightbulb className="mt-0.5 size-4 shrink-0 text-[#B45309]" />{h}</p>)}
          {target === 'fault' && (
            <div className="mt-2 grid gap-1.5 sm:grid-cols-2">
              {BUILD_FAULTS.map((f) => <button key={f} type="button" onClick={() => onType('fault', BUILD_FAULT_LABEL[f])} className="rounded-lg border-[1.5px] border-line bg-surface px-3 py-2 text-left text-[13px] font-semibold text-ink hover:border-brand">{BUILD_FAULT_LABEL[f]}</button>)}
            </div>
          )}
          {target === 'note' && (
            <form className="mt-2 flex flex-col gap-2" onSubmit={(e) => { e.preventDefault(); if (text.trim().length >= 10) onType('note', text.trim()); }}>
              <textarea value={text} onChange={(e) => setText(e.target.value)} rows={3} maxLength={600} aria-label={step.prompt} className={cx(inputClass, 'h-auto py-2')} placeholder={t('code.nb.notePh')} />
              <Button size="sm" type="submit" disabled={text.trim().length < 10}>{t('code.net.closeTicket')}</Button>
            </form>
          )}
          {mode === 'practice' && step.hints.length > hintsUsed && <button type="button" onClick={onHint} className="mt-2 text-[13px] font-semibold text-brand hover:underline">{t('code.net.hint')}</button>}
        </div>
      </div>

      <div className="grid gap-3 lg:grid-cols-[1fr_300px]">
        {/* The floor plan: devices by room. */}
        <div className="rounded-2xl border border-line bg-surface p-3">
          <div className="mb-2 flex flex-wrap items-center gap-2">
            <Button size="sm" variant={from ? 'primary' : 'secondary'} icon={<Cable className="size-4" />} disabled={!sel && !from} onClick={() => setFrom(from ? null : sel)}>
              {from ? t('code.nb.cableTo', { from: dev(from).label }) : t('code.nb.cableFrom')}
            </Button>
            {msg && <p role="alert" className="text-[13px] font-semibold text-[#B42318]">{msg}</p>}
          </div>
          <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
            {rooms.map((room) => (
              <section key={room} aria-label={room} className="rounded-xl border border-dashed border-line p-2">
                <h4 className="mb-1.5 text-[11.5px] font-bold text-muted">{room}</h4>
                <div className="flex flex-col gap-1.5">
                  {c.devices.filter((d) => d.room === room).map((d) => {
                    const Icon = ICON[d.kind];
                    const a = ad[d.id];
                    const links = b.cables.filter(([x, y]) => x === d.id || y === d.id).map(([x, y]) => dev(x === d.id ? y : x).label);
                    return (
                      <button key={d.id} type="button" onClick={() => tap(d.id)} aria-pressed={sel === d.id}
                        className={cx('flex items-start gap-2 rounded-lg border-[1.5px] px-2 py-1.5 text-left text-[12.5px]', from === d.id ? 'border-[#F59E0B] bg-[#FFF8E6]' : sel === d.id ? 'border-brand bg-brand-soft' : 'border-line bg-surface hover:border-brand')}>
                        <Icon className="mt-0.5 size-4 shrink-0 text-ink" />
                        <span className="min-w-0 flex-1">
                          <span className="block font-semibold text-ink">{d.label}</span>
                          <span className="block truncate text-[11px] text-muted">
                            {d.kind === 'router' ? b.conf.router.lan : d.kind === 'switch' || d.kind === 'ap' ? (links.length ? links.join(', ') : t('code.nb.notConnected'))
                              : a?.ip ? `${a.ip}${a.how === 'dhcp' ? ' (DHCP)' : ''}` : a?.how === 'apipa' ? t('code.nb.noAddress') : t('code.nb.notConnected')}
                          </span>
                        </span>
                      </button>
                    );
                  })}
                </div>
              </section>
            ))}
          </div>
          <h4 className="mt-3 text-[12px] font-bold text-muted">{t('code.nb.cables', { n: b.cables.length })}</h4>
          <ul className="mt-1 flex flex-wrap gap-1.5">
            {b.cables.map(([x, y], i) => (
              <li key={`${x}-${y}-${i}`} className="flex items-center gap-1 rounded-full bg-surface-2 px-2 py-0.5 text-[12px] text-ink">
                {dev(x).label} ↔ {dev(y).label}
                <button type="button" onClick={() => unplug(i)} aria-label={t('code.nb.unplug', { a: dev(x).label, b: dev(y).label })} className="text-muted hover:text-[#B42318]"><Unplug className="size-3.5" /></button>
              </li>
            ))}
          </ul>
        </div>

        {/* Settings for the selected device, and the ping tester. */}
        <div className="flex flex-col gap-3">
          <div className="rounded-2xl border border-line bg-surface p-3 text-[13px]">
            {!s ? <p className="text-muted">{t('code.nb.pick')}</p> : (
              <>
                <p className="mb-2 font-bold text-ink">{s.label}</p>
                {s.kind === 'router' && (
                  <div className="flex flex-col gap-2">
                    <label className="flex items-center gap-2"><input type="checkbox" checked={b.conf.router.dhcp} onChange={(e) => setB({ ...b, conf: { ...b.conf, router: { ...b.conf.router, dhcp: e.target.checked } } })} />{t('code.nb.dhcpOn')}</label>
                    <div className="flex items-center gap-1 text-[12px] text-muted">{t('code.nb.pool')} .
                      <input aria-label={t('code.nb.poolStart')} type="number" min={2} max={250} value={b.conf.router.pool[0]} onChange={(e) => setB({ ...b, conf: { ...b.conf, router: { ...b.conf.router, pool: [Number(e.target.value), b.conf.router.pool[1]] } } })} className={cx(inputClass, 'h-8 w-16')} />
                      – .<input aria-label={t('code.nb.poolEnd')} type="number" min={2} max={254} value={b.conf.router.pool[1]} onChange={(e) => setB({ ...b, conf: { ...b.conf, router: { ...b.conf.router, pool: [b.conf.router.pool[0], Number(e.target.value)] } } })} className={cx(inputClass, 'h-8 w-16')} />
                    </div>
                  </div>
                )}
                {(s.kind === 'pc' || s.kind === 'printer' || s.kind === 'server') && (() => {
                  const h = b.conf.hosts[s.id]!;
                  return (
                    <div className="flex flex-col gap-2">
                      <label className="flex items-center gap-2"><input type="radio" name="addr" checked={h.auto} onChange={() => setHost(s.id, { auto: true })} />{t('code.nb.auto')}</label>
                      <label className="flex items-center gap-2"><input type="radio" name="addr" checked={!h.auto} onChange={() => setHost(s.id, { auto: false })} />{t('code.nb.fixed')}</label>
                      {!h.auto && (
                        <>
                          <input aria-label={t('code.nb.ip')} placeholder={`10.0.${c.net}.20`} value={h.ip} onChange={(e) => setHost(s.id, { ip: e.target.value.trim() })} className={cx(inputClass, 'h-9 font-mono')} />
                          <input aria-label={t('code.nb.gateway')} placeholder={b.conf.router.lan} value={h.gw} onChange={(e) => setHost(s.id, { gw: e.target.value.trim() })} className={cx(inputClass, 'h-9 font-mono')} />
                        </>
                      )}
                    </div>
                  );
                })()}
                {s.kind === 'ap' && (
                  <div className="flex flex-col gap-1">
                    <p className="text-[12px] text-muted">{t('code.nb.ssids', { staff: b.conf.ap.staff, guest: b.conf.ap.guest })}</p>
                    <label className="flex items-center gap-2"><input type="checkbox" checked={b.conf.ap.isolate} onChange={(e) => setB({ ...b, conf: { ...b.conf, ap: { ...b.conf.ap, isolate: e.target.checked } } })} />{t('code.nb.isolate')}</label>
                  </div>
                )}
                {s.kind === 'laptop' && (
                  <label className="flex flex-col gap-1">{t('code.nb.join')}
                    <select value={b.conf.wifi[s.id] ?? ''} onChange={(e) => setB({ ...b, conf: { ...b.conf, wifi: { ...b.conf.wifi, [s.id]: e.target.value } } })} className={cx(inputClass, 'h-9')}>
                      <option value="">{t('code.nb.noWifi')}</option><option value={b.conf.ap.staff}>{b.conf.ap.staff}</option><option value={b.conf.ap.guest}>{b.conf.ap.guest}</option>
                    </select>
                  </label>
                )}
                {s.kind === 'switch' && <p className="text-muted">{t('code.nb.switchHelp')}</p>}
              </>
            )}
          </div>
          <div className="rounded-2xl border border-line bg-surface p-3 text-[13px]">
            <p className="mb-1.5 font-bold text-ink">{t('code.nb.test')}</p>
            {s && (s.kind === 'pc' || s.kind === 'laptop' || s.kind === 'server') ? (
              <div className="flex flex-wrap gap-1.5">
                <Button size="sm" variant="secondary" onClick={() => ping(s.id, 'internet')}>{t('code.nb.pingNet')}</Button>
                <Button size="sm" variant="secondary" onClick={() => ping(s.id, office)}>{t('code.nb.pingOffice', { name: dev(office).label })}</Button>
              </div>
            ) : <p className="text-muted">{t('code.nb.testHelp')}</p>}
            <ul role="log" aria-label={t('code.nb.results')} className="mt-2 flex flex-col gap-0.5 font-mono text-[11.5px]">
              {pings.map((p, i) => <li key={i} className={p.ok ? 'text-[#0B7A5C]' : 'text-[#B42318]'}>{p.line}</li>)}
            </ul>
          </div>
        </div>
      </div>
    </div>
  );
}
