/**
 * CS-2: the "All centres / one centre" picker. The choice is per browser (a light convenience) and is sent as the
 * X-Centre header; the server only narrows lists with it, within the centres the person works in.
 */
const KEY = 'sw.centre';

export function chosenCentre(): string | null {
  try {
    return window.localStorage.getItem(KEY);
  } catch {
    return null;
  }
}

export function chooseCentre(id: string | null): void {
  try {
    if (id) window.localStorage.setItem(KEY, id);
    else window.localStorage.removeItem(KEY);
  } catch {
    /* storage can be unavailable (private mode): the choice then lasts until reload */
  }
}

/** Adds the header when a centre is picked. */
export function centreHeader(headers: Record<string, string>): void {
  const id = chosenCentre();
  if (id) headers['X-Centre'] = id;
}
