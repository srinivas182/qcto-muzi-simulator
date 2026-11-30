import { useRef, useState } from 'react';
import { Check, Copy, Gauge, Share2 } from 'lucide-react';
import { SCENE_INFO } from '@simuwork/core';
import { Button, Card } from '../../components/ui';
import { useI18n } from '../../lib/i18n';
import { bestLook, describeDevice, summary, type Device, type Measured } from '../../sim/phoneCheck';
import { medianFrameMs, type Quality } from '../../sim/quality';
import { SCENE_DEFS } from '../../sim/scenes';
import { SceneView } from '../../sim/view';

/** Loads a Detailed-look model the way the simulator does, timing the download. */
async function loadModel(url: string) {
  const [{ GLTFLoader }, { MeshoptDecoder }] = await Promise.all([
    import('three/examples/jsm/loaders/GLTFLoader.js'), import('three/examples/jsm/libs/meshopt_decoder.module.js'),
  ]);
  return (await new GLTFLoader().setMeshoptDecoder(MeshoptDecoder).loadAsync(url)).scene;
}

/**
 * Public (Sprint W1.5): "How well does this phone run the simulators?" Opens without signing in, draws each 3D
 * scene in each look while you watch, and gives a short result to copy or share. Nothing is sent anywhere.
 */
export default function PhoneCheck() {
  const { t } = useI18n();
  const canvas = useRef<HTMLCanvasElement>(null);
  const [running, setRunning] = useState<string | null>(null);
  const [results, setResults] = useState<Measured[]>([]);
  const [device, setDevice] = useState<Device | null>(null);
  const [copied, setCopied] = useState(false);
  const scenes = Object.keys(SCENE_DEFS);
  const done = device !== null && running === null && results.length > 0;
  const text = done ? summary(device, results, new Date()) : '';

  /** Draws one scene in one look and measures its opening move; for Detailed, also how long the models take. */
  const measure = (scene: string, quality: Quality): Promise<Measured> => new Promise((resolve) => {
    const started = performance.now();
    let modelsMs: number | undefined;
    const timedLoad = quality === 'detailed'
      ? async (url: string) => { const m = await loadModel(url); modelsMs = performance.now() - started; return m; }
      : undefined;
    const view = new SceneView(canvas.current!, SCENE_DEFS[scene]!, () => undefined, {
      quality, loadModel: timedLoad, motion: true,
      onFrames: (ms) => {
        const startMs = Math.round(performance.now() - started);
        // Give the models up to 8 seconds to arrive, so a slow network shows in the result.
        const finish = () => { view.dispose(); const m = medianFrameMs(ms); resolve({ scene, quality, fps: m > 0 ? Math.round(1000 / m) : 0, startMs, modelsMs: modelsMs === undefined ? undefined : Math.round(modelsMs) }); };
        if (!timedLoad) { finish(); return; }
        const until = performance.now() + 8000;
        const wait = () => (modelsMs !== undefined || performance.now() > until ? finish() : setTimeout(wait, 100));
        wait();
      },
    });
    view.apply(Object.fromEntries(Object.entries(SCENE_INFO[scene]?.objects ?? {}).map(([k, o]) => [k, o.start])), null);
  });

  const run = async () => {
    setResults([]);
    setCopied(false);
    setDevice(describeDevice(canvas.current?.getContext('webgl2') ?? null));
    const out: Measured[] = [];
    for (const scene of scenes) {
      const looks: Quality[] = ['simple', 'standard', ...((SCENE_INFO[scene]?.detail_kb ?? 0) > 0 ? ['detailed' as const] : [])];
      for (const quality of looks) {
        setRunning(`${SCENE_INFO[scene]?.title ?? scene} · ${quality}`);
        out.push(await measure(scene, quality));
        setResults([...out]);
      }
    }
    setRunning(null);
  };

  const copy = async () => { try { await navigator.clipboard.writeText(text); setCopied(true); } catch { setCopied(false); } };

  return (
    <main className="sw-in mx-auto w-full max-w-2xl flex-1 space-y-4 px-4 py-8">
      <div>
        <h1 className="flex items-center gap-2 text-[24px] font-bold tracking-tight text-ink"><Gauge className="size-6 text-brand" />{t('pc.title')}</h1>
        <p className="mt-1 text-[15px] text-muted">{t('pc.lead')}</p>
      </div>
      <Card className="overflow-hidden p-0">
        <canvas ref={canvas} aria-label={t('pc.canvas')} className="block aspect-[3/2] w-full bg-surface-2" />
        <div className="flex flex-wrap items-center gap-3 p-4">
          <Button onClick={() => void run()} loading={running !== null} disabled={running !== null}>{results.length ? t('pc.again') : t('pc.start')}</Button>
          <p role="status" className="text-[13px] text-muted">{running ? t('pc.running', { what: running }) : done ? t('pc.done') : t('pc.time')}</p>
        </div>
      </Card>

      {results.length > 0 && (
        <Card className="p-4">
          <table className="w-full text-left text-[14px]">
            <thead><tr className="text-[12px] uppercase tracking-wide text-muted"><th className="py-1">{t('pc.scene')}</th><th>{t('pc.look')}</th><th>{t('pc.fps')}</th><th>{t('pc.best')}</th></tr></thead>
            <tbody>
              {results.map((r) => (
                <tr key={`${r.scene}-${r.quality}`} className="border-t border-line">
                  <td className="py-1.5">{SCENE_INFO[r.scene]?.title ?? r.scene}</td>
                  <td>{r.quality}{r.modelsMs !== undefined && <span className="text-muted"> · {(r.modelsMs / 1000).toFixed(1)} s</span>}</td>
                  <td className={r.fps >= 25 ? 'text-ink' : 'font-semibold text-[#C92A2F]'}>{r.fps}</td>
                  <td>{bestLook(results, r.scene) === r.quality && <Check aria-label={t('pc.best')} className="size-4 text-brand" />}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </Card>
      )}

      {done && (
        <Card className="space-y-3 p-4">
          <p className="text-[14px] text-ink">{t('pc.send')}</p>
          <pre className="max-h-48 overflow-auto whitespace-pre-wrap rounded-lg bg-surface-2 p-3 text-[12px] text-ink">{text}</pre>
          <div className="flex flex-wrap gap-2">
            <Button variant="secondary" onClick={() => void copy()}><Copy className="size-4" />{copied ? t('pc.copied') : t('pc.copy')}</Button>
            <a className="inline-flex h-10 items-center gap-2 rounded-lg border border-line px-4 text-[14px] font-semibold text-ink" href={`https://wa.me/?text=${encodeURIComponent(text)}`} target="_blank" rel="noreferrer">
              <Share2 className="size-4" />{t('pc.whatsapp')}
            </a>
          </div>
        </Card>
      )}
      <p className="text-[12px] text-muted">{t('pc.privacy')}</p>
    </main>
  );
}
