{{--
  W7: the hero carousel. One job card per programme, changing every few seconds, so a visitor sees the whole
  range rather than one programme. Pure CSS (the public site sends no JavaScript): it pauses on hover and focus,
  and shows only the first card when the visitor prefers reduced motion.
  $slides: list of ['s' => simulator, 'prog' => programme title, 'href' => programme page or null]; $label: name for screen readers.
--}}
@php($n = count($slides))
@if ($n === 1)
  <div class="car one">@include('site._job', ['s' => $slides[0]['s'], 'prog' => $slides[0]['prog']])</div>
@elseif ($n > 1)
@php($slot = 100 / $n)
<style>
@keyframes car{{ $n }}{0%{opacity:0;visibility:hidden;transform:translateY(10px)}{{ round($slot * .08, 2) }}%{opacity:1;visibility:visible;transform:none}{{ round($slot * .92, 2) }}%{opacity:1;visibility:visible;transform:none}{{ round($slot, 2) }}%,100%{opacity:0;visibility:hidden;transform:translateY(-10px)}}
@keyframes dot{{ $n }}{0%,{{ round($slot, 2) }}%{background:var(--dot-on);width:22px}{{ round($slot + .01, 2) }}%,100%{background:var(--dot);width:8px}}
.car-{{ $n }} .sl{animation:car{{ $n }} {{ $n * 5 }}s linear infinite}
.car-{{ $n }} .dots i{animation:dot{{ $n }} {{ $n * 5 }}s linear infinite}
@foreach ($slides as $i => $_).car-{{ $n }} .sl:nth-child({{ $i + 1 }}),.car-{{ $n }} .dots i:nth-child({{ $i + 1 }}){animation-delay:{{ $i === 0 ? 0 : ($i - $n) * 5 }}s}@endforeach
</style>
<div class="car car-{{ $n }}" role="region" aria-roledescription="carousel" aria-label="{{ $label }}">
  <div class="slides">
    @foreach ($slides as $i => $sl)
      <div class="sl" role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} / {{ $n }}: {{ $sl['prog'] }}">
        @include('site._job', ['s' => $sl['s'], 'prog' => $sl['prog']])
        @if ($sl['href'] ?? null)<a class="sl-link" href="{{ $sl['href'] }}">{{ $sl['cta'] ?? $sl['prog'] }}</a>@endif
      </div>
    @endforeach
  </div>
  <div class="dots" aria-hidden="true">@foreach ($slides as $_)<i></i>@endforeach</div>
</div>
@endif
