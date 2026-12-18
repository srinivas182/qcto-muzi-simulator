/** U7-2a: a SETA project (contract) as the API returns it. */
export type Flag = { key: 'sla_late' | 'sla_soon' | 'intake_short' | 'mentor_ratio' | 'tranche_evidence' | 'mentor_overdue'; label?: string; date?: string; count?: number };
export type Evidence = { key: string; counted: boolean; done: boolean; count?: number; of?: number };
export type Tranche = { id: string; position: number; name: string; percent: number | null; amount: number | null; due_on: string | null; status: 'open' | 'claimed' | 'paid'; claimed_on: string | null; paid_on: string | null; pack_downloaded_at?: string | null; evidence: Evidence[]; ready: boolean };
export type Sla = { key: string; label: string; due_on: string; done_on: string | null };
export type Project = {
  id: string; name: string; funding_seta: string; contract_number: string | null; type: 'learnership' | 'skills_programme' | 'internship'; status: 'active' | 'closed';
  programme_ids: string[]; programmes: { id: string; title: string; code: string }[]; starts_on: string; ends_on: string; intake_target: number; enrolled: number; allowance: number | null; mentor_ratio: number;
  centres: { id: string; name: string; classes: number; enrolled: number }[]; classes: { id: string; name: string; centre: string }[];
  sla: Sla[]; next_sla: Sla | null; tranches: Tranche[]; next_tranche: Tranche | null; flags: Flag[];
  available_classes?: { id: string; name: string; centre: string; in_project: boolean }[];
};
export type Options = { types: Project['type'][]; evidence: string[]; counted: string[]; programmes: { id: string; title: string; code: string }[]; centres: { id: string; name: string }[] };
export type Board = { projects: Project[]; can_manage: boolean; options: Options };
