{{-- SF-3a: the academy signatory block. @include('documents.signature', ['lh' => $lh, 'for' => 'For the academy']) --}}
<div class="lh-sign">
  @if ($lh['signatory']['signature'])<img src="{{ $lh['signatory']['signature'] }}" alt=""><br>@else<div style="height:16mm"></div>@endif
  <div class="line">{{ $lh['signatory']['name'] ?? ($for ?? 'For the academy') }}@if ($lh['signatory']['title']), {{ $lh['signatory']['title'] }}@endif<br>
    <span style="color:#626679">{{ $lh['name'] }} · {{ isset($doc) && $doc instanceof \App\Models\IssuedDocument && $doc->issued_evidence ? \App\Documents\SigningEvidence::line($doc->issued_evidence, 'Signed') : 'Signed electronically '.now(config('app.display_timezone'))->format('j M Y, H:i:s').' SAST' }}</span></div>
</div>
