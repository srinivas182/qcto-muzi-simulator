@php($pct = fn ($x) => $x === null ? '—' : $x.'%')
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Performance report — {{ $r['learner']['name'] }}</title>
<style>
  @page { margin: 18mm 15mm 22mm 15mm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1b1d29; }
  h1 { font-size: 17pt; margin: 0; }
  h2 { font-size: 10pt; margin: 14pt 0 4pt; text-transform: uppercase; letter-spacing: .5pt; color: #626679; }
  .muted { color: #626679; }
  table { width: 100%; border-collapse: collapse; }
  .kpi td { width: 25%; padding: 6pt; border: 1pt solid #e3e5ee; }
  .kpi strong { font-size: 14pt; display: block; }
  .grid th { text-align: left; font-size: 8pt; text-transform: uppercase; color: #626679; border-bottom: 1pt solid #d9dbe6; padding: 4pt; }
  .grid td { border-bottom: 1pt solid #eceef4; padding: 4pt; vertical-align: top; }
  .strong { color: #0b7a5c; } .growing { color: #8a5a00; } .weak { color: #b42328; } .untried { color: #626679; }
  footer { position: fixed; bottom: -14mm; left: 0; right: 0; text-align: center; font-size: 8pt; color: #626679; }
</style>
</head>
<body>
<footer>Developed and Maintained by Mayura Consultancy Services · www.mayuraconsultancy.com</footer>
<table><tr>
  <td><h1>{{ $r['learner']['name'] }}</h1><div class="muted">{{ $r['learner']['programme'] }} · {{ $r['learner']['cohort'] }}</div></td>
  <td style="text-align:right"><div class="muted">{{ $tenant->legal_name ?: $tenant->name }}</div><div class="muted">Performance report · {{ now('Africa/Johannesburg')->format('j F Y') }}</div></td>
</tr></table>

<table class="kpi" style="margin-top:10pt"><tr>
  <td><span class="muted">Progress</span><strong>{{ $r['learner']['progress'] }}%</strong></td>
  <td><span class="muted">Attendance</span><strong>{{ $pct($r['attendance']['rate']) }}</strong></td>
  <td><span class="muted">Simulator stars</span><strong>{{ $r['rewards']['stars']['earned'] }} / {{ $r['rewards']['stars']['max'] }}</strong></td>
  <td><span class="muted">Lessons</span><strong>{{ $r['lessons']['done'] }} / {{ $r['lessons']['of'] }}</strong></td>
</tr></table>

<h2>Strengths and areas to practise</h2>
<table class="grid">
  <tr><th style="width:14%">Outcome</th><th>What it means</th><th style="width:14%">Now</th></tr>
  @foreach ($r['strengths'] as $s)
  <tr><td>{{ $s['outcome'] }}</td><td>{{ $s['text'] }}</td><td class="{{ $s['status'] }}">{{ ['strong' => 'Strong', 'growing' => 'Growing', 'weak' => 'Practise', 'untried' => 'Not tried'][$s['status']] ?? $s['status'] }}</td></tr>
  @endforeach
</table>
@if ($r['next'])
<p><strong>Next to practise:</strong> {{ $r['next']['title'] }} ({{ $r['next']['outcome'] }})</p>
@endif

<h2>Simulators</h2>
<table class="grid">
  <tr><th style="width:14%">Code</th><th>Simulator</th><th style="width:12%">Best</th><th style="width:12%">Stars</th><th style="width:10%">Runs</th></tr>
  @foreach ($r['simulators'] as $s)
  <tr><td>{{ $s['code'] }}</td><td>{{ $s['title'] }}</td><td>{{ $s['runs'] ? $s['best'].'%' : '—' }}</td><td>{{ str_repeat('★', $s['stars']).str_repeat('☆', 3 - $s['stars']) }}</td><td>{{ $s['runs'] }}</td></tr>
  @endforeach
</table>

<h2>Assessments</h2>
<table class="grid">
  <tr><th style="width:14%">Code</th><th>Task</th><th style="width:16%">Component</th><th style="width:18%">Result</th></tr>
  @foreach ($r['tasks'] as $t)
  <tr><td>{{ $t['code'] }}</td><td>{{ $t['title'] }}</td><td>{{ ucfirst($t['component']) }}</td><td>{{ ['competent' => 'Competent', 'not_yet' => 'Not yet competent'][$t['result'] ?? ''] ?? 'Not assessed yet' }}</td></tr>
  @endforeach
</table>

<h2>Workplace</h2>
<p>{{ $r['workplace']['confirmed_days'] }} days confirmed by the mentor{{ $r['workplace']['min_days'] ? ' of '.$r['workplace']['min_days'].' needed' : '' }} · {{ $r['workplace']['confirmed_hours'] }} hours.</p>

<h2>Readiness</h2>
<p>
  Knowledge: {{ $r['readiness']['components']['knowledge']['done'] ?? false ? 'done' : 'in progress' }} ·
  Practical: {{ $r['readiness']['components']['practical']['done'] ?? false ? 'done' : 'in progress' }} ·
  Workplace: {{ $r['readiness']['components']['workplace']['done'] ?? false ? 'done' : 'in progress' }}<br>
  Statement of Results: {{ $r['readiness']['sor'] ? $r['readiness']['sor']['number'] : ($r['readiness']['sor_ready'] ? 'ready to issue' : 'not yet') }} ·
  Ready for the EISA: {{ $r['readiness']['eisa_ready'] ? 'yes' : 'not yet' }}
</p>
</body>
</html>
