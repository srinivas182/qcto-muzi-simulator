{{-- LP-1b: "your own numbers": the admin time the visitor tells us about, added up. No saving is claimed. --}}
@extends('platform.layout')
@section('title', 'Your own numbers | '.$name)
@section('description', 'Add up the time your team spends on registers, evidence and reports, from your own numbers.')
@section('page', 'numbers')
@section('main')
<section class="phero" style="padding-bottom:70px"><div class="w" style="grid-template-columns:1fr"><div><span class="kick">Your own numbers</span><h1>How much time does admin take?</h1>
<p class="lead">Put in your own numbers and see the time your team spends on registers, evidence and reports in a year. We never fill in numbers for you.</p></div></div></section>
@if ($result)
<section class="sec" id="result" style="padding-bottom:0"><div class="w">
  <div class="totals">
    <div><b>{{ number_format($result['year'], 0, '.', ' ') }}</b><span>hours a year on admin</span></div>
    <div><b>{{ number_format($result['weeks'], 1, '.', ' ') }}</b><span>40-hour working weeks</span></div>
    <div><b>{{ number_format($result['per_learner'], 1, '.', ' ') }}</b><span>hours for each learner</span></div>
  </div>
  <p class="sample" style="margin-top:14px">How it is worked out: {{ $result['hours'] }} hours a week × {{ \App\Sites\PlatformTools::WEEKS }} working weeks = {{ number_format($result['year'], 0, '.', ' ') }} hours; ÷ 40 for working weeks; ÷ {{ number_format($result['learners'], 0, '.', ' ') }} learners for each learner. Your own numbers, nothing added.</p>
  <h2 class="h2" style="font-size:clamp(26px,3vw,38px);margin-top:56px">Where the platform takes that work on.</h2>
  <ul class="ticks" style="max-width:760px"><li>Registers: learners check in on their own device; the register builds itself</li><li>Evidence: filed on each learner’s record, by module, as it happens</li><li>Logbooks: mentors sign on their phone; unsigned ones are listed</li><li>Reports and tranches: what each tranche still needs, learner by learner</li></ul>
  <p class="lead" style="margin-top:24px;font-size:18px">How much of that time comes back depends on how you work today. In a demo we go through it with your own numbers.</p>
</div></section>
@endif
<section class="sec"><div class="w"><h2 class="h2" style="font-size:clamp(26px,3vw,38px)">{{ $result ? 'Change your numbers' : 'Your numbers' }}</h2>
@include('platform._numbers-form', ['result' => $result])
</div></section>
@endsection
