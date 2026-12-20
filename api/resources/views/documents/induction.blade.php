<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Induction checklist — {{ $learner->fullName() }}</title>
<style>
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.6pt; color: #1b1d29; line-height: 1.38; }
  h1 { font-size: 14pt; margin: 6pt 0 6pt; }
  .muted { color: #626679; }
  table { width: 100%; border-collapse: collapse; }
  .facts td { padding: 2pt 0; } .facts td:first-child { width: 28%; color: #626679; }
  .items td { border-bottom: .6pt solid #eceef4; padding: 4pt 4pt; vertical-align: top; }
  .tick { width: 7mm; font-weight: bold; color: #1F7A4D; }
  .sig td { width: 50%; vertical-align: top; padding-top: 10pt; }
  .sig .line { border-top: .6pt solid #1b1d29; padding-top: 2pt; margin-right: 8mm; font-size: 8.6pt; }
</style></head><body>
@include('documents.letterhead', ['lh' => $lh, 'doc' => $doc, 'qr' => $qr])
<h1>Induction checklist</h1>
<table class="facts">
  <tr><td>Learner</td><td><strong>{{ $learner->fullName() }}</strong> <span class="muted">(ID ending {{ $learner->id_last4 }})</span></td></tr>
  <tr><td>Programme</td><td>{{ $programme->title }}</td></tr>
  <tr><td>Class and centre</td><td>{{ $cohort->name }} · {{ $cohort->centre->name }}</td></tr>
</table>
<p class="muted" style="margin:8pt 0 4pt">The learner confirmed that each item below was covered during induction.</p>
<table class="items">
  @foreach ($record->items as $i => $item)
    <tr><td class="tick">{{ $item['ticked'] ? '✓' : '—' }}</td><td>{{ $i + 1 }}. {{ $item['text'] }}</td></tr>
  @endforeach
</table>
<table class="sig" style="page-break-inside: avoid"><tr>
  <td><div style="height:10mm;font-style:italic;font-size:12pt">{{ $record->learner_name }}</div>
    <div class="line">Learner: {{ $record->learner_name }}<br><span class="muted">Signed electronically {{ $record->learner_signed_at->copy()->tz(config('app.display_timezone'))->format('j F Y, H:i') }} in the learner app</span></div></td>
  <td><div style="height:10mm;font-style:italic;font-size:12pt">{{ $record->staff_name }}</div>
    <div class="line">For {{ $lh['name'] }}: {{ $record->staff_name }}<br><span class="muted">Countersigned electronically {{ $record->staff_signed_at?->copy()->tz(config('app.display_timezone'))->format('j F Y, H:i') }}</span></div></td>
</tr></table>
</body></html>
