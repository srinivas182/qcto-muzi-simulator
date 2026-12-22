/** The desktop simulator's own words (Sprint 6.2, 11): each is the locale key `sim.desk.<word>`. */
export const DESK_WORDS = [
  'apps', 'enter', 'sent', 'command', 'cellHelp',
  'run', 'submit', 'reset', 'passing', 'timedOut', 'hidden', 'expected', 'got', 'output', 'keys',
  'mapHelp', 'height', 'remove', 'clear', 'submitPlan', 'battery', 'wind', 'home',
  'rule.targets', 'rule.nofly', 'rule.people', 'rule.vlos', 'rule.height', 'rule.battery',
  // SL-1: the terminal says what to type instead of only "not recognised".
  'didYouMean', 'notCommand',
] as const;
export type DeskWord = (typeof DESK_WORDS)[number];
export type DeskText = Record<DeskWord, string>;

/** Build the desk's words with any translate function. */
export const deskText = (t: (key: `sim.desk.${DeskWord}`) => string): DeskText =>
  Object.fromEntries(DESK_WORDS.map((w) => [w, t(`sim.desk.${w}`)])) as DeskText;
