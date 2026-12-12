# Sprint P1: a quieter side menu

**Why**: the menu showed the browser's grey scrollbar with arrows on HQ, provider and staff screens (Srini, 12 Dec 2026).

**What market leaders do**: Linear, Notion and Stripe hide the menu scrollbar until you hover, fade the edge where
there is more, and let groups fold. **Weakness**: folded groups are often forgotten and the current page disappears.

**What we built**
- A thin scrollbar in the menu's own colours that shows only on hover or keyboard focus, with soft top and bottom
  edges when there is more to scroll.
- Groups fold with one click, remembered on this device. The group with the current page always stays open, and the
  current page is still scrolled into view.

**Checks**: web 222 tests, lint, build.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Grey browser scrollbar in a dark menu | Quiet scrollbar and edge fades | This sprint |
| Long menus for HQ | Foldable groups, current group always open | This sprint |
| Finding pages without scrolling | Ctrl+K quick search already covers it; the J3 "Ask" assistant will add "take me to…" | J3a |
