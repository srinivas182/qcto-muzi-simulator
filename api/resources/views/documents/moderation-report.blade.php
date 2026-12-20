<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $title }}</title>
<style>
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.8pt; color: #1b1d29; line-height: 1.35; }
  h1 { font-size: 13pt; margin: 4pt 0 2pt; }
  h2 { font-size: 9.5pt; margin: 10pt 0 3pt; color: #4a4e60; }
  .muted { color: #626679; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; background: #eef1f8; padding: 3pt; font-size: 8pt; }
  td { border-bottom: .5pt solid #e3e5ee; padding: 3pt; vertical-align: top; }
  .ok { color: #1F7A4D; font-weight: bold; } .no { color: #B42318; font-weight: bold; }
  .sig td { border: none; padding-top: 18pt; }
</style></head><body>
@include('documents.letterhead', ['lh' => $lh, 'doc' => $doc, 'qr' => $qr])
<h1>{{ $title }}</h1>
<div class="muted">{{ $cohort->programme->title }} · {{ $cohort->name }} · {{ $cohort->centre->name }} · printed {{ $today }}</div>
<h2>Summary</h2>
<table>
  <tr><td>Learners</td><td>{{ $m['learners'] }}</td><td>Portfolios moderated</td><td>{{ $m['moderated'] }}</td></tr>
  <tr><td>Sample needed (25%)</td><td>{{ $m['need'] }}</td><td>Sample met</td><td class="{{ $m['sample_met'] ? 'ok' : 'no' }}">{{ $m['sample_met'] ? 'Yes' : 'No' }}</td></tr>
  <tr><td>Decisions agreed</td><td>{{ $m['agreed'] }}</td><td>Sent back to the assessor</td><td>{{ $m['sent_back'] }}</td></tr>
  <tr><td>Still open</td><td>{{ $m['open'] }}</td><td>Moderation dates</td><td>{{ $m['dates'] ?: '–' }}</td></tr>
</table>
<h2>Internal moderators</h2>
<table>
  <tr><th>Name</th><th>MICT registration number</th></tr>
  @forelse ($m['moderators'] as $p)
    <tr><td>{{ $p['name'] }}</td><td>{{ $p['number'] ?? 'Not recorded on Verification documents' }}</td></tr>
  @empty
    <tr><td colspan="2" class="muted">No moderation decided yet.</td></tr>
  @endforelse
</table>
<h2>Moderated decisions</h2>
<table>
  <tr><th>Learner</th><th>Why moderated</th><th>Assessor</th><th>Moderator</th><th>Outcome</th><th>Date</th><th>Moderator's comments</th></tr>
  @forelse ($m['rows'] as $r)
    <tr><td>{{ $r['name'] }}</td><td>{{ ['not_yet' => 'Not yet competent', 'new_assessor' => 'New assessor', 'random' => 'Sample', 'appeal' => 'Appeal'][$r['reason']] ?? $r['reason'] }}</td>
      <td>{{ $r['assessor'] }}</td><td>{{ $r['moderator'] ?: '–' }}</td><td>{{ ['agreed' => 'Agreed', 'sent_back' => 'Sent back', 'open' => 'Open'][$r['status']] ?? $r['status'] }}</td><td>{{ $r['date'] ?: '–' }}</td><td>{{ $r['note'] }}</td></tr>
  @empty
    <tr><td colspan="7" class="muted">No moderation recorded yet.</td></tr>
  @endforelse
</table>
<table class="sig"><tr><td>Internal moderator: ______________________________</td><td>Signature: __________________</td><td>Date: ____________</td></tr></table>
</body></html>
