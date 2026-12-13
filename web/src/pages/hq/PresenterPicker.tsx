import { useDeferredValue, useMemo, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Pause, Play, RefreshCw, Search, UserRound } from 'lucide-react';
import { Button, Drawer, Skeleton, cx, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

export type Who = 'thandi' | 'sipho';

/** Edit distance with swaps (Damerau-Levenshtein, optimal string alignment). */
function distance(a: string, b: string): number {
  const d = Array.from({ length: a.length + 1 }, (_, i) => [i, ...Array<number>(b.length).fill(0)]);
  for (let j = 1; j <= b.length; j++) d[0]![j] = j;
  for (let i = 1; i <= a.length; i++) {
    for (let j = 1; j <= b.length; j++) {
      const cost = a[i - 1] === b[j - 1] ? 0 : 1;
      d[i]![j] = Math.min(d[i - 1]![j]! + 1, d[i]![j - 1]! + 1, d[i - 1]![j - 1]! + cost);
      if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) d[i]![j] = Math.min(d[i]![j]!, d[i - 2]![j - 2]! + 1);
    }
  }
  return d[a.length]![b.length]!;
}

/**
 * P5: how well a search matches a presenter's name and tags: 0 = contains it, 1 = close spelling ("jyle" finds
 * "Jeyla"), -1 = no match. Names are often unfamiliar, so one slip in 3 letters and two from 4 letters are allowed.
 */
export function matchScore(text: string, search: string): number {
  if (!search) return 0;
  if (text.includes(search)) return 0;
  const allowed = search.length >= 4 ? 2 : search.length === 3 ? 1 : 0;
  if (!allowed) return -1;
  for (const word of text.split(/[^a-z0-9]+/)) {
    if (word.length < 2) continue;
    for (const n of [search.length - 1, search.length, search.length + 1]) {
      if (n > 0 && distance(search, word.slice(0, n)) <= allowed) return 1;
    }
  }
  return -1;
}
type AvatarItem = { id: string; name: string; gender: string; image: string | null; video: string | null; engines?: string[]; own?: boolean; group?: string | null; group_name?: string | null; tags?: string[]; voice?: string | null };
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
  const qc = useQueryClient();
  const toast = useToast();
  // P6: a presenter just made in HeyGen (a photo or text-made avatar, a trainer's copy) shows at once.
  const refresh = useMutation({
    mutationFn: async () => (await api<{ data: Catalogue }>('/platform/settings/avatar/catalogue/refresh', { method: 'POST' })).data,
    onSuccess: (data) => { qc.setQueryData(['heygen-catalogue'], data); setPerson(null); toast(t('set.av.refreshed', { n: data.avatars.filter((x) => x.own).length })); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const [cur] = useState(() => (current ?? '').split('|'));
  const [avatar, setAvatar] = useState<string>(cur[0] ?? '');
  const [voice, setVoice] = useState<string>(cur[1] ?? '');
  const [voiceTouched, setVoiceTouched] = useState(!!cur[1]);
  const [gender, setGender] = useState<'' | 'female' | 'male'>(startGender);
  const [typed, setTyped] = useState('');
  const search = useDeferredValue(typed.trim().toLowerCase());
  const [standardOnly, setStandardOnly] = useState(true);
  const [mine, setMine] = useState(false);
  const [voiceTyped, setVoiceTyped] = useState('');
  const voiceSearch = useDeferredValue(voiceTyped.trim().toLowerCase());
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
      if (mine && !x.own) continue;
      if (!ok(x)) continue;
      if (standardOnly && !standard(x)) {
        if (search && matchScore(`${x.name} ${(x.tags ?? []).join(' ')}`.toLowerCase(), search) >= 0) hidden++;
        continue;
      }
      const key = x.group ?? x.name.split(' ')[0] ?? x.id;
      // An own photo avatar is named after the person (its group), not its first look's outfit ("Professional in the lab").
      const g = map.get(key) ?? { key, name: x.group_name ?? x.name.split(' ')[0] ?? x.name, own: !!x.own, looks: [], text: '' };
      g.looks.push(x);
      g.text += ` ${x.group_name ?? ''} ${x.name} ${(x.tags ?? []).join(' ')}`.toLowerCase();
      map.set(key, g);
    }
    const scored = [...map.values()].map((g) => ({ g, score: matchScore(g.text, search) })).filter((x) => x.score >= 0);
    // Exact matches before close spellings; your own copies first within each.
    scored.sort((a, b) => a.score - b.score || Number(b.g.own) - Number(a.g.own));
    return { people: scored.map((x) => x.g), hidden };
  }, [q.data, gender, standardOnly, search, mine]);
  const open1 = person ? people.find((g) => g.key === person) ?? null : null;
  const chosenLook = q.data?.avatars.find((x) => x.id === avatar);
  // A voice copy may have no gender set: it stays in the list. The chosen presenter's own voice comes first.
  const voices = useMemo(() => {
    // 13 Dec: search voices by name or language/accent ("South Africa", "ZA"), close spellings too; best matches first.
    const scored = (q.data?.voices ?? []).filter((x) => !gender || !x.gender || x.gender === gender)
      .map((x) => ({ x, score: matchScore(`${x.name} ${x.language}`.toLowerCase(), voiceSearch) })).filter((r) => r.score >= 0);
    // Close spellings only when nothing matches exactly ("south" must not bring "Smooth" when it finds South Africa).
    const exact = scored.filter((r) => r.score === 0);
    const list = (voiceSearch && exact.length > 0 ? exact : scored).sort((a, b) => (voiceSearch ? a.score - b.score : 0)).map((r) => r.x);
    const own = chosenLook?.voice;
    return own ? [...list.filter((x) => x.id === own), ...list.filter((x) => x.id !== own)] : list;
  }, [q.data, gender, chosenLook, voiceSearch]);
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
            {/* Only this account's own presenters: shows at a glance what the HeyGen key can reach. */}
            <button type="button" aria-pressed={mine} onClick={() => { setMine(!mine); setPerson(null); }}
              className={cx('rounded-lg border px-3 py-1.5 text-[13px] font-semibold', mine ? 'border-nav bg-nav text-white' : 'border-line text-ink hover:bg-surface-2')}>
              {t('set.av.mine', { n: (q.data?.avatars ?? []).filter((x) => x.own).length })}
            </button>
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
              <Button type="button" size="sm" variant="secondary" className="ml-auto" icon={<RefreshCw className="size-3.5" />} loading={refresh.isPending} onClick={() => refresh.mutate()}>{t('set.av.refresh')}</Button>
            </h3>
            {!q.data.avatars.some((x) => x.own) && <p className="mb-2 text-[12px] text-muted">{t('set.av.refreshHint')}</p>}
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
            <label className="relative mb-2 block">
              <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
              <input value={voiceTyped} onChange={(e) => setVoiceTyped(e.target.value)} placeholder={t('set.av.searchVoices')} aria-label={t('set.av.searchVoices')}
                className="h-10 w-full rounded-lg border-[1.5px] border-line bg-surface pl-9 pr-3 text-[14px] text-ink focus:border-brand focus:outline-none" />
            </label>
            {voices.length === 0 && <p className="text-[13px] text-muted">{t('set.av.noVoices')}</p>}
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
