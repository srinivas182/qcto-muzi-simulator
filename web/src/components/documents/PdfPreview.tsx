import { useEffect, useState } from 'react';
import { Download } from 'lucide-react';
import { Button, Drawer, Skeleton } from '../ui';
import { apiBlobGet } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/**
 * OB-3 (Srini, 20 Dec 2026): a PDF shown on the page (a template filled for a sample learner, the letterhead), with
 * a download button, instead of only a file to download.
 */
export function PdfPreview({ path, title, filename, onClose }: { path: string; title: string; filename: string; onClose: () => void }) {
  const { t } = useI18n();
  const [url, setUrl] = useState<string | null>(null);
  const [failed, setFailed] = useState(false);
  useEffect(() => {
    let made: string | null = null;
    let live = true;
    apiBlobGet(path).then((b) => { if (!live) return; made = URL.createObjectURL(new Blob([b], { type: 'application/pdf' })); setUrl(made); }).catch(() => live && setFailed(true));
    return () => { live = false; if (made) URL.revokeObjectURL(made); };
  }, [path]);
  return (
    <Drawer open onClose={onClose} title={title} subtitle={t('pdf.sub')} width="max-w-4xl"
      footer={url ? <a href={url} download={filename} className="inline-flex"><Button icon={<Download className="size-4" />}>{t('pdf.download')}</Button></a> : undefined}>
      {failed ? <p role="alert" className="text-[13px] text-[#B42318]">{t('pdf.failed')}</p>
        : url ? <iframe src={url} title={title} className="h-[75vh] w-full rounded-xl border border-line bg-white" />
          : <Skeleton className="h-[75vh] rounded-xl" />}
    </Drawer>
  );
}
