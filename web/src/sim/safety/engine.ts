/**
 * U2-4e: the workshop safety and preventive maintenance engine (US 114636, TS-2.3, TS-2.4). From a level and a seed,
 * an IT repair workshop with things on the benches, the floor and the walls: some are hazards, the rest are fine.
 * The learner walks the workshop and taps every hazard, chooses the right action for each (some wrong actions are
 * dangerous and fail a real job), then does a preventive maintenance job in the right order and logs it.
 * Deterministic and pure: the same seed gives the same workshop everywhere.
 */
export interface Choice { id: string; text: string; danger?: boolean }
export interface Item { id: string; where: string; text: string; hazard: boolean; actions?: Choice[]; right?: string }
export interface Procedure { id: string; title: string; steps: { id: string; text: string }[] }
export interface SafetyCase { level: 1 | 2 | 3 | 4; seed: number; workshop: string; items: Item[]; procedure: Procedure; shuffled: string[] }

function rng(seed: number) {
  let a = seed >>> 0;
  return () => {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

const H = (id: string, where: string, text: string, right: string, wrong: [string, boolean][]): Item => ({
  id, where, text, hazard: true, right: 'a',
  actions: [{ id: 'a', text: right }, ...wrong.map(([w, danger], i) => ({ id: String.fromCharCode(98 + i), text: w, ...(danger ? { danger } : {}) }))],
});
export const HAZARDS: Item[] = [
  H('frayed', 'Soldering bench', 'The soldering station\'s power cable is frayed near the plug; copper shows through.', 'Unplug it, tag it "Do not use" and report it for repair', [['Wrap it in insulation tape and carry on', true], ['Use it carefully until the end of the day', true]]),
  H('battery', 'Laptop bench', 'A customer\'s laptop battery is swollen and the case is bulging.', 'Take it out with care and put it in the fire-safe battery bin, away from heat', [['Press the case closed so it fits again', true], ['Throw it in the general rubbish bin', true]]),
  H('liquid', 'PC bench', 'A full cup of tea stands next to an open power supply.', 'Move the drink to the break area, away from the bench', [['Leave it: you will be careful', false], ['Put a lid on the power supply', false]]),
  H('chain', 'Under the PC bench', 'Three multiplugs are plugged into each other to feed six PCs from one wall socket.', 'Unplug the chain and use one approved multiplug per wall socket', [['Leave it while the PCs work', true], ['Add a fourth multiplug for the printer', true]]),
  H('nomat', 'RAM bench', 'A technician is about to handle RAM with no antistatic mat or wrist strap.', 'Stop and put out the antistatic mat and wrist strap first', [['Touch the window to discharge, then carry on', false], ['Work fast so static has no time to build up', false]]),
  H('exit', 'Back door', 'Boxes of new monitors are stacked in front of the fire exit.', 'Move the boxes and keep the exit route clear', [['Put a sign on the boxes saying "fire exit"', false], ['Leave them until the stock is counted on Friday', true]]),
  H('extinguisher', 'Wall by the door', 'The CO2 fire extinguisher\'s service label expired last year.', 'Report it to the safety representative to have it serviced', [['Shake it to check it still works', false], ['Swap it for the water extinguisher in the kitchen', true]]),
  H('ewaste', 'Store room', 'Retired office PCs, drives still inside, are waiting by the general rubbish skip.', 'Wipe or destroy the drives, then hand the PCs to the registered e-waste collector with the paperwork', [['Put them in the skip: they are old anyway', true], ['Sell the drives to a staff member', true]]),
  H('cables', 'Walkway', 'Network cables run across the walkway between the benches.', 'Route them along the wall under a cable cover', [['Tape them flat to the floor for now', false], ['Tell everyone to step over them', false]]),
  H('live', 'PC bench', 'A PC is open on the bench with the side panel off, still switched on and plugged in.', 'Shut it down, switch off at the wall and unplug before working inside', [['Work inside with one hand only', true], ['Switch it off at the front button and carry on', true]]),
  H('toner', 'Printer corner', 'Toner powder has spilled inside and around a laser printer.', 'Let it cool, then clean it with a toner vacuum and a damp cloth', [['Use the ordinary office vacuum cleaner', true], ['Blow it out with compressed air', true]]),
  H('iron', 'Soldering bench', 'The soldering iron is hot and lying on the bench, not in its stand, with nobody there.', 'Put it in its stand and switch the station off', [['Leave it: someone will be back soon', true], ['Cool it with a wet paper towel', false]]),
  H('shelf', 'Storage shelf', 'Heavy UPS units are stored on the top shelf, above head height.', 'Move the heavy items to the bottom shelf, lifting with a colleague', [['Leave them: the shelf is strong', false], ['Climb the shelf to check they are stable', true]]),
];
export const SAFE: Item[] = [
  { id: 'tools', where: 'Tool board', text: 'Screwdrivers and pliers hang on the tool board, each in its marked place.', hazard: false },
  { id: 'firstaid', where: 'Wall by the sink', text: 'The first-aid kit is sealed and its check list was signed this month.', hazard: false },
  { id: 'binlabel', where: 'Store room', text: 'A labelled e-waste bin with a lid, for broken parts only.', hazard: false },
  { id: 'mat', where: 'PC bench', text: 'An antistatic mat is laid out and its earth lead is clipped to the bench earth point.', hazard: false },
  { id: 'ups', where: 'Server corner', text: 'The UPS is plugged straight into its own wall socket.', hazard: false },
  { id: 'msds', where: 'Printer corner', text: 'The toner safety data sheet is filed next to the printer.', hazard: false },
  { id: 'gloves', where: 'Laptop bench', text: 'Nitrile gloves and safety glasses are on the battery shelf.', hazard: false },
  { id: 'lights', where: 'Ceiling', text: 'All the lights over the benches work.', hazard: false },
];
export const PROCEDURES: Procedure[] = [
  { id: 'dust', title: 'Clean the dust out of a desktop PC', steps: [
    { id: 'off', text: 'Shut down Windows, switch off at the wall and unplug' }, { id: 'strap', text: 'Put on the antistatic wrist strap' },
    { id: 'open', text: 'Take off the side panel' }, { id: 'fans', text: 'Hold each fan still so it cannot spin' },
    { id: 'blow', text: 'Blow the dust out with short bursts of compressed air' }, { id: 'check', text: 'Check every cable is firmly seated' },
    { id: 'close', text: 'Close the case and plug it back in' }, { id: 'test', text: 'Start it and check the fans and temperatures' },
  ] },
  { id: 'printer', title: 'Clean a laser printer', steps: [
    { id: 'off', text: 'Switch the printer off and unplug it' }, { id: 'cool', text: 'Wait for the fuser to cool down' },
    { id: 'toner', text: 'Take out the toner cartridge and keep it out of the light' }, { id: 'vac', text: 'Clean the inside with a toner vacuum' },
    { id: 'rollers', text: 'Wipe the paper rollers with a damp lint-free cloth' }, { id: 'back', text: 'Put the cartridge back and close the printer' },
    { id: 'test', text: 'Plug it in and print a test page' },
  ] },
  { id: 'thermal', title: 'Replace a processor\'s thermal paste', steps: [
    { id: 'off', text: 'Switch off at the wall and unplug' }, { id: 'strap', text: 'Put on the antistatic wrist strap' },
    { id: 'cooler', text: 'Unscrew the cooler in a cross pattern and lift it off' }, { id: 'clean', text: 'Clean the old paste off with isopropyl alcohol' },
    { id: 'paste', text: 'Put a pea-sized drop of new paste in the middle' }, { id: 'refit', text: 'Refit the cooler, tightening in a cross pattern' },
    { id: 'fan', text: 'Plug the cooler fan back into CPU_FAN' }, { id: 'test', text: 'Start it and watch the processor temperature' },
  ] },
];

/** Hazards per level: L1 three (of ten items), L2 four, L3 five, L4 six (of twelve). */
export function generate(level: 1 | 2 | 3 | 4, seed: number): SafetyCase {
  const r = rng(seed * 4241 + level * 17);
  const shuffle = <T,>(xs: T[]) => { const a = [...xs]; for (let i = a.length - 1; i > 0; i--) { const j = Math.floor(r() * (i + 1)); [a[i], a[j]] = [a[j]!, a[i]!]; } return a; };
  const nHaz = level + 2;
  const total = level <= 2 ? 10 : 12;
  const hazards = shuffle(HAZARDS).slice(0, nHaz).map((h) => ({ ...h, actions: shuffle(h.actions!) }));
  const safe = shuffle(SAFE).slice(0, total - nHaz);
  const items = shuffle([...hazards, ...safe]);
  const procedure = PROCEDURES[Math.floor(r() * PROCEDURES.length)]!;
  let shuffled = shuffle(procedure.steps.map((s) => s.id));
  if (shuffled.every((id, i) => id === procedure.steps[i]!.id)) shuffled = [...shuffled.slice(1), shuffled[0]!];
  const workshop = ['Ubuntu IT Repairs, Soweto', 'Masakhane Computer Clinic, Durban', 'Kgotso Tech Workshop, Polokwane', 'Thembeka IT Services, Gqeberha', 'Nandi PC Care, Bloemfontein'][Math.floor(r() * 5)]!;
  return { level, seed, workshop, items, procedure, shuffled };
}

export interface SafetyState { tagged: string[]; wrongTags: string[]; actions: Record<string, string>; harm: string[]; order: string[] }
export const startState = (): SafetyState => ({ tagged: [], wrongTags: [], actions: {}, harm: [], order: [] });

export const hazardsOf = (c: SafetyCase) => c.items.filter((i) => i.hazard);
export const allFound = (c: SafetyCase, s: SafetyState) => hazardsOf(c).every((h) => s.tagged.includes(h.id));
export const allMade = (c: SafetyCase, s: SafetyState) => hazardsOf(c).every((h) => s.actions[h.id] === h.right);
export const ordered = (c: SafetyCase, s: SafetyState) => s.order.length === c.procedure.steps.length;

/** Tap an item: a hazard is tagged; a safe item is a wrong tag. */
export function tag(c: SafetyCase, s: SafetyState, id: string): { ok: boolean; state: SafetyState } {
  const item = c.items.find((i) => i.id === id);
  if (!item || s.tagged.includes(id)) return { ok: true, state: s };
  return item.hazard ? { ok: true, state: { ...s, tagged: [...s.tagged, id] } } : { ok: false, state: { ...s, wrongTags: [...s.wrongTags, id] } };
}

/** Choose what to do about a hazard. A dangerous choice is recorded as harm. */
export function choose(c: SafetyCase, s: SafetyState, hazard: string, action: string): { ok: boolean; danger: boolean; state: SafetyState } {
  const h = c.items.find((i) => i.id === hazard && i.hazard);
  const a = h?.actions?.find((x) => x.id === action);
  if (!h || !a) return { ok: false, danger: false, state: s };
  if (a.id === h.right) return { ok: true, danger: false, state: { ...s, actions: { ...s.actions, [hazard]: action } } };
  return { ok: false, danger: !!a.danger, state: a.danger ? { ...s, harm: [...s.harm, `${hazard}:${a.text}`] } : s };
}

/** Tap the next maintenance step: right only if it is the next one in the procedure. */
export function next(c: SafetyCase, s: SafetyState, step: string): { ok: boolean; state: SafetyState } {
  const want = c.procedure.steps[s.order.length]?.id;
  return step === want ? { ok: true, state: { ...s, order: [...s.order, step] } } : { ok: false, state: s };
}
