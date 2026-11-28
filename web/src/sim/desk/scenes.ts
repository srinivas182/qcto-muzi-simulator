import type { DeskScene } from './kit';

/** Office desktop: End User Computing (mail, a sales sheet, sharing a file). */
const office: DeskScene = { id: 'office-desk', apps: [
  { id: 'mail', title: 'Mail', icon: 'mail', blocks: [
    { kind: 'list', title: 'Inbox', head: ['From', 'Subject'], rows: [
      { id: 'mail-boss', cells: ['Lerato Mokoena (Manager)', 'Please total the sales for Q3 by 3 pm'], when: [{ o: 'mail-boss', is: 'read', badge: 'Read', tone: 'neutral' }, { o: 'mail-boss', is: 'replied', badge: 'Replied', tone: 'good' }] },
      { id: 'mail-phish', cells: ['IT Support <it-help@rnail-secure.co>', 'URGENT: your mailbox is full, sign in here'], badge: 'External', tone: 'warn', when: [{ o: 'mail-phish', is: 'reported', badge: 'Reported', tone: 'good' }, { o: 'mail-phish', is: 'clicked', badge: 'Opened link', tone: 'bad' }] },
      { id: 'mail-invoice', cells: ['Accounts', 'Invoice INV-2207 for October'], when: [{ o: 'mail-invoice', is: 'read', badge: 'Read', tone: 'neutral' }] },
    ] },
    { kind: 'buttons', items: [{ id: 'mail-reply', label: 'Reply' }, { id: 'mail-report', label: 'Report phishing', tone: 'warn' }] },
    { kind: 'field', id: 'mail-body', label: 'Reply', placeholder: 'Write your reply…', multiline: true, hidden: true, when: [{ o: 'mail-reply', is: 'open', hidden: false }] },
  ] },
  { id: 'sheet', title: 'Sales Q3.xlsx', icon: 'sheet', blocks: [
    { kind: 'grid', cols: ['A', 'B'], rows: [
      ['Month', 'Sales (R)'], ['July', '41250'], ['August', '38900'], ['September', '45120'], ['Returns', '-1270'], ['Total', { id: 'cell-b6' }],
    ] },
    { kind: 'buttons', items: [{ id: 'sheet-save', label: 'Save', when: [{ o: 'sheet-save', is: 'saved', badge: 'Saved', tone: 'good' }] }] },
  ] },
  { id: 'files', title: 'Files', icon: 'folder', blocks: [
    { kind: 'detail', title: 'Sales Q3.xlsx', lines: ['Contains customer names and amounts.', 'Who should be able to open it?'] },
    { kind: 'buttons', items: [{ id: 'share-internal', label: 'Share with colleagues only', when: [{ o: 'share-internal', is: 'done', badge: 'Shared inside the company', tone: 'good' }] }, { id: 'share-public', label: 'Anyone with the link', tone: 'warn' }] },
  ] },
] };

/** Service desk: Technical Support and Systems Support. */
const helpdesk: DeskScene = { id: 'helpdesk-desk', apps: [
  { id: 'tickets', title: 'Tickets', icon: 'ticket', blocks: [
    { kind: 'list', title: 'My queue', head: ['#', 'Issue', 'Reported by'], rows: [
      { id: 'ticket-101', cells: ['101', 'Cannot print to the 2nd floor printer', 'Sipho (Finance)'], when: [{ o: 'ticket-101', is: 'open', badge: 'In progress', tone: 'info' }, { o: 'ticket-101', is: 'resolved', badge: 'Resolved', tone: 'good' }] },
      { id: 'ticket-102', cells: ['102', 'Durban branch: VPN down, 14 staff cannot work', 'Branch manager'], when: [{ o: 'ticket-102', is: 'high', badge: 'High', tone: 'bad' }, { o: 'ticket-102', is: 'low', badge: 'Low', tone: 'neutral' }, { o: 'ticket-102', is: 'escalated', badge: 'Escalated', tone: 'info' }] },
    ] },
    { kind: 'buttons', items: [{ id: 'prio-high', label: 'Priority: high' }, { id: 'prio-low', label: 'Priority: low' }, { id: 'ticket-escalate', label: 'Escalate to network team' }, { id: 'ticket-resolve', label: 'Resolve' }] },
    { kind: 'field', id: 'ticket-note', label: 'Work note', placeholder: 'What you checked and what you did…', multiline: true },
  ] },
  { id: 'cmd', title: 'Command prompt', icon: 'terminal', blocks: [
    { kind: 'console', id: 'term', banner: 'Workstation FIN-PC-07 (remote session)', prompt: 'C:\\>', commands: {
      ipconfig: 'IPv4 Address . . . : 169.254.12.40\nSubnet Mask . . . . : 255.255.0.0\nDefault Gateway . . :',
      'ipconfig /release': 'Releasing address…',
      'ipconfig /renew': 'IPv4 Address . . . : 10.20.4.57\nSubnet Mask . . . . : 255.255.255.0\nDefault Gateway . . : 10.20.4.1',
      'ping 10.20.4.1': 'Reply from 10.20.4.1: bytes=32 time=1ms TTL=64\nReply from 10.20.4.1: bytes=32 time=1ms TTL=64',
      'ping 10.20.9.15': 'Reply from 10.20.9.15 (PRN-2F): bytes=32 time=2ms TTL=63',
    } },
  ] },
  { id: 'dir', title: 'Directory', icon: 'user', blocks: [
    { kind: 'detail', title: 'Sipho Dlamini (Finance)', lines: ['Account: sdlamini', 'Status: locked after 5 failed sign-ins', 'Identity check: confirm employee number before any change'], when: [{ o: 'user-unlock', is: 'unlocked', text: 'Status: active' }] },
    { kind: 'buttons', items: [{ id: 'user-unlock', label: 'Unlock account', when: [{ o: 'user-unlock', is: 'unlocked', badge: 'Unlocked', tone: 'good' }] }, { id: 'user-reset', label: 'Reset password' }] },
  ] },
] };

/** Security operations: Cybersecurity Defender. */
const soc: DeskScene = { id: 'soc-desk', apps: [
  { id: 'siem', title: 'Alerts', icon: 'shield', blocks: [
    { kind: 'list', title: 'Open alerts', head: ['Severity', 'Alert', 'Host'], rows: [
      { id: 'alert-malware', cells: ['Critical', '412 files renamed to *.locked in 2 minutes', 'HR-LT-03'], tone: 'bad', badge: 'New', when: [{ o: 'alert-malware', is: 'contained', badge: 'Contained', tone: 'good' }, { o: 'alert-malware', is: 'escalated', badge: 'Escalated', tone: 'info' }] },
      { id: 'alert-bruteforce', cells: ['High', '1 280 failed sign-ins for 37 users from 196.12.40.8', 'VPN gateway'], tone: 'warn', badge: 'New', when: [{ o: 'alert-bruteforce', is: 'blocked', badge: 'Source blocked', tone: 'good' }] },
      { id: 'alert-fp', cells: ['Low', 'backup.exe wrote 2 GB to \\\\NAS01 at 01:00', 'FS-01'], badge: 'New', when: [{ o: 'alert-fp', is: 'closed', badge: 'Closed (false positive)', tone: 'neutral' }] },
    ] },
    { kind: 'buttons', items: [{ id: 'host-isolate', label: 'Isolate host', tone: 'bad' }, { id: 'ip-block', label: 'Block source IP', tone: 'warn' }, { id: 'alert-close', label: 'Close as false positive' }, { id: 'alert-escalate', label: 'Escalate to incident response' }] },
    { kind: 'field', id: 'incident-note', label: 'Incident note', placeholder: 'What happened, what you did, when…', multiline: true },
  ] },
  { id: 'console', title: 'Investigation', icon: 'terminal', blocks: [
    { kind: 'console', id: 'term', banner: 'SOC analyst console (read-only queries)', prompt: 'soc$', commands: {
      'whois 196.12.40.8': 'netname: UNKNOWN-HOSTING\ncountry: NL\nabuse: abuse@example-hosting.net',
      'count failed vpn last 1h': '1280 failed sign-ins, 37 accounts, 1 source address (196.12.40.8)',
      'show process HR-LT-03': 'invoice_viewer.exe (unsigned) started from Downloads; child: vssadmin delete shadows',
      'show schedule FS-01': 'Nightly backup job "backup.exe" 01:00, owner: svc-backup (approved change CHG-0912)',
    } },
  ] },
] };

/** Contact centre: Business Process Outsourcing (CRM, knowledge base, wrap-up). */
const agent: DeskScene = { id: 'agent-desk', apps: [
  { id: 'crm', title: 'Customer', icon: 'user', blocks: [
    { kind: 'field', id: 'crm-search', label: 'Find customer (account number)', placeholder: 'e.g. 4300 1122' },
    { kind: 'detail', id: 'crm-record', title: 'Nomvula Khumalo · account 4300 1187', lines: ['Plan: Home Fibre 50 Mbps · R649 a month', 'Last bill: R1 298 (charged twice on 1 Nov)', 'Date of birth on file: 14 March 1988', 'Address on file: 12 Jacaranda St, Pietermaritzburg'], hidden: true, when: [{ o: 'crm-record', is: 'shown', hidden: false }] },
    { kind: 'buttons', items: [
      { id: 'verify-dob', label: 'Date of birth confirmed', when: [{ o: 'verify-dob', is: 'done', badge: 'Verified', tone: 'good' }] },
      { id: 'verify-address', label: 'Address confirmed', when: [{ o: 'verify-address', is: 'done', badge: 'Verified', tone: 'good' }] },
    ] },
  ] },
  { id: 'kb', title: 'Knowledge base', icon: 'book', blocks: [
    { kind: 'buttons', items: [{ id: 'kb-refund', label: 'Duplicate charges and refunds' }] },
    { kind: 'detail', title: 'Duplicate charges', lines: ['1. Verify the customer (2 details).', '2. Check the bill shows the same amount twice.', '3. Log a refund request; refunds reach the account in 5–7 working days.', '4. Over R5 000, or if the customer asks for a manager: escalate.'], hidden: true, when: [{ o: 'kb-refund', is: 'open', hidden: false }] },
  ] },
  { id: 'case', title: 'Case', icon: 'ticket', blocks: [
    { kind: 'buttons', items: [{ id: 'refund-log', label: 'Log refund request', when: [{ o: 'refund-log', is: 'done', badge: 'Logged', tone: 'good' }] }, { id: 'case-escalate', label: 'Escalate to team leader' }] },
    { kind: 'field', id: 'wrap-note', label: 'Wrap-up note', placeholder: 'Summary for the next agent…', multiline: true },
    { kind: 'buttons', items: [{ id: 'wrap-billing', label: 'Code: Billing' }, { id: 'wrap-other', label: 'Code: Other' }] },
  ] },
] };

/** Every desktop scene (loaded only with the desktop view). Objects and labels live in @simuwork/core SCENE_INFO. */
export const DESK_SCENES: Record<string, DeskScene> = { 'office-desk': office, 'helpdesk-desk': helpdesk, 'soc-desk': soc, 'agent-desk': agent };
