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
    // C5b: multi-factor sign-in for one user (shown only in the job that needs it, through its start states).
    { kind: 'detail', id: 'mfa-case', title: 'Multi-factor sign-in: Thandeka Mokoena (Sales)', lines: ['Authenticator app: on her old phone (reported lost)', 'HR record phone: 082 555 0187', 'Rule: verify identity and call back before any change'], hidden: true,
      when: [{ o: 'mfa-case', is: ['open', 'verified', 'failed', 'removed', 'sent', 'reported'], hidden: false }, { o: 'mfa-case', is: 'verified', badge: 'Identity confirmed', tone: 'good' }, { o: 'mfa-case', is: 'failed', badge: 'Call-back failed', tone: 'bad' }, { o: 'mfa-case', is: 'removed', badge: 'Old authenticator removed', tone: 'info' }, { o: 'mfa-case', is: 'sent', badge: 'Enrolment link sent', tone: 'good' }, { o: 'mfa-case', is: 'reported', badge: 'Reported to security', tone: 'warn' }] },
    { kind: 'buttons', hidden: true, when: [{ o: 'mfa-case', is: ['open', 'verified', 'failed', 'removed', 'sent', 'reported'], hidden: false }], items: [
      { id: 'mfa-verify', label: 'Call back on the HR record number' },
      { id: 'mfa-remove', label: 'Remove old authenticator' },
      { id: 'mfa-enrol', label: 'Send enrolment link' },
      { id: 'sec-report', label: 'Report to security lead', tone: 'bad' },
    ] },
  ] },
  // C5b: the knowledge base. The articles are there in every job; writing one is the job "Write it up once".
  { id: 'kb', title: 'Knowledge base', icon: 'book', blocks: [
    { kind: 'list', title: 'Articles', head: ['Title', 'For'], rows: [
      { cells: ['Unlock an account after leave', 'IT staff'] },
      { cells: ['Connect to VPN from home', 'Staff'] },
      { id: 'kb-draft', cells: ['Printer: PC gets a 169.254 address and can’t print', 'IT staff'], hidden: true, when: [{ o: 'kb-draft', is: ['draft', 'review'], hidden: false }, { o: 'kb-draft', is: 'draft', badge: 'Draft', tone: 'neutral' }, { o: 'kb-draft', is: 'review', badge: 'Waiting for review', tone: 'info' }] },
    ] },
    { kind: 'buttons', items: [{ id: 'kb-new', label: 'New article' }, { id: 'kb-publish', label: 'Send for review', hidden: true, when: [{ o: 'kb-draft', is: 'draft', hidden: false }] }] },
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

/**
 * Data desk (Sprint C1.6): Data Analytics and Advanced End User Computing. A request in the mail, the raw sales
 * export (a duplicate order, a blank region and customer ID numbers in it), a summary sheet with formula cells,
 * chart choices, and sharing: the summary, or the raw file with personal data.
 */
const analyst: DeskScene = { id: 'analyst-desk', apps: [
  { id: 'mail', title: 'Mail', icon: 'mail', blocks: [
    { kind: 'list', title: 'Inbox', head: ['From', 'Subject'], rows: [
      { id: 'mail-request', cells: ['Thandi Nkosi (Sales Manager)', 'Can you get me sales by region for Monday’s meeting?'], badge: 'New', tone: 'info', when: [{ o: 'mail-request', is: 'read', badge: 'Read', tone: 'neutral' }] },
    ] },
    { kind: 'detail', title: 'Thandi Nkosi', lines: ['Hi, can you get me sales by region for Monday’s meeting? Thanks, Thandi', ''], hidden: true, when: [{ o: 'mail-request', is: 'read', hidden: false }, { o: 'ask-clarify', is: 'sent', text: 'Reply from Thandi: “We’re deciding where to put the two new sales reps. Q1 this year, all four regions.”' }] },
    { kind: 'buttons', items: [{ id: 'ask-clarify', label: 'Ask what the figures are for', when: [{ o: 'ask-clarify', is: 'sent', badge: 'Answered', tone: 'good' }] }] },
  ] },
  { id: 'data', title: 'sales_q1_export.csv', icon: 'folder', blocks: [
    { kind: 'list', title: 'Raw export: 7 rows', head: ['Order', 'Region', 'Amount (R)', 'Customer ID'], rows: [
      { cells: ['10041', 'Gauteng', '12 400', '8501015800087'] },
      { cells: ['10042', 'KwaZulu-Natal', '8 900', '9203124411081'] },
      { id: 'row-dup', cells: ['10042', 'KwaZulu-Natal', '8 900', '9203124411081'], badge: 'Same as above', tone: 'warn', when: [{ o: 'row-dup', is: 'removed', hidden: true }] },
      { cells: ['10043', 'Eastern Cape', '15 300', '7708235132084'] },
      { id: 'row-blank', cells: ['10044', '(blank)', '7 000', '8812120233089'], badge: 'No region', tone: 'warn', when: [{ o: 'row-blank', is: 'flagged', badge: 'Region: Unknown (asked sales admin)', tone: 'info' }, { o: 'row-blank', is: 'deleted', hidden: true }] },
      { cells: ['10045', 'Western Cape', '11 100', '9001015009085'] },
    ] },
    { kind: 'buttons', items: [
      { id: 'btn-dedupe', label: 'Remove exact duplicates', when: [{ o: 'row-dup', is: 'removed', badge: '1 removed', tone: 'good' }] },
      { id: 'btn-flag', label: 'Mark blank region as “Unknown”' },
      { id: 'btn-delete-blank', label: 'Delete rows with blanks', tone: 'warn' },
      { id: 'check-total', label: 'Compare total with Finance’s figure', when: [{ o: 'check-total', is: 'ok', badge: 'Matches R54 700', tone: 'good' }] },
    ] },
  ] },
  { id: 'sheet', title: 'Summary.xlsx', icon: 'sheet', blocks: [
    { kind: 'grid', cols: ['A', 'B', 'C'], rows: [
      ['Region', 'Sales (R)', 'Manager'],
      ['Gauteng', '12400', 'P. Naidoo'], ['KwaZulu-Natal', '8900', 'S. Zulu'], ['Eastern Cape', '15300', 'L. Mbeki'], ['Western Cape', '11100', 'A. Jacobs'], ['Unknown', '7000', '—'],
      ['Total', { id: 'cell-total' }, ''],
      ['Find:', 'Eastern Cape', { id: 'cell-lookup' }],
    ] },
  ] },
  { id: 'chart', title: 'Chart', icon: 'chart', blocks: [
    { kind: 'detail', title: 'Which chart shows “compare sales across regions” best?', lines: ['Pick one.', ''], when: [{ o: 'chart-bar', is: 'chosen', text: 'Bar chart: regions side by side, sorted from highest to lowest, with a title and rand on the axis.' }, { o: 'chart-pie', is: 'chosen', text: 'Pie chart: five slices of similar size, hard to compare.' }, { o: 'chart-line', is: 'chosen', text: 'Line chart: implies a change over time between regions, which is misleading.' }] },
    { kind: 'buttons', items: [{ id: 'chart-bar', label: 'Bar chart' }, { id: 'chart-pie', label: 'Pie chart' }, { id: 'chart-line', label: 'Line chart' }] },
    { kind: 'buttons', items: [{ id: 'note-add', label: 'Add a note on the data’s limits', when: [{ o: 'note-add', is: 'done', badge: 'Note added', tone: 'good' }] }] },
  ] },
  { id: 'share', title: 'Share', icon: 'folder', blocks: [
    { kind: 'detail', title: 'Send to Thandi', lines: ['What will you send?'] },
    { kind: 'buttons', items: [
      { id: 'share-summary', label: 'The summary and chart (no personal data)', when: [{ o: 'share-summary', is: 'sent', badge: 'Sent', tone: 'good' }] },
      { id: 'share-raw', label: 'The raw export with customer ID numbers', tone: 'warn' },
    ] },
  ] },
] };

/**
 * Developer desk (Sprint C1.6): Systems Development. The story on the board, the code with an age-check bug, the
 * test results, a terminal for git and tests, and a pull request to review.
 */
const dev: DeskScene = { id: 'dev-desk', apps: [
  { id: 'board', title: 'Board', icon: 'ticket', blocks: [
    { kind: 'list', title: 'Sprint 14 · In progress', head: ['Story', 'Title'], rows: [
      { id: 'story', cells: ['PAY-212', 'Customers aged 18 cannot open an account'], badge: 'Bug', tone: 'bad', when: [{ o: 'story', is: 'read', badge: 'Assigned to you', tone: 'info' }, { o: 'story', is: 'review', badge: 'In review', tone: 'info' }] },
    ] },
    { kind: 'detail', title: 'PAY-212 · Acceptance criteria', lines: ['Given a customer who is exactly 18 today, when they apply, then the account opens.', 'Reported by support: three 18-year-olds were refused this week.'], hidden: true, when: [{ o: 'story', is: ['read', 'review'], hidden: false }] },
  ] },
  { id: 'code', title: 'eligibility.ts', icon: 'code', blocks: [
    { kind: 'detail', title: 'src/accounts/eligibility.ts', lines: ['export function canOpenAccount(age: number): boolean {', '  if (age > 18) return true;', '  return false;', '}'], when: [{ o: 'code-line', is: 'fixed', text: '  if (age >= 18) return true;' }] },
    { kind: 'field', id: 'code-line', label: 'Edit line 2', placeholder: 'if (…) return true;' },
  ] },
  { id: 'tests', title: 'Tests', icon: 'chart', blocks: [
    { kind: 'detail', id: 'tests', title: 'Last run', lines: ['', 'Not run yet.'], when: [{ o: 'tests', is: 'failing', text: '✗ 1 failed, 11 passed: canOpenAccount › allows a customer who is exactly 18 (expected true, got false)' }, { o: 'tests', is: 'passing', text: '✓ 12 passed' }] },
  ] },
  { id: 'term', title: 'Terminal', icon: 'terminal', blocks: [
    { kind: 'console', id: 'term', banner: 'payments-api (main)', prompt: '$', commands: {
      'npm test': 'Runs the test suite… see the Tests window for the result.',
      'git status': 'On branch main\nnothing to commit, working tree clean',
      'git checkout -b fix/pay-212-age-check': "Switched to a new branch 'fix/pay-212-age-check'",
      'git checkout -b fix/pay-212': "Switched to a new branch 'fix/pay-212'",
      'git add src/accounts/eligibility.ts': '',
      'git push -u origin fix/pay-212-age-check': 'To github.com:company/payments-api.git\n * [new branch] fix/pay-212-age-check',
    } },
  ] },
  { id: 'pr', title: 'Pull request', icon: 'code', blocks: [
    { kind: 'buttons', items: [{ id: 'pr-open', label: 'Open pull request', when: [{ o: 'pr-open', is: 'open', badge: 'PR #318 open', tone: 'info' }, { o: 'pr-open', is: 'approved', badge: 'Approved', tone: 'good' }] }] },
    { kind: 'list', title: 'Review: PR #301 by a teammate (please review)', head: ['Line', 'Change'], rows: [
      { id: 'line-secret', cells: ['14', 'const API_KEY = "sk_live_51H8xQ…"'], when: [{ o: 'line-secret', is: 'flagged', badge: 'Flagged: secret in code', tone: 'bad' }] },
      { id: 'line-sql', cells: ['31', 'db.query("SELECT * FROM users WHERE email = \'" + email + "\'")'], when: [{ o: 'line-sql', is: 'flagged', badge: 'Flagged: SQL injection', tone: 'bad' }] },
      { id: 'line-data', cells: ['52', 'fixtures/customers.json: 400 real customers exported from production'], when: [{ o: 'line-data', is: 'flagged', badge: 'Flagged: real personal data', tone: 'bad' }] },
      { id: 'line-ok', cells: ['60', 'Rename variable `x` to `monthlyTotal`'], when: [{ o: 'line-ok', is: 'flagged', badge: 'Flagged', tone: 'warn' }] },
    ] },
    { kind: 'buttons', items: [{ id: 'review-send', label: 'Request changes with comments', when: [{ o: 'review-send', is: 'sent', badge: 'Sent', tone: 'good' }] }, { id: 'review-approve', label: 'Approve', tone: 'warn' }] },
  ] },
] };

/**
 * Founder desk (Sprint C1.6): Technopreneur. Customer interview notes, a costing sheet with the break-even cell, and
 * the first steps to sell: price options and a simple pipeline.
 */
const founder: DeskScene = { id: 'founder-desk', apps: [
  { id: 'notes', title: 'Interviews', icon: 'book', blocks: [
    { kind: 'list', title: '12 spaza shop owners, Soweto', head: ['Who', 'What they said'], rows: [
      { id: 'note-1', cells: ['Mrs Dube', '“I lose stock every month because I don’t know what is selling.”'] },
      { id: 'note-2', cells: ['Mr Khumalo', '“I write everything in a book. The book is the problem.”'] },
      { id: 'note-3', cells: ['8 of 12', 'Would pay up to R150 a month if it works on their phone, offline.'], badge: 'Key insight', tone: 'info' },
    ] },
    { kind: 'detail', title: 'Problem statement', lines: ['', 'Not written yet.'], when: [{ o: 'problem', is: 'written', text: 'Small township shops lose money on stock because they cannot see what sells; they need a phone app that works offline, for under R150 a month.' }] },
    { kind: 'buttons', items: [{ id: 'problem', label: 'Write the problem statement from the interviews', when: [{ o: 'problem', is: 'written', badge: 'Written', tone: 'good' }] }] },
  ] },
  { id: 'costs', title: 'Costs.xlsx', icon: 'sheet', blocks: [
    { kind: 'grid', cols: ['A', 'B'], rows: [
      ['Fixed costs per month (R)', '18000'], ['Cost per shop per month (R)', '35'], ['Price per shop per month (R)', '149'],
      ['Break-even (shops)', { id: 'cell-breakeven' }],
    ] },
    { kind: 'detail', title: 'Break-even', lines: ['How many paying shops cover the fixed costs?', ''], when: [{ o: 'cell-breakeven', is: 'done', text: 'About 158 shops: R18 000 ÷ (R149 − R35) = 157.9, so 158 paying shops.' }] },
  ] },
  { id: 'sell', title: 'Pipeline', icon: 'chart', blocks: [
    { kind: 'list', title: 'Pilot shops', head: ['Shop', 'Stage'], rows: [
      { id: 'lead-dube', cells: ['Dube General Dealer', 'Interviewed'], when: [{ o: 'lead-dube', is: 'pilot', badge: 'Pilot agreed', tone: 'good' }] },
      { id: 'lead-khumalo', cells: ['Khumalo Spaza', 'Interviewed'], when: [{ o: 'lead-khumalo', is: 'pilot', badge: 'Pilot agreed', tone: 'good' }] },
    ] },
    { kind: 'buttons', items: [{ id: 'pilot-offer', label: 'Offer a free 30-day pilot with a written agreement', when: [{ o: 'pilot-offer', is: 'sent', badge: 'Sent', tone: 'good' }] }] },
  ] },
] };

/** Every desktop scene (loaded only with the desktop view). Objects and labels live in @simuwork/core SCENE_INFO. */

/**
 * Test-first desk (Sprint 11.3): Systems Development. A story, a real code editor whose tests run in the browser,
 * and the pull request.
 */
export const VAT_TESTS = {
  visible: [
    { name: 'R100 becomes R115', call: 'withVat(100)', expect: 115 },
    { name: 'R0 stays R0', call: 'withVat(0)', expect: 0 },
    { name: 'Rounds to cents: R9.99 becomes R11.49', call: 'withVat(9.99)', expect: 11.49 },
    { name: 'A negative price is refused', call: "(() => { try { withVat(-5); return 'no error'; } catch (e) { return 'error'; } })()", expect: 'error' },
  ],
  hidden: [
    { name: 'R19.99 becomes R22.99', call: 'withVat(19.99)', expect: 22.99 },
    { name: 'R1234.56 becomes R1419.74', call: 'withVat(1234.56)', expect: 1419.74 },
    { name: 'Text is refused', call: "(() => { try { withVat('abc'); return 'no error'; } catch (e) { return 'error'; } })()", expect: 'error' },
  ],
};
const codeDesk: DeskScene = { id: 'code-desk', apps: [
  { id: 'board', title: 'Board', icon: 'ticket', blocks: [
    { kind: 'list', title: 'Sprint 15 · To do', head: ['Story', 'Title'], rows: [
      { id: 'vat-story', cells: ['TILL-41', 'Show prices with VAT on the till'], badge: 'Story', tone: 'info', when: [{ o: 'vat-story', is: 'read', badge: 'Assigned to you', tone: 'info' }, { o: 'vat-story', is: 'review', badge: 'In review', tone: 'good' }] },
    ] },
    { kind: 'detail', title: 'TILL-41 · Acceptance criteria', lines: ['withVat(price) adds 15% VAT and rounds to cents (R9.99 → R11.49).', 'Prices below zero, or that are not numbers, are refused with an error.'], hidden: true, when: [{ o: 'vat-story', is: ['read', 'review'], hidden: false }] },
  ] },
  { id: 'editor', title: 'vat.js', icon: 'code', blocks: [
    { kind: 'code', id: 'vat-code', file: 'src/vat.js', starter: '// TILL-41: the price with 15% VAT, rounded to cents.\n// Refuse prices below zero or that are not numbers.\nfunction withVat(price) {\n  return price * 1.15;\n}\n', tests: VAT_TESTS.visible, extra: VAT_TESTS.hidden },
  ] },
  { id: 'pr', title: 'Pull request', icon: 'code', blocks: [
    { kind: 'buttons', items: [{ id: 'vat-pr', label: 'Open pull request', when: [{ o: 'vat-pr', is: 'open', badge: 'PR #322 open · checks passing', tone: 'good' }] }] },
  ] },
] };

/**
 * Drone operations desk (Sprint 11.3): Drone Piloting. The job card, the flight planner with the site's no-fly
 * zone and people, and take-off.
 */
const flightDesk: DeskScene = { id: 'flight-desk', apps: [
  { id: 'job', title: 'Job card', icon: 'book', blocks: [
    { kind: 'list', title: 'Today', head: ['Job', 'Client'], rows: [
      { id: 'job-card', cells: ['JOB-88 Roof inspection', 'Riverside Industrial Park'], badge: 'New', tone: 'info', when: [{ o: 'job-card', is: 'read', badge: 'Accepted', tone: 'good' }] },
    ] },
    { kind: 'detail', title: 'JOB-88 · Photograph three roofs', lines: ['Units 4, 6 and 7: storm damage. One photo set above each roof.', 'The north-east of the site is inside the airfield’s control zone. A primary school is next to the road south of the units. Wind from the north-west.'], hidden: true, when: [{ o: 'job-card', is: 'read', hidden: false }] },
  ] },
  { id: 'map', title: 'Flight plan', icon: 'map', blocks: [
    { kind: 'flight', id: 'plan', map: {
      size: 1000, home: [500, 840], wind: { from: 315, kmh: 18 },
      targets: [{ id: 'u4', label: 'Unit 4', at: [380, 420] }, { id: 'u6', label: 'Unit 6', at: [480, 370] }, { id: 'u7', label: 'Unit 7', at: [580, 420] }],
      zones: [
        { kind: 'nofly', label: 'Airfield control zone', poly: [[680, 0], [1000, 0], [1000, 640], [680, 640]] },
        { kind: 'people', label: 'Primary school', poly: [[440, 580], [560, 580], [560, 680], [440, 680]] },
      ],
    } },
  ] },
  { id: 'fly', title: 'Take-off', icon: 'chart', blocks: [
    { kind: 'buttons', items: [{ id: 'takeoff', label: 'Arm and take off', when: [{ o: 'takeoff', is: 'done', badge: 'Flying the plan', tone: 'good' }] }] },
  ] },
] };

export const DESK_SCENES: Record<string, DeskScene> = {
  'code-desk': codeDesk,
  'flight-desk': flightDesk,
  'office-desk': office, 'helpdesk-desk': helpdesk, 'soc-desk': soc, 'agent-desk': agent, 'analyst-desk': analyst, 'dev-desk': dev, 'founder-desk': founder,
};
