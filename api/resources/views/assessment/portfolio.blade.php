@php($d = fn ($x) => $x ? \Illuminate\Support\Carbon::parse($x)->format('j M Y') : '—')
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Portfolio of Evidence — {{ $learner->fullName() }}</title>
<style>
  @page { margin: 22mm 16mm 22mm 16mm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1b1d29; }
  h1 { font-size: 17pt; margin: 0 0 2pt; }
  h2 { font-size: 11pt; margin: 14pt 0 4pt; border-bottom: 1pt solid #d9dbe6; padding-bottom: 2pt; }
  h3 { font-size: 10pt; margin: 10pt 0 2pt; }
  .muted { color: #626679; }
  table { width: 100%; border-collapse: collapse; }
  .grid th { text-align: left; font-size: 8pt; text-transform: uppercase; color: #626679; border-bottom: 1pt solid #d9dbe6; padding: 4pt 3pt; }
  .grid td { border-bottom: 1pt solid #eceef4; padding: 4pt 3pt; vertical-align: top; }
  .hash { font-family: 'DejaVu Sans Mono', monospace; font-size: 7pt; color: #626679; word-break: break-all; }
  footer { position: fixed; bottom: -12mm; left: 0; right: 0; text-align: center; font-size: 8pt; color: #626679; }
</style>
</head>
<body>
<footer>Developed and Maintained by Mayura Consultancy Services · www.mayuraconsultancy.com</footer>
<h1>Portfolio of Evidence</h1>
<div class="muted">{{ $tenant->legal_name ?: $tenant->name }} · {{ $programme->title }} · generated {{ $d($generated) }}</div>
<p><strong>{{ $learner->fullName() }}</strong>@if ($readiness['sor']) · Statement of Results {{ $readiness['sor']['number'] }} ({{ $d($readiness['sor']['issued_on']) }})@endif
@if ($accommodations['extra_time'] > 0 || $accommodations['read_aloud']) · Accommodations: @if ($accommodations['extra_time'] > 0)+{{ $accommodations['extra_time'] }}% time @endif @if ($accommodations['read_aloud'])read-aloud @endif @endif</p>

<h2>Summary</h2>
<table class="grid">
  <tr><th>Component</th><th>Code</th><th>Task</th><th>Status</th><th>Date</th></tr>
  @foreach ($readiness['tasks'] as $t)
    <tr><td>{{ ucfirst($t['component']) }}</td><td>{{ $t['code'] }}</td><td>{{ $t['title'] }}</td><td>{{ str_replace('_', ' ', $t['status']) }}</td><td>{{ $d($t['date']) }}</td></tr>
  @endforeach
</table>

<h2>Knowledge tests</h2>
@forelse ($sittings as $s)
  <h3>{{ $s->task->code }} {{ $s->task->title }} — attempt {{ $s->attempt }}</h3>
  <div>Sat {{ $d($s->started_at) }} · score {{ $s->score ?? '—' }}% · {{ $s->result === 'competent' ? 'Competent' : ($s->result === 'not_yet' ? 'Not yet competent' : 'Not marked') }}@if ($s->late) · some answers arrived late (offline)@endif @if ($s->camera) · camera check @endif</div>
@empty
  <p class="muted">None.</p>
@endforelse

<h2>Practical assessments</h2>
@forelse ($decisions as $x)
  <h3>{{ $x->task->code }} {{ $x->task->title }} — opportunity {{ $x->round }}</h3>
  <div>{{ $x->result === 'competent' ? 'Competent' : 'Not yet competent' }} · {{ $x->assessor->name }} · {{ $d($x->created_at) }}@if ($x->withdrawn_at) · <strong>withdrawn after moderation</strong>@endif</div>
  @if ($x->feedback)<div>Feedback: {{ $x->feedback }}</div>@endif
  @if ($x->observation)
    <table class="grid"><tr><th>Observation item</th><th>Met</th><th>Note</th></tr>
      @foreach ($x->observation as $o)<tr><td>{{ $o['item'] }}</td><td>{{ $o['met'] ? 'Yes' : 'No' }}</td><td>{{ $o['note'] ?? '' }}</td></tr>@endforeach
    </table>
  @endif
  @if ($x->attempt_id)<div class="muted">Simulator run: evidence/runs/{{ $x->attempt_id }}.json</div>@endif
  @if ($x->practical_record_id)<div class="muted">Rests on the practical work recorded in class (see "Practical work in class" below).</div>@endif
  @if ($x->evidence_hash)<div class="hash">Evidence fingerprint (SHA-256): {{ $x->evidence_hash }}</div>@endif
@empty
  <p class="muted">None.</p>
@endforelse

<h2>Practical work in class</h2>
@forelse ($practical as $p)
  <div><strong>{{ $d($p['record']->created_at) }}</strong> · {{ $p['record']->task?->code ?? 'Note' }} · {{ str_replace('_', ' ', $p['record']->status) }}@if ($p['record']->try > 1) · try {{ $p['record']->try }}@endif @if ($p['record']->recorder) · recorded by {{ $p['record']->recorder->name }}@endif</div>
  @if ($p['record']->note)<div>Note: {{ $p['record']->note }}</div>@endif
  @if ($p['record']->withdrawn_reason)<div>Withdrawn: {{ $p['record']->withdrawn_reason }}</div>@endif
  @if ($p['record']->flags)<div>Flags: {{ implode(', ', array_map(fn ($f) => str_replace('_', ' ', $f), (array) $p['record']->flags)) }}</div>@endif
  <div class="muted">{{ $p['where'] }} · {{ $p['record']->photos->count() }} photo(s), {{ $p['record']->replies->count() }} message(s): {{ $p['folder'] }}</div>
@empty
  <p class="muted">None.</p>
@endforelse

<h2>Moderation</h2>
@forelse ($moderations as $m)
  <div>{{ $d($m->created_at) }} · {{ str_replace('_', ' ', $m->reason) }} · {{ str_replace('_', ' ', $m->status) }}@if ($m->moderator) by {{ $m->moderator->name }}@endif @if ($m->note) — {{ $m->note }}@endif</div>
@empty
  <p class="muted">None.</p>
@endforelse

<h2>Workplace</h2>
@if ($workplace)
  <div>{{ $workplace->employer }}@if ($workplace->site) ({{ $workplace->site }})@endif · mentor {{ $workplace->mentor_name }} · {{ $log['confirmed_days'] }} days confirmed @if ($log['min_days']) of {{ $log['min_days'] }}@endif · {{ $log['confirmed_hours'] }} hours. See statement-of-work-experience.pdf.</div>
@else
  <p class="muted">No placement.</p>
@endif

<p class="muted" style="margin-top:14pt">Contents of this export: portfolio.pdf, statement-of-results.pdf (if issued), statement-of-work-experience.pdf (if placed),
evidence/runs/*.json (each judged simulator run, move by move, to check against its fingerprint) and logbook/ (workplace photos).
Camera-check photos are not included: they are kept for the assessor and moderator only and deleted after 90 days.</p>
</body>
</html>
