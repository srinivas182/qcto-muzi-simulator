import { useDeferredValue, useMemo, useRef, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Check, Pause, Play, Search, UserRound } from 'lucide-react';
import { Button, Drawer, Skeleton, cx } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

export type Who = 'thandi' | 'sipho';
type AvatarItem = { id: string; name: string; gender: string; image: string | null; video: string | null; engines?: string[]; own?: boolean; group?: string | null; tags?: string[]; voice?: string | null };
type VoiceItem = { id: string; name: string; language: string; gender: string; sample: string | null; own?: boolean };
export type Catalogue = { avatars: AvatarItem[]; voices: VoiceItem[]; complete?: boolean };

/** HeyGen's presenters and voices for this key (cached on the server for six hours). */
export function useCatalogue(enabled: boolean) {
  return useQuery({
    queryKey: ['heygen-catalogue'], enabled, staleTime: 30 * 60_000, retry: false,
    queryFn: async () => (await api<{ data: Catalogue }>('/platform/settings/avatar/catalogue')).data,
    // P4: while HeyGen's whole library is still being read, ask again every 15 seconds until it is complete.
    refetchInterval: (query) => (query.state.data?.complete === false ? 15_000 : false),
  });
}

/** What is chosen now, shown on the Settings card: the presenter's photo, name and voice. */
export function ChosenLook({ look, catalogue }: { look: string | null; catalogue: Catalogue | undefined }) {
  const { t } = useI18n();
  const [a, v] = (look ?? '').split('|');
  const avatar = catalogue?.avatars.find((x) => x.id === a);
  const voice = catalogue?.voices.find((x) => x.id === v);
  return (
    <span className="flex min-w-0 items-center gap-2.5">
      {avatar?.image ? <img src={avatar.image} alt="" className="size-10 shrink-0 rounded-lg bg-surface-2 object-cover" loading="lazy" /> : <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-surface-2"><UserRound className="size-5 text-muted" /></span>}
      <span className="min-w-0 text-[13px] font-normal">
        <span className="block truncate font-semibold text-ink">{look ? (avatar?.name ?? a) : t('set.av.notChosen')}</span>
        {look && <span className="block truncate text-muted">{voice ? `${voice.name} · ${voice.language}` : v}</span>}
      </span>
    </span>
  );
}

/**
 * A5: choose a presenter's look and voice from HeyGen's own list (its ready-made presenters, and any trainer copies
 * recorded in this account): photos to pick from, voice samples to play. Nothing is typed. Saving stores "avatar_id|voice_id" as before.
 */
export function PresenterPicker({ name, gender: startGender, open, onClose, current, onUse, saving }: {
  /** Whose look this is: "Thandi", or an academy trainer's name. */
  name: string; gender: '' | 'female' | 'male'; open: boolean; onClose: () => void; current: string | null; onUse: (look: string) => void; saving: boolean;
}) {
  const { t } = useI18n();
  const q = useCatalogue(open);
  const [cur] = useState(() => (current ?? '').split('|'));
  const [avatar, setAvatar] = useState<string>(cur[0] ?? '');
  const [voice, setVoice] = useState<string>(cur[1] ?? '');
  const [voiceTouched, setVoiceTouched] = useState(!!cur[1]);
  const [gender, setGender] = useState<'' | 'female' | 'male'>(startGender);
  const [typed, setTyped] = useState('');
  const search = useDeferredValue(typed.trim().toLowerCase());
  const [standardOnly, setStandardOnly] = useState(true);
  const [person, setPerson] = useState<string | null>(null);
  const [shown, setShown] = useState(48);
  const [playing, setPlaying] = useState<string | null>(null);
  const audio = useRef<HTMLAudioElement | null>(null);
  // P3: one card per person (HeyGen's group), your own copies first; search by name or tag; Standard-quality looks by default.
  // P4: a look with no gender recorded stays in Women and Men; Standard-only hidden matches are counted, to offer them.
  const standard = (x: AvatarItem) => !!x.own || !x.engines?.length || x.engines.includes('avatar_iii');
  const { people, hidden } = useMemo(() => {
    const ok = (x: AvatarItem) => !gender || !x.gender || x.gender === gender;
    const map = new Map<string, { key: string; name: string; own: boolean; looks: AvatarItem[]; text: string }>();
    let hidden = 0;
    for (const x of q.data?.avatars ?? []) {
      if (!ok(x)) continue;
      if (standardOnly && !standard(x)) {
        if (search && `${x.name} ${(x.tags ?? []).join(' ')}`.toLowerCase().includes(search)) hidden++;
        continue;
      }
      const key = x.group ?? x.name.split(' ')[0] ?? x.id;
      const g = map.get(key) ?? { key, name: x.name.split(' ')[0] ?? x.name, own: !!x.own, looks: [], text: '' };
      g.looks.push(x);
      g.text += ` ${x.name} ${(x.tags ?? []).join(' ')}`.toLowerCase();
      map.set(key, g);
    }
    return { people: [...map.values()].filter((g) => !search || g.text.includes(search)).sort((a, b) => Number(b.own) - Number(a.own)), hidden };
  }, [q.data, gender, standardOnly, search]);
  const open1 = person ? people.find((g) => g.key === person) ?? null : null;
  const chosenLook = q.data?.avatars.find((x) => x.id === avatar);
  // A voice copy may have no gender set: it stays in the list. The chosen presenter's own voice comes first.
  const voices = useMemo(() => {
    const list = (q.data?.voices ?? []).filter((x) => !gender || !x.gender || x.gender === gender);
    const own = chosenLook?.voice;
    return own ? [...list.filter((x) => x.id === own), ...list.filter((x) => x.id !== own)] : list;
  }, [q.data, gender, chosenLook]);
  const pickLook = (x: AvatarItem) => {
    setAvatar(x.id);
    if (!voiceTouched && x.voice && q.data?.voices.some((v) => v.id === x.voice)) setVoice(x.voice);
  };
  const play = (v: VoiceItem) => {
    audio.current?.pause();
    if (playing === v.id || !v.sample) { setPlaying(null); return; }
    const a = new Audio(v.sample);
    a.onended = () => setPlaying(null);
    audio.current = a;
    void a.play().catch(() => setPlaying(null));
    setPlaying(v.id);
  };
  const close = () => { audio.current?.pause(); setPlaying(null); onClose(); };
  return (
    <Drawer open={open} onClose={close} title={t('set.av.pickTitle', { name })} width="max-w-3xl"
      footer={<Button onClick={() => onUse(`${avatar}|${voice}`)} disabled={!avatar || !voice} loading={saving}>{t('set.av.use', { name })}</Button>}>
      {q.isError ? <p className="text-[14px] text-[#B42328]">{q.error instanceof ApiError ? q.error.message : t('common.error')}</p> : !q.data ? <Skeleton className="h-96 rounded-xl" /> : (
        <div className="grid gap-5">
          <div className="flex flex-wrap items-center gap-2">
            <div className="flex rounded-lg border border-line p-0.5" role="radiogroup">
              {([['', 'set.av.all'], ['female', 'set.av.women'], ['male', 'set.av.men']] as const).map(([g, k]) => (
                <button key={g} type="button" role="radio" aria-checked={gender === g} onClick={() => setGender(g)}
                  className={cx('rounded-md px-3 py-1.5 text-[13px] font-semibold', gender === g ? 'bg-nav text-white' : 'text-ink hover:bg-surface-2')}>{t(k)}</button>
              ))}
            </div>
            <label className="relative min-w-0 flex-1">
              <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
              <input value={typed} onChange={(e) => { setTyped(e.target.value); setPerson(null); setShown(48); }} placeholder={t('set.av.searchTags')} aria-label={t('set.av.searchTags')}
                className="h-10 w-full rounded-lg border-[1.5px] border-line bg-surface pl-9 pr-3 text-[14px] text-ink focus:border-brand focus:outline-none" />
            </label>
            <label className="flex items-center gap-2 text-[13px] font-medium text-ink">
              <input type="checkbox" checked={standardOnly} onChange={(e) => setStandardOnly(e.target.checked)} className="size-4 accent-[var(--color-brand)]" />
              {t('set.av.standardOnly')}
            </label>
          </div>
          {q.data.complete === false && <p className="text-[13px] text-muted" role="status">{t('set.av.loadingAll')}</p>}
          <section>
            <h3 className="mb-2 flex items-center gap-2 text-[14px] font-bold text-ink">
              {t('set.av.step1')}
              {open1 && <button type="button" onClick={() => setPerson(null)} className="text-[13px] font-semibold text-brand hover:underline">← {t('set.av.backToAll')}</button>}
            </h3>
            {open1 ? (
              <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                {open1.looks.map((x) => (
                  <li key={x.id}>
                    <button type="button" onClick={() => pickLook(x)} aria-pressed={avatar === x.id}
                      className={cx('relative w-full overflow-hidden rounded-xl border-2 text-left transition', avatar === x.id ? 'border-brand' : 'border-transparent hover:border-brand/40')}>
                      {x.image ? <img src={x.image} alt="" loading="lazy" className="aspect-square w-full bg-surface-2 object-cover object-top" /> : <span className="flex aspect-square w-full items-center justify-center bg-surface-2"><UserRound className="size-8 text-muted" /></span>}
                      <span className="block truncate px-2 pt-1.5 text-[12px] font-semibold text-ink">{x.name}</span>
                      <span className="flex h-5 flex-wrap gap-1 px-2 pb-1.5 text-[10px] font-semibold">
                        {x.own && <span className="rounded bg-brand-soft px-1.5 text-brand">{t('set.av.yours')}</span>}
                        {x.engines && x.engines.length > 0 && !x.engines.includes('avatar_iii') && <span className="rounded bg-surface-2 px-1.5 text-muted">{t('set.av.lifeOnly')}</span>}
                      </span>
                      {avatar === x.id && <span className="absolute right-1.5 top-1.5 flex size-6 items-center justify-center rounded-full bg-brand text-white"><Check className="size-4" /></span>}
                    </button>
                  </li>
                ))}
              </ul>
            ) : people.length === 0 ? (
              <div className="grid justify-items-start gap-2 text-[13px] text-muted">
                <p>{q.data.complete === false ? t('set.av.stillLoading') : t('set.av.noMatch')}</p>
                {hidden > 0 && <Button variant="secondary" size="sm" onClick={() => setStandardOnly(false)}>{t('set.av.showHidden', { n: hidden })}</Button>}
              </div>
            ) : (
              <>
                <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                  {people.slice(0, shown).map((g) => {
                    const first = g.looks[0]!;
                    const has = g.looks.some((x) => x.id === avatar);
                    return (
                      <li key={g.key}>
                        <button type="button" onClick={() => { setPerson(g.key); if (g.looks.length === 1) pickLook(first); }}
                          className={cx('relative w-full overflow-hidden rounded-xl border-2 text-left transition', has ? 'border-brand' : 'border-transparent hover:border-brand/40')}>
                          {first.image ? <img src={first.image} alt="" loading="lazy" decoding="async" className="aspect-square w-full bg-surface-2 object-cover object-top" /> : <span className="flex aspect-square w-full items-center justify-center bg-surface-2"><UserRound className="size-8 text-muted" /></span>}
                          <span className="block truncate px-2 pt-1.5 text-[13px] font-semibold text-ink">{g.name}</span>
                          <span className="flex h-5 gap-1 px-2 pb-1.5 text-[11px] text-muted">
                            {g.own && <span className="rounded bg-brand-soft px-1.5 font-semibold text-brand">{t('set.av.yours')}</span>}
                            {t('set.av.looks', { n: g.looks.length })}
                          </span>
                          {has && <span className="absolute right-1.5 top-1.5 flex size-6 items-center justify-center rounded-full bg-brand text-white"><Check className="size-4" /></span>}
                        </button>
                      </li>
                    );
                  })}
                </ul>
                {people.length > shown && <Button variant="secondary" size="sm" className="mt-3" onClick={() => setShown((n) => n + 48)}>{t('set.av.more', { n: people.length - shown })}</Button>}
              </>
            )}
          </section>
          <section>
            <h3 className="mb-2 text-[14px] font-bold text-ink">{t('set.av.step2')}</h3>
            <ul className="grid gap-1.5 sm:grid-cols-2">
              {voices.map((v) => (
                <li key={v.id} className={cx('flex items-center gap-2 rounded-xl border-[1.5px] p-2', voice === v.id ? 'border-brand bg-brand-soft/40' : 'border-line')}>
                  <button type="button" onClick={() => play(v)} disabled={!v.sample} aria-label={`${t('set.av.play')}: ${v.name}`}
                    className="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-2 text-ink hover:bg-brand-soft disabled:opacity-40">
                    {playing === v.id ? <Pause className="size-4" /> : <Play className="size-4" />}
                  </button>
                  <button type="button" onClick={() => { setVoice(v.id); setVoiceTouched(true); }} aria-pressed={voice === v.id} className="min-w-0 flex-1 text-left">
                    <span className="block truncate text-[13px] font-semibold text-ink">{v.name}{v.own && <span className="ml-1.5 rounded bg-brand-soft px-1.5 text-[10px] text-brand">{t('set.av.yours')}</span>}</span>
                    <span className="block truncate text-[12px] text-muted">{v.id === chosenLook?.voice ? t('set.av.theirVoice') : v.language}</span>
                  </button>
                  {voice === v.id && <Check className="size-4 shrink-0 text-brand" />}
                </li>
              ))}
            </ul>
          </section>
        </div>
      )}
    </Drawer>
  );
}
