import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Image as ImageIcon } from 'lucide-react';
import { Badge, Button, Card, RevealInput, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { ConnectSteps } from './ConnectSteps';

type Pictures = { pixabay: string | null; pexels: string | null; openai: string | null; configured: boolean };

/**
 * V-3: HQ → Settings → Pictures for classroom videos. A free Pexels key for stock photos, and an OpenAI key for the
 * few slides stock has nothing for (about two US cents a picture). Write-only: only the last four characters show.
 */
export function PicturesCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['settings-pictures'], queryFn: () => api<{ data: Pictures }>('/platform/settings/pictures') });
  const [pixabay, setPixabay] = useState('');
  const [pexels, setPexels] = useState('');
  const [openai, setOpenai] = useState('');
  const save = useMutation({
    mutationFn: (body: Record<string, string>) => api<{ data: Pictures }>('/platform/settings/pictures', { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['settings-pictures'], r); setPixabay(''); setPexels(''); setOpenai(''); toast(t('cv.pic.saved')); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors).flat().join(' ') || e.message : t('common.error'), 'error'),
  });
  const p = q.data?.data;
  if (!p) return <Skeleton className="h-48 rounded-2xl" />;
  const submit = (e: FormEvent) => {
    e.preventDefault();
    const body: Record<string, string> = {};
    if (pixabay.trim()) body.pixabay_key = pixabay.trim();
    if (pexels.trim()) body.pexels_key = pexels.trim();
    if (openai.trim()) body.openai_key = openai.trim();
    if (Object.keys(body).length) save.mutate(body);
  };
  const field = 'h-10 rounded-lg border-[1.5px] border-line bg-surface px-3 font-mono text-[14px] font-normal text-ink focus:border-brand focus:outline-none';
  return (
    <Card id="pictures" className="scroll-mt-24 p-5">
      <div className="flex flex-wrap items-start gap-3">
        <ImageIcon className="mt-0.5 size-5 text-brand" />
        <div className="min-w-0 flex-1">
          <p className="flex flex-wrap items-center gap-2 font-semibold text-ink">{t('cv.pic.title')}<Badge tone={p.configured ? 'success' : 'warning'}>{t(p.configured ? 'set.ai.on' : 'set.ai.off')}</Badge></p>
          <p className="mt-1 text-[13px] text-muted">{t('cv.pic.lead')}</p>
        </div>
      </div>
      <form onSubmit={submit} className="mt-4 grid gap-3">
        <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('cv.pic.pixabay')}
          <RevealInput type="password" autoComplete="off" spellCheck={false} value={pixabay} onChange={(e) => setPixabay(e.target.value)} placeholder={p.pixabay ? `••••${p.pixabay}` : ''} className={field} />
        </label>
        {/* Pexels stopped giving out new keys (Dec 2026): the field shows only for an existing key. */}
        {p.pexels && (
          <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('cv.pic.pexels')}
            <RevealInput type="password" autoComplete="off" spellCheck={false} value={pexels} onChange={(e) => setPexels(e.target.value)} placeholder={`••••${p.pexels}`} className={field} />
            <span className="font-normal text-muted">{t('cv.pic.pexelsHint')}</span>
          </label>
        )}
        <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('cv.pic.openai')}
          <RevealInput type="password" autoComplete="off" spellCheck={false} value={openai} onChange={(e) => setOpenai(e.target.value)} placeholder={p.openai ? `••••${p.openai}` : 'sk-…'} className={field} />
          <span className="font-normal text-muted">{t('cv.pic.openaiHint')}</span>
        </label>
        <div><Button type="submit" loading={save.isPending} disabled={!pixabay.trim() && !pexels.trim() && !openai.trim()}>{t('common.save')}</Button></div>
      </form>
      <ConnectSteps open={!p.configured} steps={['cv.how.pic1', 'cv.how.pic2', 'cv.how.pic3']} link={{ href: 'https://pixabay.com/api/docs/', label: 'cv.how.picLink' }} />
    </Card>
  );
}
