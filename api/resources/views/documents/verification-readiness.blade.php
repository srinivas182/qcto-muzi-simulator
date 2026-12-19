<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Moderation and verification readiness</title>
<style>
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.8pt; color: #1b1d29; line-height: 1.35; }
  h1 { font-size: 13pt; margin: 4pt 0 2pt; }
  h2 { font-size: 9.5pt; margin: 10pt 0 3pt; color: #4a4e60; }
  .muted { color: #626679; }
  table { width: 100%; border-collapse: collapse; }
  td { border-bottom: .5pt solid #e3e5ee; padding: 3pt 3pt; vertical-align: top; }
  .st { width: 9mm; font-weight: bold; }
  .ok { color: #1F7A4D; } .no { color: #B42318; } .na { color: #626679; }
  .d { width: 42%; color: #4a4e60; font-size: 8pt; }
</style></head><body>
@include('documents.letterhead', ['lh' => $lh, 'doc' => $doc, 'qr' => $qr])
<h1>Moderation and verification readiness</h1>
<div class="muted">{{ $cohort->programme->title }} · {{ $cohort->name }} · {{ $cohort->centre->name }} · {{ $state['learners'] }} learners · {{ $state['ready'] }} of {{ $state['total'] }} checks ready ({{ $state['percent'] }}%)</div>
@foreach ($state['sections'] as $section)
  <h2>{{ $sectionLabels[$section['key']] }}</h2>
  <table>
    @foreach ($section['items'] as $item)
      @php($na = $item['na'] ?? false)
      @php($detail = \App\Quality\VerificationReadiness::describe($item))
      <tr><td class="st {{ $na ? 'na' : ($item['done'] ? 'ok' : 'no') }}">{{ $na ? 'N/A' : ($item['done'] ? '✓' : '✗') }}</td><td>{{ $labels[$item['key']] }}</td><td class="d">{{ $detail }}</td></tr>
    @endforeach
  </table>
@endforeach
</body></html>
