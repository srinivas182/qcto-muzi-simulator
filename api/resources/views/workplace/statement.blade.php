@php($d = fn ($x) => $x?->copy()->tz(config('app.display_timezone'))->format('j F Y'))
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Statement of Work Experience — {{ $learner->fullName() }}</title>
<style>
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1b1d29; }
  h1 { font-size: 17pt; margin: 0 0 2pt; }
  h2 { font-size: 11pt; margin: 14pt 0 4pt; text-transform: uppercase; letter-spacing: .5pt; color: #626679; }
  .muted { color: #626679; }
  table { width: 100%; border-collapse: collapse; }
  .facts td { padding: 3pt 0; vertical-align: top; }
  .facts td:first-child { width: 38%; color: #626679; }
  .grid th { text-align: left; font-size: 8.5pt; text-transform: uppercase; color: #626679; border-bottom: 1pt solid #d9dbe6; padding: 5pt 4pt; }
  .grid td { border-bottom: 1pt solid #eceef4; padding: 5pt 4pt; vertical-align: top; }
  .num { text-align: right; white-space: nowrap; }
  .box { background: #f4f5fa; padding: 8pt 10pt; margin-top: 14pt; }
</style>
</head>
<body>
@include('documents.letterhead', ['lh' => $lh, 'doc' => $doc, 'qr' => $qr])
<h1>Statement of Work Experience</h1>
<div class="muted">Document {{ $doc->number }}</div>

<h2>Learner</h2>
<table class="facts">
  <tr><td>Name</td><td>{{ $learner->fullName() }}</td></tr>
  <tr><td>Programme</td><td>{{ $programme->title }}</td></tr>
</table>

<h2>Workplace</h2>
<table class="facts">
  <tr><td>Employer</td><td>{{ $workplace->employer }}@if ($workplace->site) ({{ $workplace->site }})@endif</td></tr>
  <tr><td>Workplace mentor</td><td>{{ $workplace->mentor_name }}</td></tr>
  <tr><td>Period</td><td>{{ $d($first) ?? $d($workplace->starts_on) }} – {{ $d($last) ?? ($workplace->ends_on ? $d($workplace->ends_on) : 'ongoing') }}</td></tr>
  <tr><td>Days confirmed by the mentor</td><td><strong>{{ $summary['confirmed_days'] }}</strong>@if ($summary['min_days']) of {{ $summary['min_days'] }} required @endif · {{ rtrim(rtrim(number_format($summary['confirmed_hours'], 1, '.', ''), '0'), '.') }} hours</td></tr>
</table>

<h2>Workplace outcomes practised</h2>
<table class="grid">
  <tr><th>Outcome</th><th class="num">Days</th><th class="num">Hours</th></tr>
  @foreach ($outcomes as $o)
    <tr><td>{{ $o['code'] }} · {{ $o['statement'] }}</td><td class="num">{{ $summary['outcomes'][$o['code']] ?? 0 }}</td><td class="num">{{ rtrim(rtrim(number_format($summary['outcome_hours'][$o['code']] ?? 0, 1, '.', ''), '0'), '.') }}</td></tr>
  @endforeach
</table>

<h2>Confirmed days</h2>
<table class="grid">
  <tr><th>Day</th><th class="num">Hours</th><th>What the learner did</th><th>Confirmed</th></tr>
  @foreach ($entries as $x)
    <tr><td>{{ $x->day->format('D j M Y') }}</td><td class="num">{{ rtrim(rtrim(number_format($x->hours, 1, '.', ''), '0'), '.') }}</td><td>{{ $x->note ?? '—' }}</td>
      <td>{{ $x->confirmed_name }} · {{ $x->confirmed_at?->copy()->tz(config('app.display_timezone'))->format('j M Y') }} · {{ $x->confirmed_via === 'account' ? 'mentor account' : 'link + phone code' }}</td></tr>
  @endforeach
</table>

<div class="box">
  Each day above was confirmed electronically by the workplace mentor, either signed in to a mentor account or through a link
  opened with a one-time code sent to the mentor's registered phone. The full record is kept in the provider's audit log.
  Issued {{ $d($issued) }} as document {{ $doc->number }}.
</div>
<table style="width:100%;margin-top:6pt;page-break-inside:avoid"><tr>
  <td style="width:50%;vertical-align:top;padding-right:8mm">
    @if ($workplace->mentor_signed_at)
      <div style="height:16mm;font-style:italic;font-size:12pt;padding-top:6mm">{{ $workplace->mentor_signed_name }}</div>
      <div style="border-top:.6pt solid #1b1d29;padding-top:2pt;font-size:8.5pt">Workplace mentor: {{ $workplace->mentor_signed_name }}, {{ $workplace->employer }}<br>
        <span class="muted">{{ \App\Documents\SigningEvidence::line($workplace->mentor_evidence, 'Signed', $workplace->mentor_signed_at) }}{{ $workplace->mentor_evidence === null ? ' ('.($workplace->mentor_signed_via === 'account' ? 'mentor account' : 'link + phone code').')' : '' }}, covering {{ $workplace->mentor_signed_days }} confirmed days{{ $summary['confirmed_days'] > (int) $workplace->mentor_signed_days ? '; '.($summary['confirmed_days'] - (int) $workplace->mentor_signed_days).' more days were confirmed after that' : '' }}</span></div>
    @else
      <div style="height:16mm"></div>
      <div style="border-top:.6pt solid #1b1d29;padding-top:2pt;font-size:8.5pt">Workplace mentor: {{ $workplace->mentor_name }}, {{ $workplace->employer }}<br><span class="muted">Not yet signed by the mentor</span></div>
    @endif
  </td>
  <td style="width:50%;vertical-align:top">@include('documents.signature', ['lh' => $lh])</td>
</tr></table>
</body>
</html>
