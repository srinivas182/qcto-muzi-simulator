/** Shared project fixture (U7-2a projects board; U7-4b stipends). */
const ev = (key: string, counted: boolean, done: boolean, count?: number, of?: number) => ({ key, counted, done, count, of });
export const project = {
  id: 'p1', name: 'MICT Technical Support 2027', funding_seta: 'MICT SETA', contract_number: 'MICT-LP-041', type: 'learnership', status: 'active', programme_ids: ['x'],
  programmes: [{ id: 'x', title: 'Technical Support', code: 'technical-support' }], starts_on: '2027-02-01', ends_on: '2028-01-31', intake_target: 25, enrolled: 9, allowance: 4500, mentor_ratio: 5,
  centres: [{ id: 'c1', name: 'Soweto', classes: 1, enrolled: 7 }, { id: 'c2', name: 'Durban', classes: 1, enrolled: 2 }], classes: [],
  sla: [{ key: 'registration', label: 'Learner registration with the SETA', due_on: '2027-03-03', done_on: null }],
  next_sla: { key: 'registration', label: 'Learner registration with the SETA', due_on: '2027-03-03', done_on: null },
  tranches: [{ id: 't1', position: 0, name: 'Tranche 1', percent: null, amount: null, due_on: '2027-03-01', status: 'open', claimed_on: null, paid_on: null,
    evidence: [ev('agreements', true, false, 3, 9), ev('registers', false, false)], ready: false }],
  next_tranche: null, flags: [{ key: 'mentor_ratio', label: 'Lerato Dube', count: 7 }, { key: 'intake_short', count: 16 }],
  available_classes: [{ id: 'k1', name: 'TS March', centre: 'Soweto', in_project: false }],
};
