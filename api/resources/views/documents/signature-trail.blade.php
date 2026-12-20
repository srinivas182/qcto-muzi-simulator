<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Signature trail</title>
<style>
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.4pt; color: #1b1d29; line-height: 1.3; }
  h1 { font-size: 13pt; margin: 4pt 0 2pt; }
  h2 { font-size: 9.5pt; margin: 9pt 0 2pt; }
  .muted { color: #626679; }
  table { width: 100%; border-collapse: collapse; page-break-inside: avoid; }
  th { text-align: left; font-size: 7.6pt; color: #4a4e60; border-bottom: .8pt solid #b9bccb; padding: 2pt 3pt; }
  td { border-bottom: .5pt solid #e3e5ee; padding: 2.5pt 3pt; vertical-align: top; }
  .ok { color: #1F7A4D; font-weight: bold; } .no { color: #B42318; font-weight: bold; } .na { color: #626679; }
</style></head><body>
@include('documents.letterhead', ['lh' => $lh, 'doc' => $doc, 'qr' => $qr])
<h1>Signature trail</h1>
@php($t = $state['totals'])
<div class="muted">{{ $cohort->programme->title }} · {{ $cohort->name }} · {{ $cohort->centre->name }} · {{ count($state['learners']) }} learners · {{ $t['signed'] }} signed, {{ $t['waiting'] + $t['outdated'] }} still owed</div>
@foreach ($state['learners'] as $row)
  <h2>{{ $row['learner'] }}</h2>
  <table>
    <tr><th style="width:33%">Signature</th><th style="width:13%">State</th><th>Signed as</th><th style="width:15%">Date</th><th style="width:12%">How</th></tr>
    @foreach ($row['items'] as $item)
      @php($cls = $item['state'] === 'signed' ? 'ok' : (in_array($item['state'], ['waiting', 'outdated'], true) ? 'no' : 'na'))
      @php($how = ['link' => 'Signing link', 'in_person' => 'In person', 'app' => 'Learner app', 'account' => 'Staff account', 'issued' => 'Issued'][$item['via'] ?? ''] ?? '')
      @php($days = isset($item['signed_days']) ? ' (covers '.$item['signed_days'].' of '.$item['days'].' days)' : '')
      <tr><td>{{ $labels[$item['key']] }}</td><td class="{{ $cls }}">{{ $states[$item['state']] }}</td>
        <td>{{ $item['name'] ?? ($item['who'] ?? '') }}{{ $days }}</td><td>{{ isset($item['at']) ? \Illuminate\Support\Carbon::parse($item['at'])->tz(config('app.display_timezone', 'Africa/Johannesburg'))->format('j M Y') : '' }}</td><td>{{ $how }}</td></tr>
    @endforeach
  </table>
@endforeach
</body></html>
