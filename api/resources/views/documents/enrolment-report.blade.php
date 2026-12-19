<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>SETA enrolment report</title>
<style>
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 6.8pt; color: #1b1d29; }
  h1 { font-size: 12pt; margin: 2pt 0 4pt; }
  .facts { width: 100%; border-collapse: collapse; margin-bottom: 6pt; font-size: 8pt; }
  .facts td { padding: 1pt 8pt 1pt 0; }
  .facts .k { color: #626679; }
  table.grid { width: 100%; border-collapse: collapse; }
  .grid th { background: {{ $lh['colour'] }}; color: #fff; text-align: left; padding: 3pt 2pt; font-size: 6.3pt; }
  .nw { white-space: nowrap; }
  .grid td { border-bottom: .5pt solid #d9dbe6; padding: 2.5pt 2pt; vertical-align: top; }
  .grid tr { page-break-inside: avoid; }
  .note { color: #626679; margin-top: 5pt; }
</style></head><body>
@include('documents.letterhead', ['lh' => $lh, 'doc' => $doc, 'qr' => $qr])
<h1>SETA enrolment report</h1>
@php($facts = array_filter($data['class'], fn ($v) => $v !== null && $v !== ''))
<table class="facts">
  @foreach (array_chunk($facts, 4, true) as $chunk)
    <tr>@foreach ($chunk as $k => $v)<td><span class="k">{{ $k }}:</span> {{ $v }}</td>@endforeach</tr>
  @endforeach
</table>
<table class="grid">
  <thead><tr>@foreach ($columns as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
  <tbody>
    @forelse ($data['rows'] as $row)
      <tr>@foreach ($row as $i => $v)<td class="{{ in_array($i, [3, 4, 10, 11, 15], true) ? 'nw' : '' }}">{{ $v }}</td>@endforeach</tr>
    @empty
      <tr><td colspan="{{ count($columns) }}">No learners in this class yet.</td></tr>
    @endforelse
  </tbody>
</table>
<p class="note">This report holds learners' ID numbers. Keep it safe and share it only with the SETA or the people who need it (POPIA).</p>
</body></html>
