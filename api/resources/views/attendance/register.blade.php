@php($t = fn ($x) => $x ? \Illuminate\Support\Carbon::parse($x)->setTimezone($tz)->format('H:i') : '')
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Attendance register</title>
<style>
  @page { margin: 18mm 15mm 22mm 15mm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1b1d29; }
  h1 { font-size: 16pt; margin: 0; }
  .muted { color: #626679; }
  table { width: 100%; border-collapse: collapse; }
  .facts td { padding: 2pt 0; }
  .facts td:first-child { width: 28%; color: #626679; }
  .grid { margin-top: 10pt; }
  .grid th { text-align: left; font-size: 8pt; text-transform: uppercase; color: #626679; border-bottom: 1pt solid #d9dbe6; padding: 4pt; }
  .grid td { border-bottom: 1pt solid #eceef4; padding: 6pt 4pt; vertical-align: top; }
  .sig { width: 26%; }
  .sign td { padding-top: 26pt; width: 50%; }
  .line { border-top: 1pt solid #1b1d29; padding-top: 3pt; margin-right: 14pt; }
  footer { position: fixed; bottom: -14mm; left: 0; right: 0; text-align: center; font-size: 8pt; color: #626679; }
</style>
</head>
<body>
<footer>Developed and Maintained by Mayura Consultancy Services · www.mayuraconsultancy.com</footer>
<table><tr>
  <td><h1>Attendance register</h1><div class="muted">{{ $tenant->legal_name ?: $tenant->name }}</div></td>
  <td style="text-align:right"><strong>{{ \Illuminate\Support\Carbon::parse($register['starts_at'])->setTimezone($tz)->format('l j F Y') }}</strong><div class="muted">{{ $t($register['starts_at']) }}–{{ $t($register['ends_at']) }}</div></td>
</tr></table>
<table class="facts" style="margin-top:8pt">
  <tr><td>Class</td><td>{{ $register['cohort']['name'] }}</td></tr>
  <tr><td>Topic</td><td>{{ $register['title'] ?: '—' }}</td></tr>
  <tr><td>Venue</td><td>{{ $register['place'] === 'online' ? 'Online' : ($session->cohort->centre->name ?? 'Training centre') }}</td></tr>
  <tr><td>Facilitator</td><td>{{ $facilitators ?: '—' }}</td></tr>
  <tr><td>Attended</td><td>{{ $register['counts']['present'] + $register['counts']['late'] }} of {{ count($register['rows']) }} ({{ $register['counts']['late'] }} late)</td></tr>
  @if ($register['headcount'] !== null)<tr><td>Headcount</td><td>{{ $register['headcount'] }} in the room{{ $register['over_headcount'] ? ' (fewer than checked in: check the flagged learners)' : '' }}</td></tr>@endif
  @if ($register['pings'] > 0)<tr><td>Still-here checks</td><td>{{ $register['pings'] }}</td></tr>@endif
  <tr><td>Opened</td><td>{{ str_replace('Opened electronically', 'Opened', \App\Documents\SigningEvidence::line($session->opened_evidence, 'Opened')) }}</td></tr>
</table>
<table class="grid">
  <tr><th style="width:4%">#</th><th>Learner</th><th style="width:12%">Status</th><th style="width:10%">In</th><th style="width:20%">Note</th><th class="sig">Signature</th></tr>
  @foreach ($register['rows'] as $i => $r)
  <tr>
    <td>{{ $i + 1 }}</td>
    <td>{{ $r['name'] }}</td>
    <td>{{ $r['status'] === 'waiting' ? '' : ucfirst($r['status']) }}</td>
    <td>{{ $t($r['checked_in_at']) }}</td>
    <td class="muted">{{ $r['source'] === 'manual' ? 'By hand: '.$r['reason'] : implode(', ', array_map(fn ($f) => ['outside' => 'away from centre', 'no_location' => 'no location', 'offline' => 'sent later', 'not_registered' => 'signed in, not own phone', 'same_phone' => 'same phone as another', 'missed_check' => 'missed a still-here check', 'left_early' => 'left early'][$f] ?? $f, $r['flags'])) }}{{ $r['method'] === 'phone' ? ' · registered phone' : '' }}{{ $r['checked_out_at'] ? ' · out '.\Carbon\Carbon::parse($r['checked_out_at'])->setTimezone('Africa/Johannesburg')->format('H:i') : '' }}</td>
    <td class="sig"></td>
  </tr>
  @endforeach
</table>
<table class="sign"><tr>
  <td><div class="line">Facilitator signature and date</div></td>
  <td><div class="line">Provider stamp</div></td>
</tr></table>
</body>
</html>
