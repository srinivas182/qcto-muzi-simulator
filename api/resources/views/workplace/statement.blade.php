@php($d = fn ($x) => $x?->format('j F Y'))
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Statement of Work Experience — {{ $learner->fullName() }}</title>
<style>
  @page { margin: 24mm 18mm 22mm 18mm; }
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
  footer { position: fixed; bottom: -12mm; left: 0; right: 0; text-align: center; font-size: 8pt; color: #626679; }
</style>
</head>
<body>
<footer>Developed and Maintained by Mayura Consultancy Services · www.mayuraconsultancy.com</footer>
<h1>Statement of Work Experience</h1>
<div class="muted">{{ $tenant->legal_name ?: $tenant->name }}@if ($tenant->accreditation_number) · QCTO accreditation {{ $tenant->accreditation_number }}@endif</div>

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
  <tr><th>Outcome</th><th class="num">Days</th></tr>
  @foreach ($outcomes as $o)
    <tr><td>{{ $o['code'] }} · {{ $o['statement'] }}</td><td class="num">{{ $summary['outcomes'][$o['code']] ?? 0 }}</td></tr>
  @endforeach
</table>

<h2>Confirmed days</h2>
<table class="grid">
  <tr><th>Day</th><th class="num">Hours</th><th>What the learner did</th><th>Confirmed</th></tr>
  @foreach ($entries as $x)
    <tr><td>{{ $x->day->format('D j M Y') }}</td><td class="num">{{ rtrim(rtrim(number_format($x->hours, 1, '.', ''), '0'), '.') }}</td><td>{{ $x->note ?? '—' }}</td>
      <td>{{ $x->confirmed_name }} · {{ $x->confirmed_at?->format('j M Y') }} · {{ $x->confirmed_via === 'account' ? 'mentor account' : 'link + phone code' }}</td></tr>
  @endforeach
</table>

<div class="box">
  Each day above was confirmed electronically by the workplace mentor, either signed in to a mentor account or through a link
  opened with a one-time code sent to the mentor's registered phone. The full record is kept in the provider's audit log.
  Issued {{ $d($issued) }}. Reference {{ $reference }}.
</div>
</body>
</html>
