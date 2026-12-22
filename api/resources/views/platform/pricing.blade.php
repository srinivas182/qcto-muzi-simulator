{{-- LP-1a: generated from the approved v4 preview, then edited by hand. --}}
@extends('platform.layout')
@section('title', 'Pricing | Julo Code Simulators')
@section('page', 'pricing')
@section('css')
.how{display:grid;grid-template-columns:repeat(3,1fr);gap:18px;margin-top:50px}
.hw{border:1px solid var(--line);border-radius:20px;padding:30px}.hw b{font:700 44px/1 Bricolage;color:var(--brand)}.hw h3{font-size:22px;margin-top:14px}.hw p{color:var(--ink2);margin-top:8px}
.calc{background:var(--night);color:#fff;border-radius:22px;padding:34px}.calc h3{font-size:24px}
.row{display:grid;grid-template-columns:1fr auto;gap:14px;padding:14px 0;border-top:1px solid rgba(255,255,255,.14);align-items:center}.row span{color:#C9C8E6}
.stepper{display:flex;align-items:center;gap:10px}.stepper i{width:32px;height:32px;border-radius:8px;border:1px solid rgba(255,255,255,.3);display:grid;place-items:center;font-style:normal}
.tot{display:flex;justify-content:space-between;align-items:end;margin-top:16px}.tot b{font:700 34px Bricolage}
.inc{display:grid;grid-template-columns:repeat(3,1fr);gap:0 40px;margin-top:40px}.inc h4{font-size:18px;margin:26px 0 8px;color:var(--brand)}
.faq details{border-top:1px solid var(--line);padding:20px 0}.faq summary{font-weight:600;font-size:18px;cursor:pointer}.faq p{color:var(--ink2);margin-top:8px}
@@media(max-width:980px){.how,.inc{grid-template-columns:1fr}}
@endsection
@section('main')
<section class="phero"><div class="w"><div><span class="kick" style="color:var(--gold)">Pricing</span><h1>Pay per programme, per learner seat.</h1><p class="lead">Start with one programme and one class. Add seats and programmes when your next intake starts. Everything an academy runs on is included.</p>
<div class="cta">@if ($start)<a class="btn b-gold" href="{{ $start }}">{{ $trial_cta }}</a>@endif<a class="btn b-line" href="#demo">Book a Demo</a></div></div><div class="pic"><img src="/site-defaults/photos/business-women.jpg" loading="lazy" decoding="async" alt=""></div></div></section>
<section class="sec"><div class="w"><span class="kick">How it works</span><h2 class="h2">Three simple parts.</h2><div class="how">
<div class="hw"><b>1</b><h3>Choose programmes</h3><p>Only the QCTO programmes you are accredited for.</p></div>
<div class="hw"><b>2</b><h3>Choose learner seats</h3><p>One seat per learner, for 12 months at a time.</p></div>
<div class="hw"><b>3</b><h3>Pay by EFT or online</h3><p>Your invoice shows every seat and centre, with VAT.</p></div></div></div></section>
<section class="sec"><div class="w"><span class="kick">Included with every seat</span><h2 class="h2">Everything an academy runs on.</h2><div class="inc"><div><h4>Grow</h4><ul class="ticks"><li>Your branded academy website</li><li>Online applications with ID reading</li><li>Interviews and learnership openings</li></ul></div><div><h4>Deliver</h4><ul class="ticks"><li>Classes across all your centres</li><li>Device attendance and live classroom</li><li>Lessons, simulators and quizzes</li></ul></div><div><h4>Prove and get paid</h4><ul class="ticks"><li>Assessment, moderation and EISA readiness</li><li>SETA projects, companies and stipends</li><li>Contracts signed on a phone</li></ul></div></div></div></section>
<section class="sec mist" style="padding-top:80px"><div class="w split" style="align-items:start"><h2 class="h2">Questions about pricing.</h2><div class="faq">
<details open><summary>Is there a free trial?</summary><p>@if ($start && $trial_days > 0)Yes, {{ $trial_days }} days with your own programmes and a small class.@else Book a demo and we will set one up with your programmes.@endif</p></details><details><summary>Can I add seats later?</summary><p>Yes, at any time. Seats added during the year are priced for the months left until your renewal.</p></details>
<details><summary>Is the website included?</summary><p>Yes. Every academy gets its own branded website, live on day one.</p></details></div></div></section>
@endsection
