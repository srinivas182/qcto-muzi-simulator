{{-- SF-3a: the academy signatory block. @include('documents.signature', ['lh' => $lh, 'for' => 'For the academy']) --}}
<div class="lh-sign">
  @if ($lh['signatory']['signature'])<img src="{{ $lh['signatory']['signature'] }}" alt=""><br>@else<div style="height:16mm"></div>@endif
  <div class="line">{{ $lh['signatory']['name'] ?? ($for ?? 'For the academy') }}@if ($lh['signatory']['title']), {{ $lh['signatory']['title'] }}@endif<br>
    <span style="color:#626679">{{ $lh['name'] }} · signed electronically {{ now(config('app.display_timezone'))->format('j F Y') }}</span></div>
</div>
