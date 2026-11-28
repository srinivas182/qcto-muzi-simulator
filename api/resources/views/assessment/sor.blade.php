@php($d = fn ($x) => $x ? \Illuminate\Support\Carbon::parse($x)->format('j F Y') : '—')
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Statement of Results {{ $number }}</title>
<style>
  @page { margin: 22mm 18mm 22mm 18mm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1b1d29; }
  h1 { font-size: 18pt; margin: 0; }
  h2 { font-size: 10.5pt; margin: 14pt 0 4pt; text-transform: uppercase; letter-spacing: .5pt; color: #626679; }
  .muted { color: #626679; }
  table { width: 100%; border-collapse: collapse; }
  .facts td { padding: 3pt 0; vertical-align: top; }
  .facts td:first-child { width: 36%; color: #626679; }
  .grid th { text-align: left; font-size: 8.5pt; text-transform: uppercase; color: #626679; border-bottom: 1pt solid #d9dbe6; padding: 5pt 4pt; }
  .grid td { border-bottom: 1pt solid #eceef4; padding: 5pt 4pt; vertical-align: top; }
  .notice { border: 1.5pt solid #1b1d29; padding: 8pt 10pt; margin-top: 14pt; font-weight: bold; text-align: center; }
  .sign td { padding-top: 28pt; width: 50%; }
  .line { border-top: 1pt solid #1b1d29; padding-top: 3pt; margin-right: 14pt; }
  footer { position: fixed; bottom: -12mm; left: 0; right: 0; text-align: center; font-size: 8pt; color: #626679; }
</style>
</head>
<body>
<footer>Developed and Maintained by Mayura Consultancy Services · www.mayuraconsultancy.com</footer>
<table><tr>
  <td><h1>Statement of Results</h1><div class="muted">{{ $tenant->legal_name ?: $tenant->name }}</div></td>
  <td style="text-align:right"><div><strong>{{ $number }}</strong></div><div class="muted">Issued {{ $d($issued) }}</div></td>
</tr></table>

<h2>Skills development provider</h2>
<table class="facts">
  <tr><td>Name</td><td>{{ $tenant->legal_name ?: $tenant->name }}</td></tr>
  <tr><td>SDP code / accreditation</td><td>{{ $tenant->qcto_sdp_code ?? $tenant->accreditation_number ?? '—' }}</td></tr>
</table>

<h2>Learner</h2>
<table class="facts">
  <tr><td>Name</td><td>{{ $learner->fullName() }}</td></tr>
  <tr><td>{{ $learner->id_type === 'sa_id' ? 'South African ID number' : 'Passport / other ID' }}</td><td>{{ $idNumber }}</td></tr>
</table>

<h2>Qualification</h2>
<table class="facts">
  <tr><td>Occupational programme</td><td>{{ $programme->title }}</td></tr>
  <tr><td>Qualification / curriculum ID</td><td>{{ $qualificationId ?? '—' }}</td></tr>
</table>

@foreach (['knowledge' => 'Knowledge modules', 'practical' => 'Practical skill modules', 'workplace' => 'Work experience modules'] as $key => $label)
  <h2>{{ $label }}</h2>
  <table class="grid">
    <tr><th>Code</th><th>Assessment</th><th>Result</th><th>Date</th></tr>
    @foreach (collect($readiness['tasks'])->where('component', $key)->where('required', true) as $t)
      <tr><td>{{ $t['code'] }}</td><td>{{ $t['title'] }}</td><td>{{ $t['status'] === 'competent' ? 'Competent' : 'Not yet competent' }}</td><td>{{ $d($t['date']) }}</td></tr>
    @endforeach
  </table>
@endforeach

<div class="notice">This Statement of Results is not an Occupational Certificate.</div>
<p>The learner has been found competent in all knowledge, practical skill and work experience components delivered by the provider
and is eligible to register for the External Integrated Summative Assessment (EISA) of the Assessment Quality Partner.</p>

<table class="sign"><tr>
  <td><div class="line">Head of the skills development provider</div></td>
  <td><div class="line">Date</div></td>
</tr></table>
</body>
</html>
