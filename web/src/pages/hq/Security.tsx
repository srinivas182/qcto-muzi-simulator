import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ShieldAlert, ShieldCheck, Unlock } from 'lucide-react';
import { Badge, Button, Card, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

interface SecurityData {
  alert_email: boolean;
  virus_scan: boolean;
  counts: { kind: string; day: number; week: number }[];
  blocks: { ip: string; reason: string; until: string }[];
  top: { ip: string; count: number }[];
  events: { id: string; kind: string; ip: string | null; country: string | null; academy: string | null; who: string | null; detail: Record<string, unknown> | null; at: string }[];
}

const KINDS = ['login_failed', 'account_locked', 'blocked', 'trap', 'new_country', 'impossible_travel', 'sign_in', 'bad_upload', 'virus', 'scanner_down'] as const;
const isKind = (k: string): k is (typeof KINDS)[number] => (KINDS as readonly string[]).includes(k);
const when = (iso: string) => new Date(iso).toLocaleString('en-ZA', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const tone = (k: string) => (k === 'blocked' || k === 'impossible_travel' || k === 'trap' || k === 'virus' ? 'danger' : k === 'account_locked' || k === 'new_country' || k === 'bad_upload' || k === 'scanner_down' ? 'warning' : 'neutral');

/**
 * SEC-4 (Srini, 26 Dec 2026): what the attack watch saw. Wrong sign-ins, locked accounts, scans and attack paths,
 * blocked addresses (lift one early), and sign-ins from a new country or two countries within two hours.
 */
export default function Security() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['hq-security'], queryFn: () => api<{ data: SecurityData }>('/platform/security'), refetchInterval: 60_000 });
  const lift = useMutation({
    mutationFn: (ip: string) => api<{ data: SecurityData }>(`/platform/security/blocks/${encodeURIComponent(ip)}/lift`, { method: 'POST' }),
    onSuccess: (r) => { qc.setQueryData(['hq-security'], r); toast(t('hsec.lifted')); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const d = q.data?.data;
  const label = (k: string) => (isKind(k) ? t(`hsec.k.${k}`) : k);

  return (
    <div className="sw-in max-w-5xl space-y-5">
      <PageHeader title={t('hsec.title')} lead={t('hsec.lead')} />
      {!d ? <Skeleton className="h-64 rounded-2xl" /> : (
        <>
          {!d.alert_email && <p role="status" className="rounded-xl bg-[#FFF7E6] px-4 py-3 text-[14px] text-[#8A5A00]">{t('hsec.noEmail')}</p>}
          <p className="flex items-center gap-2 text-[14px] text-muted">{d.virus_scan ? <ShieldCheck className="size-4 text-[#0B7A5C]" /> : <ShieldAlert className="size-4 text-[#8A5A00]" />}{t(d.virus_scan ? 'hsec.scanOn' : 'hsec.scanOff')}</p>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {d.counts.filter((c) => c.kind !== 'sign_in').map((c) => (
              <Card key={c.kind} className="p-4">
                <p className="text-[13px] text-muted">{label(c.kind)}</p>
                <p className="mt-1 text-[26px] font-bold tabular-nums text-ink">{c.day}</p>
                <p className="text-[12px] text-muted">{t('hsec.week', { n: c.week })}</p>
              </Card>
            ))}
          </div>

          <Card className="p-0">
            <h2 className="flex items-center gap-2 border-b border-line px-4 py-3 font-semibold text-ink"><ShieldAlert className="size-5 text-[#B42328]" />{t('hsec.blocks')}</h2>
            {d.blocks.length === 0 ? <p className="flex items-center gap-2 p-4 text-[14px] text-muted"><ShieldCheck className="size-4 text-[#0B7A5C]" />{t('hsec.noBlocks')}</p> : (
              <ul className="divide-y divide-line">
                {d.blocks.map((b) => (
                  <li key={b.ip} className="flex flex-wrap items-center gap-3 px-4 py-3 text-[14px]">
                    <span className="font-mono font-semibold text-ink">{b.ip}</span>
                    <Badge tone="danger">{t(`hsec.r.${b.reason === 'login_failed' || b.reason === 'scanning' || b.reason === 'trap' ? b.reason : 'other'}`)}</Badge>
                    <span className="flex-1 text-muted">{t('hsec.until', { at: when(b.until) })}</span>
                    <Button size="sm" variant="secondary" icon={<Unlock className="size-4" />} loading={lift.isPending && lift.variables === b.ip} onClick={() => lift.mutate(b.ip)}>{t('hsec.lift')}</Button>
                  </li>
                ))}
              </ul>
            )}
          </Card>

          {d.top.length > 0 && (
            <Card className="p-4">
              <h2 className="font-semibold text-ink">{t('hsec.top')}</h2>
              <ul className="mt-2 flex flex-wrap gap-2">{d.top.map((x) => <li key={x.ip} className="rounded-full bg-surface-2 px-3 py-1 font-mono text-[13px] text-ink">{`${x.ip} · ${x.count}`}</li>)}</ul>
            </Card>
          )}

          <Card className="p-0">
            <h2 className="border-b border-line px-4 py-3 font-semibold text-ink">{t('hsec.recent')}</h2>
            {d.events.length === 0 ? <p className="p-4 text-[14px] text-muted">{t('hsec.none')}</p> : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-[13px]">
                  <thead className="text-muted"><tr>{(['when', 'what', 'ip', 'country', 'academy', 'who'] as const).map((h) => <th key={h} className="px-4 py-2 font-semibold">{t(`hsec.h.${h}`)}</th>)}</tr></thead>
                  <tbody className="divide-y divide-line">
                    {d.events.map((e) => (
                      <tr key={e.id}>
                        <td className="whitespace-nowrap px-4 py-2 text-muted">{when(e.at)}</td>
                        <td className="px-4 py-2"><Badge tone={tone(e.kind)}>{label(e.kind)}</Badge></td>
                        <td className="px-4 py-2 font-mono">{e.ip ?? '—'}</td>
                        <td className="px-4 py-2">{e.country ?? '—'}</td>
                        <td className="px-4 py-2">{e.academy ?? '—'}</td>
                        <td className="px-4 py-2">{e.who ?? '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Card>
        </>
      )}
    </div>
  );
}
