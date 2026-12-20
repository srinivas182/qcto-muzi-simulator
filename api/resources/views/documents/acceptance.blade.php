@php($d = fn ($x) => $x?->copy()->tz(config('app.display_timezone'))->format('j F Y'))
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Letter of registration and acceptance — {{ $learner->fullName() }}</title>
<style>
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1b1d29; line-height: 1.38; }
  h1 { font-size: 14pt; margin: 10pt 0 6pt; }
  p { margin: 0 0 6pt; }
  .muted { color: #626679; }
  .to td { padding: 0; }
  table.facts { width: 100%; border-collapse: collapse; margin: 8pt 0 10pt; }
  .facts td { border-bottom: .6pt solid #eceef4; padding: 2.5pt 4pt; vertical-align: top; }
  .facts td:first-child { width: 34%; color: #626679; }
  ol { margin: 4pt 0 0 14pt; padding: 0; }
  li { margin-bottom: 1.5pt; }
</style></head><body>
@include('documents.letterhead', ['lh' => $lh, 'doc' => $doc, 'qr' => $qr])

<table class="to" style="width:100%"><tr>
  <td>{{ $learner->fullName() }}<br><span class="muted">ID ending {{ $learner->id_last4 }}@if ($learner->email) · {{ $learner->email }}@endif</span></td>
  <td style="text-align:right" class="muted">{{ $d($doc->issued_at) }}<br>Ref. {{ $doc->number }}</td>
</tr></table>

<h1>Letter of registration and acceptance</h1>
<p>Dear {{ $learner->first_names }},</p>
<p>We are pleased to confirm that you have been <strong>accepted and registered</strong> as a learner with {{ $lh['name'] }} on the programme below.</p>

<table class="facts">
  <tr><td>Programme</td><td><strong>{{ $programme->title }}</strong></td></tr>
  @if ($programme->quality_body)<tr><td>Quality partner</td><td>{{ $programme->quality_body }}</td></tr>@endif
  @if ($funder)<tr><td>Funded through</td><td>{{ $funder }}</td></tr>@endif
  <tr><td>Training centre</td><td>{{ $centre->name }}@if ($centre->address)<br><span class="muted">{{ $centre->address }}</span>@endif</td></tr>
  <tr><td>Class</td><td>{{ $cohort->name }}</td></tr>
  <tr><td>Start date</td><td>{{ $d($cohort->starts_on) }}</td></tr>
  @if ($cohort->ends_on)<tr><td>Planned end date</td><td>{{ $d($cohort->ends_on) }}</td></tr>@endif
</table>

<p><strong>What happens next</strong></p>
<ol>
  <li>Sign in to your learner app with the link we send you, and complete your profile and consent.</li>
  <li>Attend the induction at your centre, where you will sign the induction checklist and your learner agreement.</li>
  <li>Attend every session: attendance is recorded and may affect any stipend and your results.</li>
  <li>Keep this letter. You may need it for your SETA registration, your employer or a bursary.</li>
</ol>

@php($reach = collect([$centre->phone, $centre->email])->filter()->implode(' or '))
<p>If any detail above is wrong, please contact your centre{{ $reach !== '' ? ' on '.$reach : '' }} as soon as possible.</p>
<div style="page-break-inside: avoid">
<p>We look forward to working with you.</p>
<p>Yours sincerely,</p>
@include('documents.signature', ['lh' => $lh])
</div>
</body></html>
