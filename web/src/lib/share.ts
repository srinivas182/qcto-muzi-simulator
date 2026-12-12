/** Shares a badge: the phone's share sheet, else WhatsApp. */
export async function shareBadge(text: string, url: string | null) {
  const full = url ? `${text} ${url}` : text;
  try {
    if (navigator.share) { await navigator.share({ text: full }); return; }
  } catch { /* the learner closed the share sheet */ }
  window.open(`https://wa.me/?text=${encodeURIComponent(full)}`, '_blank', 'noopener');
}
