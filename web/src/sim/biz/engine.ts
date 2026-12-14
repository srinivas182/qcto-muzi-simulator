/**
 * P4-2: the township business engine. From a seed it makes a small business case (a car wash in Tembisa, a
 * spaza in Soshanguve, a hair salon in Umlazi …): the price, the cost of each sale, the monthly fixed costs, the
 * start-up items and the expected sales. It works out the answers: fixed costs, contribution per sale, the
 * break-even point, the worst-case profit, the capital needed, and whether the business is viable. Deterministic
 * (seeded), so stored cases are proven in CI and fresh practice needs no AI. Pure, so it is unit-tested directly.
 */
export interface BizCost { item: string; amount: number }
export interface BizCase {
  seed: number;
  owner: string; business: string; place: string; unit: string;
  price: number; variable: number; expected: number;
  fixed: BizCost[]; startup: BizCost[];
  answers: BizAnswers;
}
export interface BizAnswers { fixed: string; contribution: string; breakeven: string; worst: string; capital: string; decision: string }

/** The decision choices, in this order on every screen. */
export const DECISIONS = [
  'Viable: start the business',
  'Viable only if the price goes up or costs come down',
  'Not viable: rethink the idea',
] as const;

/** Worst case: sales are 70% of what the owner expects (expected sales are whole tens, so this is exact). */
export const worstSales = (expected: number) => Math.floor((expected * 7) / 10);

const KINDS = [
  { business: 'car wash', unit: 'car washed', price: [60, 120], variable: [12, 25], expected: [350, 700], fixed: ['Rent for the yard', 'Water and electricity', 'Wages for two washers'], startup: ['Pressure washer', 'Vacuum cleaner', 'Gazebo and signs', 'First stock of soap and wax'] },
  { business: 'spaza shop', unit: 'basket sold', price: [45, 90], variable: [30, 60], expected: [900, 1800], fixed: ['Rent for the container', 'Electricity', 'Wages for one assistant'], startup: ['Fridge', 'Shelves and counter', 'First stock', 'Card machine'] },
  { business: 'hair salon', unit: 'hairstyle', price: [120, 350], variable: [25, 70], expected: [120, 260], fixed: ['Rent for the salon', 'Electricity', 'Wages for one stylist'], startup: ['Two salon chairs', 'Dryers and tools', 'Mirrors and lights', 'First products'] },
  { business: 'food stall', unit: 'meal sold', price: [35, 70], variable: [15, 35], expected: [700, 1400], fixed: ['Trading permit and stand', 'Gas', 'Wages for a helper'], startup: ['Gas stove and pots', 'Cooler boxes', 'Gazebo and table', 'First ingredients'] },
  { business: 'phone repair stand', unit: 'repair', price: [150, 450], variable: [60, 180], expected: [90, 200], fixed: ['Rent for the stand', 'Electricity and data', 'Wages for an apprentice'], startup: ['Repair tool kit', 'Soldering station', 'Display case', 'First spare parts'] },
] as const;
const PLACES = ['Tembisa', 'Soshanguve', 'Umlazi', 'Khayelitsha', 'Mamelodi', 'Mdantsane', 'Seshego', 'Galeshewe', 'KwaMashu', 'Alexandra'];
const OWNERS = ['Mpho', 'Zodwa', 'Themba', 'Nomvula', 'Kabelo', 'Ayanda', 'Lindiwe', 'Sizwe', 'Precious', 'Jabulani'];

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

/** Whole rands with spaces, the South African way: 12 500. Answers are compared as plain digits. */
export const rands = (n: number) => `${n < 0 ? '-' : ''}R${String(Math.abs(Math.round(n))).replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}`;
/** What a learner typed, as plain digits (and a minus sign): "R 12 500" → "12500". */
export const digits = (s: string) => s.replace(/[^\d-]/g, '');

export function generate(seed: number): BizCase {
  const r = rng(seed * 2654435761 + 97);
  const int = (lo: number, hi: number) => lo + Math.floor(r() * (hi - lo + 1));
  const round = (n: number, to: number) => Math.round(n / to) * to;
  const k = KINDS[Math.floor(r() * KINDS.length)]!;
  const price = round(int(k.price[0], k.price[1]), 5);
  const variable = round(int(k.variable[0], Math.min(k.variable[1], price - 5)), 1);
  const expected = round(int(k.expected[0], k.expected[1]), 10);
  // Fixed costs scaled so some cases are comfortable, some tight and some not viable.
  const contribution = price - variable;
  const target = contribution * expected * (0.45 + r() * 0.75);
  const shares = [0.4 + r() * 0.15, 0.1 + r() * 0.1];
  const fixedAmounts = [round(target * shares[0]!, 50), round(target * shares[1]!, 50)];
  fixedAmounts.push(round(target - fixedAmounts[0]! - fixedAmounts[1]!, 50));
  const fixed = k.fixed.map((item, i) => ({ item, amount: Math.max(200, fixedAmounts[i]!) }));
  const startup = k.startup.map((item) => ({ item, amount: round(int(1500, 18000), 100) }));
  const totalFixed = fixed.reduce((s, x) => s + x.amount, 0);
  const breakeven = Math.ceil(totalFixed / contribution);
  const worst = contribution * worstSales(expected) - totalFixed;
  const capital = startup.reduce((s, x) => s + x.amount, 0);
  // Viable when the worst case still makes a profit; viable with changes when the expected sales do.
  const decision = worst >= 0 ? DECISIONS[0] : contribution * expected - totalFixed >= 0 ? DECISIONS[1] : DECISIONS[2];
  return {
    seed, owner: OWNERS[int(0, OWNERS.length - 1)]!, business: k.business, place: PLACES[int(0, PLACES.length - 1)]!, unit: k.unit,
    price, variable, expected, fixed, startup,
    answers: { fixed: String(totalFixed), contribution: String(contribution), breakeven: String(breakeven), worst: String(worst), capital: String(capital), decision },
  };
}
