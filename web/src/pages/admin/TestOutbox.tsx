import { useQuery } from '@tanstack/react-query';
import { Mail, MessageSquare, RefreshCw } from 'lucide-react';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { Button, Card, EmptyState, Skeleton } from '../../components/ui';

type Item = { id: string; channel: 'sms' | 'email'; to: string; subject: string | null; body: string; at: string };

/** Links in a message, clickable (a mentor's link, a sign-in link). */
function Body({ text }: { text: string }) {
  const parts = text.split(/(https?:\/\/[^\s)]+)/g);
  return <p className="whitespace-pre-wrap break-words text-[14px] text-ink">{parts.map((p, i) => (/^https?:\/\//.test(p) ? <a key={i} href={p} className="font-semibold text-brand underline" target="_blank" rel="noreferrer">{p}</a> : p))}</p>;
}

/**
 * Test outbox (Srini, 29 Dec 2026): on a test server, every SMS, WhatsApp and email the platform would have sent,
 * newest first, so testers can open a mentor's link without real SMS or email. The API answers 404 on a live server.
 */
export default function TestOutbox() {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['test-outbox'], queryFn: () => api<{ data: Item[] }>('/test-outbox'), refetchInterval: 10_000 });
  return (
    <div className="sw-in mx-auto max-w-3xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-[24px] font-bold tracking-tight text-ink">{t('tob.title')}</h1>
          <p className="mt-1 text-[14px] text-muted">{t('tob.lead')}</p>
        </div>
        <Button variant="secondary" icon={<RefreshCw className="size-4" />} onClick={() => void q.refetch()}>{t('tob.refresh')}</Button>
      </div>
      {q.isPending ? <Skeleton className="h-40" /> : q.isError ? <Card className="p-5 text-[14px] text-muted">{t('tob.off')}</Card> : q.data.data.length === 0 ? (
        <EmptyState icon={<Mail className="size-6" />} title={t('tob.empty')} />
      ) : (
        <ul className="space-y-3">
          {q.data.data.map((m) => (
            <li key={m.id}>
              <Card className="space-y-2 p-4">
                <p className="flex flex-wrap items-center gap-2 text-[13px] text-muted">
                  {m.channel === 'email' ? <Mail className="size-4" aria-hidden /> : <MessageSquare className="size-4" aria-hidden />}
                  <span className="font-semibold text-ink">{m.channel === 'email' ? t('tob.email') : t('tob.sms')}</span>
                  <span>{t('tob.to', { to: m.to })}</span>
                  <span>· {new Date(m.at).toLocaleString()}</span>
                </p>
                {m.subject && <p className="text-[15px] font-semibold text-ink">{m.subject}</p>}
                <Body text={m.body} />
              </Card>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
