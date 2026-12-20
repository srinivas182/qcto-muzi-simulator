import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Mail, Send } from 'lucide-react';
import { Badge, Button, Card, Skeleton, useToast, RevealInput, cx } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { ConnectSteps } from './ConnectSteps';

type Mailer = 'brevo' | 'smtp' | 'log';
type MailInfo = {
  mailer: string; source: 'settings' | 'env'; ready: boolean; host: string; port: number; username: string; encryption: 'tls' | 'ssl';
  password_last4: string | null; brevo_last4: string | null; from_address: string; from_name: string;
};

const input = 'h-10 rounded-lg border-[1.5px] border-line bg-surface px-3 text-[14px] font-normal text-ink focus:border-brand focus:outline-none';

/**
 * W11: HQ → Settings → Email. Choose Brevo (API), SMTP or "log only", and the sender, without editing .env on the
 * server. Saved values win over .env. Keys and passwords are write-only: only the last four characters come back.
 */
export function EmailCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['settings-email'], queryFn: () => api<{ data: MailInfo }>('/platform/settings/email') });
  const [form, setForm] = useState<Partial<Record<keyof MailInfo | 'password' | 'brevo_key', string>>>({});
  const save = useMutation({
    mutationFn: (body: Record<string, string | number | null>) => api<{ data: MailInfo }>('/platform/settings/email', { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['settings-email'], r); qc.invalidateQueries({ queryKey: ['hq-setup'] }); setForm({}); toast(t('set.mail.saved')); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const [testTo, setTestTo] = useState('');
  const [lastId, setLastId] = useState<string | null>(null);
  const test = useMutation({
    mutationFn: () => api<{ data: { ok: boolean; message: string | null; to: string; message_id?: string | null } }>('/platform/settings/email/test', { method: 'POST', body: testTo.trim() ? { to: testTo.trim() } : {} }),
    onSuccess: (r) => { setLastId(r.data.ok ? r.data.message_id ?? null : null); toast(r.data.ok ? (r.data.message ?? t('set.mail.sent', { to: r.data.to })) : t('set.mail.fails', { message: r.data.message ?? '' }), r.data.ok ? 'success' : 'error'); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const m = q.data?.data;
  if (!m) return <Skeleton className="mt-4 h-48 rounded-2xl" />;
  const mailer = (form.mailer ?? (['brevo', 'smtp', 'log'].includes(m.mailer) ? m.mailer : 'log')) as Mailer;
  const val = (k: keyof MailInfo) => form[k] ?? String(m[k] ?? '');
  const set = (k: string, v: string) => setForm((f) => ({ ...f, [k]: v }));
  const submit = (e: FormEvent) => {
    e.preventDefault();
    const body: Record<string, string | number | null> = { mailer, from_address: val('from_address').trim() || null, from_name: val('from_name').trim() || null };
    if (mailer === 'brevo' && form.brevo_key?.trim()) body.brevo_key = form.brevo_key.trim();
    if (mailer === 'smtp') {
      Object.assign(body, { host: val('host').trim() || null, port: Number(val('port')) || null, username: val('username').trim() || null, encryption: val('encryption') || 'tls' });
      if (form.password) body.password = form.password;
    }
    save.mutate(body);
  };
  const choices: { id: Mailer; label: string }[] = [{ id: 'brevo', label: t('set.mail.brevo') }, { id: 'smtp', label: t('set.mail.smtp') }, { id: 'log', label: t('set.mail.log') }];

  return (
    <Card id="email" className="mt-4 scroll-mt-24 p-5">
      <div className="flex flex-wrap items-start gap-3">
        <Mail className="mt-0.5 size-5 text-brand" />
        <div className="min-w-0 flex-1">
          <p className="flex flex-wrap items-center gap-2 font-semibold text-ink">{t('set.mail.title')}
            <Badge tone={m.ready ? 'success' : 'warning'}>{t(m.ready ? 'set.mail.ready' : 'set.mail.notReady')}</Badge>
            {m.source === 'env' && <Badge tone="neutral">{t('set.mail.fromEnv')}</Badge>}
          </p>
          <p className="mt-1 text-[13px] text-muted">{t('set.mail.lead')}</p>
        </div>
      </div>
      <form onSubmit={submit} className="mt-4 grid gap-3 sm:grid-cols-2">
        <fieldset className="sm:col-span-2">
          <legend className="mb-1.5 text-[13px] font-semibold text-ink">{t('set.mail.provider')}</legend>
          <div className="flex flex-wrap gap-2" role="radiogroup">
            {choices.map((c) => (
              <button key={c.id} type="button" role="radio" aria-checked={mailer === c.id} onClick={() => set('mailer', c.id)}
                className={cx('rounded-lg border-[1.5px] px-3.5 py-2 text-[13px] font-semibold transition', mailer === c.id ? 'border-brand bg-brand-soft text-brand' : 'border-line text-ink hover:border-brand/40')}>{c.label}</button>
            ))}
          </div>
        </fieldset>
        {mailer === 'brevo' && (
          <label className="grid gap-1 text-[13px] font-semibold text-ink sm:col-span-2">{t('set.mail.brevoKey')}
            <RevealInput type="password" autoComplete="off" spellCheck={false} value={form.brevo_key ?? ''} onChange={(e) => set('brevo_key', e.target.value)}
              placeholder={m.brevo_last4 ? `••••${m.brevo_last4} · ${t('set.mail.keepSecret')}` : 'xkeysib-…'} className={cx(input, 'font-mono')} />
            <span className="text-[12px] font-normal text-muted">{t('set.mail.brevoHint')}</span>
          </label>
        )}
        {mailer === 'smtp' && (<>
          <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('set.mail.host')}
            <input value={val('host')} onChange={(e) => set('host', e.target.value)} spellCheck={false} placeholder="smtp-relay.brevo.com" className={input} />
          </label>
          <div className="grid grid-cols-2 gap-3">
            <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('set.mail.port')}
              <input inputMode="numeric" value={val('port')} onChange={(e) => set('port', e.target.value.replace(/\D/g, ''))} className={input} />
            </label>
            <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('set.mail.encryption')}
              <select value={val('encryption')} onChange={(e) => set('encryption', e.target.value)} className={input}>
                <option value="tls">STARTTLS (587)</option><option value="ssl">SSL/TLS (465)</option>
              </select>
            </label>
          </div>
          <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('set.mail.username')}
            <input value={val('username')} onChange={(e) => set('username', e.target.value)} autoComplete="off" spellCheck={false} className={input} />
          </label>
          <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('set.mail.password')}
            <RevealInput type="password" autoComplete="new-password" value={form.password ?? ''} onChange={(e) => set('password', e.target.value)}
              placeholder={m.password_last4 ? `••••${m.password_last4} · ${t('set.mail.keepSecret')}` : ''} className={input} />
          </label>
        </>)}
        {mailer !== 'log' && (<>
          <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('set.mail.fromAddress')}
            <input type="email" value={val('from_address')} onChange={(e) => set('from_address', e.target.value)} placeholder="learn@yourdomain.co.za" className={input} />
          </label>
          <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('set.mail.fromName')}
            <input value={val('from_name')} onChange={(e) => set('from_name', e.target.value)} className={input} />
          </label>
          <p className="text-[12px] text-muted sm:col-span-2">{t('set.mail.fromHint')}</p>
        </>)}
        <div className="flex flex-wrap gap-2 sm:col-span-2">
          <Button type="submit" loading={save.isPending}>{t('set.mail.save')}</Button>
          <input type="email" value={testTo} onChange={(e) => setTestTo(e.target.value)} placeholder={t('set.mail.testTo')} aria-label={t('set.mail.testTo')} className={cx(input, 'max-w-xs')} />
          <Button type="button" variant="secondary" icon={<Send className="size-4" />} loading={test.isPending} onClick={() => test.mutate()}>{t('set.mail.test')}</Button>
          {lastId && <p className="basis-full text-[12.5px] text-muted">{t('set.mail.msgId', { id: lastId })}</p>}
        </div>
      </form>
      <ConnectSteps open={!m.ready} steps={['cv.how.m1', 'cv.how.m2', 'cv.how.m3']} link={{ href: 'https://www.brevo.com', label: 'cv.how.mLink' }} />
    </Card>
  );
}
