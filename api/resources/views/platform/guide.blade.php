{{-- LP-1c: one guide. --}}
@extends('platform.layout')
@section('title', $guide['title'].' | '.$name)
@section('description', $guide['short'])
@section('page', 'guides')
@section('css')
.art{max-width:760px}.art h2{font-size:clamp(24px,2.6vw,32px);margin-top:48px}.art p{margin-top:14px;color:#2B2F4C;font-size:18px;line-height:1.7}
.art ul{margin-top:16px;padding-left:22px;display:grid;gap:10px;font-size:17.5px;color:#2B2F4C}.art li::marker{color:var(--brand)}
.src{margin-top:56px;padding:22px 24px;background:var(--mist);border-radius:16px}.src h2{margin-top:0;font-size:20px}.src li a{color:var(--brand);font-weight:600;overflow-wrap:anywhere}
.note{margin-top:20px;font-size:14.5px;color:var(--ink2)}.more{margin-top:70px}
@endsection
@section('main')
<section class="phero" style="padding-bottom:70px"><div class="w" style="grid-template-columns:1fr"><div><span class="kick">Guide {{ $guide['n'] }}</span><h1 style="max-width:20ch">{{ $guide['title'] }}</h1>
<p class="lead">{{ $guide['lead'] }}</p></div></div></section>
<section class="sec" style="padding-top:40px"><div class="w"><article class="art">
@foreach ($guide['sections'] as $s)
  <h2>{{ $s['h'] }}</h2>
  @isset($s['p'])<p>{{ $s['p'] }}</p>@endisset
  @isset($s['list'])<ul>@foreach ($s['list'] as $li)<li>{{ $li }}</li>@endforeach</ul>@endisset
@endforeach
  <div class="src"><h2>Official sources</h2><ul>@foreach ($guide['sources'] as [$label, $url])<li><a href="{{ $url }}" rel="noopener">{{ $label }}</a></li>@endforeach</ul></div>
  <p class="note">General guidance, not legal advice. The QCTO, your SETA and the Information Regulator publish the rules that apply; check their current documents.</p>
</article>
<div class="more"><h2 class="h2" style="font-size:clamp(24px,2.6vw,32px)">More guides</h2>@include('platform._guides')</div>
</div></section>
@endsection
