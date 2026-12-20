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
  .sig td { border: none; padding-top: 18pt; }
</style></head><body>
@include('documents.letterhead', ['lh' => $lh, 'doc' => $doc, 'qr' => $qr])
<h1>{{ $title }}</h1>
<div class="muted">{{ $cohort->programme->title }} · {{ $cohort->name }} · {{ $cohort->centre->name }} · printed {{ $today }}</div>
<h2>Summary</h2>
<table>
  <tr><td>Learners</td><td>{{ count($a['rows']) }}</td><td>Competent</td><td>{{ $a['totals']['C'] }}</td></tr>
  <tr><td>Not yet competent</td><td>{{ $a['totals']['NYC'] }}</td><td>Still in progress</td><td>{{ $a['totals']['IP'] }}</td></tr>
  <tr><td>Required assessments</td><td>{{ $a['required'] }}</td><td>Assessment dates</td><td>{{ $a['dates'] ?: '–' }}</td></tr>
</table>
<h2>Assessors</h2>
<table>
  <tr><th>Name</th><th>MICT registration number</th></tr>
  @forelse ($a['assessors'] as $p)
    <tr><td>{{ $p['name'] }}</td><td>{{ $p['number'] ?? 'Not recorded on Verification documents' }}</td></tr>
  @empty
    <tr><td colspan="2" class="muted">No assessment decisions recorded yet.</td></tr>
  @endforelse
</table>
<h2>Results per learner</h2>
<table>
  <tr><th>Learner</th><th>Competent / required</th><th>Opportunities</th><th>Last decision</th><th>Assessor</th><th>Result</th></tr>
  @foreach ($a['rows'] as $r)
    <tr><td>{{ $r['name'] }}</td><td>{{ $r['done'] }} / {{ $r['required'] }}</td><td>{{ $r['rounds'] ?: '–' }}</td><td>{{ $r['last'] ?: '–' }}</td><td>{{ $r['assessors'] ?: '–' }}</td><td>{{ $r['result'] === 'C' ? 'Competent' : ($r['result'] === 'NYC' ? 'Not yet competent' : 'In progress') }}</td></tr>
  @endforeach
</table>
<p class="muted">Each decision was declared by the assessor as the learner's own work, judged fairly; the evidence and its fingerprint are kept with the decision.</p>
<table class="sig"><tr><td>Assessor: ______________________________</td><td>Signature: __________________</td><td>Date: ____________</td></tr></table>
</body></html>
