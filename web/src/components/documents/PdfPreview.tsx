import { useEffect, useState } from 'react';
import { Download } from 'lucide-react';
import { Button, Drawer, Skeleton } from '../ui';
import { apiBlobGet } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/**
 * OB-3 (Srini, 20 Dec 2026): a PDF shown on the page (a template filled for a sample learner, the letterhead), with
 * a download button, instead of only a file to download.
 */
export function PdfPreview({ path, title, filename, subtitle, onClose }: { path: string; title: string; filename: string; subtitle?: string; onClose: () => void }) {
  const { t } = useI18n();
  const [url, setUrl] = useState<string | null>(null);
  const [failed, setFailed] = useState(false);
  const [shown, setShown] = useState(true);
  const [isPdf, setIsPdf] = useState(true); // a Word file cannot be shown in the browser: download it instead
  useEffect(() => {
    let made: string | null = null;
    let live = true;
    apiBlobGet(path).then((b) => { if (!live) return; made = URL.createObjectURL(b.type ? b : new Blob([b], { type: 'application/pdf' })); setShown(!/word|officedocument/.test(b.type)); setIsPdf(!/word|officedocument|image/.test(b.type)); setUrl(made); }).catch(() => live && setFailed(true));
    return () => { live = false; if (made) URL.revokeObjectURL(made); };
  }, [path]);
  return (
    <Drawer open onClose={onClose} title={title} subtitle={subtitle ?? t('pdf.sub')} width="max-w-4xl"
      footer={url ? <a href={url} download={filename} className="inline-flex"><Button icon={<Download className="size-4" />}>{t(isPdf ? 'pdf.download' : 'pdf.downloadFile')}</Button></a> : undefined}>
      {failed ? <p role="alert" className="text-[13px] text-[#B42318]">{t('pdf.failed')}</p>
        : url && !shown ? <p className="rounded-xl bg-surface-2 px-4 py-6 text-center text-[14px] text-muted">{t('pdf.noPreview')}</p>
        : url ? <iframe src={url} title={title} className="h-[75vh] w-full rounded-xl border border-line bg-white" />
          : <Skeleton className="h-[75vh] rounded-xl" />}
    </Drawer>
  );
}
