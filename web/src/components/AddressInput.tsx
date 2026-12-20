import { useEffect, useId, useRef, useState } from 'react';
import { MapPin } from 'lucide-react';
import { Field } from './ui';
import { api } from '../lib/api';

export type AddressPick = { label: string; line1: string; line2: string | null; city: string | null; province: string | null; postal_code: string | null; lat?: number | null; lng?: number | null };

/**
 * A street-address box that suggests South African addresses while typing (OpenStreetMap or the provider HQ set),
 * and fills the rest of the address on a pick. Typing it by hand always works: suggestions are only a help.
 */
export function AddressInput({ label, value, onChange, onPick, lookup, hint }: {
  label: string; value: string; onChange: (v: string) => void; onPick: (a: AddressPick) => void; lookup: boolean; hint?: string;
}) {
  const [items, setItems] = useState<AddressPick[]>([]);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);
  const typed = useRef(false);
  const listId = useId();

  useEffect(() => {
    if (!lookup || !typed.current || value.trim().length < 3) { setItems([]); return; }
    const ctl = new AbortController();
    const timer = setTimeout(() => {
      api<{ data: AddressPick[] }>(`/signup/address?q=${encodeURIComponent(value.trim())}`, { signal: ctl.signal })
        .then((r) => { setItems(r.data); setOpen(r.data.length > 0); setActive(-1); })
        .catch(() => setItems([])); // no suggestions: the person types the address
    }, 350);
    return () => { clearTimeout(timer); ctl.abort(); };
  }, [value, lookup]);

  const pick = (a: AddressPick) => { typed.current = false; onPick(a); setOpen(false); setItems([]); };
  return (
    <div className="relative">
      <Field label={label} hint={hint} autoComplete="street-address" value={value} role="combobox" aria-expanded={open} aria-controls={listId} aria-autocomplete="list"
        aria-activedescendant={active >= 0 ? `${listId}-${active}` : undefined}
        onChange={(e) => { typed.current = true; onChange(e.target.value); }}
        onBlur={() => setTimeout(() => setOpen(false), 150)}
        onKeyDown={(e) => {
          if (!open || items.length === 0) return;
          if (e.key === 'ArrowDown') { e.preventDefault(); setActive((a) => Math.min(items.length - 1, a + 1)); }
          if (e.key === 'ArrowUp') { e.preventDefault(); setActive((a) => Math.max(0, a - 1)); }
          if (e.key === 'Enter' && active >= 0) { e.preventDefault(); pick(items[active]!); }
          if (e.key === 'Escape') setOpen(false);
        }} />
      {open && items.length > 0 && (
        <ul id={listId} role="listbox" className="absolute z-20 mt-1 w-full overflow-hidden rounded-xl border border-line bg-surface py-1 shadow-lg">
          {items.map((a, i) => (
            <li key={a.label} id={`${listId}-${i}`} role="option" aria-selected={i === active}
              onMouseDown={(e) => { e.preventDefault(); pick(a); }}
              className={`flex cursor-pointer items-start gap-2 px-3 py-2 text-[13px] ${i === active ? 'bg-surface-2' : 'hover:bg-surface-2'}`}>
              <MapPin className="mt-0.5 size-4 shrink-0 text-muted" aria-hidden /><span className="text-ink">{a.label}</span>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
