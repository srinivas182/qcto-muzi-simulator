{{-- LP-1b: the site-visit self-check and its result. --}}
@extends('platform.layout')
@section('title', 'Site-visit self-check | '.$name)
@section('description', 'Ten quick questions to see if you are ready for your next QCTO or SETA site visit, with a list of what to fix.')
@section('page', 'check')
@section('main')
<section class="phero" style="padding-bottom:70px"><div class="w" style="grid-template-columns:1fr"><div><span class="kick">Self-check</span><h1>Are you ready for your next site visit?</h1>
<p class="lead">Ten quick questions. You get a score and a list of what to fix, whether or not you use the platform.</p></div></div></section>
@if ($result)
<section class="sec" id="result" style="padding-bottom:0"><div class="w"><div class="score">
  <div class="ring" style="--p:{{ $result['score'] * 10 }}"><b>{{ $result['score'] }}<small>/10</small></b></div>
  <div><h2 class="h2" style="font-size:clamp(28px,3.4vw,44px)">@if ($result['score'] >= 9) You look ready. @elseif ($result['score'] >= 6) Close. A few gaps to close. @else Some gaps to close before your visit. @endif</h2>
  <p class="lead" style="margin-top:12px">@if ($result['gaps'] === []) Every answer was yes. Keep the evidence where a verifier can follow it. @else {{ count($result['gaps']) }} {{ count($result['gaps']) === 1 ? 'thing' : 'things' }} to fix, most important first. @endif</p></div>
</div>
@if ($result['gaps'] !== [])
<ol class="gaps">@foreach ($result['gaps'] as $g)<li><b>{{ $g['q'] }}</b><span>{{ $g['fix'] }}</span></li>@endforeach</ol>
<p class="lead" style="margin-top:30px;font-size:18px">On the platform, attendance, evidence, sign-offs, logbooks and consent are kept on each learner’s record as they happen. <a href="/training-providers" style="color:var(--brand);font-weight:600">See how</a>.</p>
@endif
</div></section>
@endif
<section class="sec"><div class="w"><h2 class="h2" style="font-size:clamp(26px,3vw,38px)">{{ $result ? 'Change an answer' : 'Answer yes or no' }}</h2>
@include('platform._check-form', ['answers' => $result['answers'] ?? []])
</div></section>
@endsection
