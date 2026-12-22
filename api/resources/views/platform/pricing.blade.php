{{-- LP-1a: generated from the approved v4 preview, then edited by hand. --}}
@extends('platform.layout')
@section('title', 'Pricing | Julo Code Simulators')
@section('page', 'pricing')
@section('css')
.how{display:grid;grid-template-columns:repeat(3,1fr);gap:18px;margin-top:50px}
.hw{border:1px solid var(--line);border-radius:20px;padding:30px}.hw b{font:700 44px/1 Bricolage;color:var(--brand)}.hw h3{font-size:22px;margin-top:14px}.hw p{color:var(--ink2);margin-top:8px}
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
@if ($published)
<section class="sec mist" id="price"><div class="w"><span class="kick">Your price</span><h2 class="h2">See your exact price.</h2>
<p class="lead" style="margin-top:16px">Choose your programmes, seats and centres. The price comes from the same price list you pay at sign-up, with VAT.</p>
<div class="pcalc">
<form method="get" action="/pricing#price">
  <div class="row"><span><b>Training centres</b><small>A centre plan each, for 12 months</small></span><input type="number" name="centres" min="1" max="50" inputmode="numeric" value="{{ $calc['centres'] ?? 1 }}" aria-label="Training centres"></div>
  @foreach ($priced as $p)
  <div class="row"><span><b>{{ $p['title'] }}</b><small>From {{ \App\Sites\PlatformTools::rand($p['from_cents']) }} a seat a year @if ($p['min'] > 1)· at least {{ $p['min'] }} seats @endif</small></span>
    <input type="number" name="seats[{{ $p['code'] }}]" min="0" max="10000" inputmode="numeric" value="{{ $calc['seats'][$p['code']] ?? '' }}" placeholder="0" aria-label="Seats for {{ $p['title'] }}"></div>
  @endforeach
  <button class="btn b-brand" type="submit" style="margin-top:12px">See My Price</button>
</form>
<div class="bill" aria-live="polite">
@if ($calc && $calc['error'])
  <p class="err">{{ $calc['error'] }}</p>
@elseif ($calc && $calc['quote'])
  <table>@foreach ($calc['quote']['lines'] as $l)<tr><td>{{ $l['description'] }}</td><td>{{ \App\Sites\PlatformTools::rand($l['amount_cents']) }}</td></tr>@endforeach
  <tr><td>Before VAT</td><td>{{ \App\Sites\PlatformTools::rand($calc['quote']['subtotal_cents']) }}</td></tr>
  <tr><td>VAT ({{ rtrim(rtrim(number_format($calc['quote']['vat_rate'], 2), '0'), '.') }}%)</td><td>{{ \App\Sites\PlatformTools::rand($calc['quote']['vat_cents']) }}</td></tr>
  <tr class="tot"><td>Total for 12 months</td><td>{{ \App\Sites\PlatformTools::rand($calc['quote']['total_cents']) }}</td></tr></table>
  <p>Prices from HQ’s current price list. Your invoice at sign-up shows the same lines.</p>
  @if ($start)<a class="btn b-gold" href="{{ $start }}" style="margin-top:18px">{{ $trial_cta }}</a>@endif
@else
  <h3 style="font-size:24px">Your price appears here.</h3><p>Add seats for the programmes you are accredited for, and the number of centres.</p>
@endif
</div></div></div></section>
@endif
<section class="sec"><div class="w"><span class="kick">Included with every seat</span><h2 class="h2">Everything an academy runs on.</h2><div class="inc"><div><h4>Grow</h4><ul class="ticks"><li>Your branded academy website</li><li>Online applications with ID reading</li><li>Interviews and learnership openings</li></ul></div><div><h4>Deliver</h4><ul class="ticks"><li>Classes across all your centres</li><li>Device attendance and live classroom</li><li>Lessons, simulators and quizzes</li></ul></div><div><h4>Prove and get paid</h4><ul class="ticks"><li>Assessment, moderation and EISA readiness</li><li>SETA projects, companies and stipends</li><li>Contracts signed on a phone</li></ul></div></div></div></section>
<section class="sec mist" style="padding-top:80px"><div class="w split" style="align-items:start"><h2 class="h2">Questions about pricing.</h2><div class="faq">
<details open><summary>Is there a free trial?</summary><p>@if ($start && $trial_days > 0)Yes, {{ $trial_days }} days with your own programmes and a small class.@else Book a demo and we will set one up with your programmes.@endif</p></details><details><summary>Can I add seats later?</summary><p>Yes, at any time. Seats added during the year are priced for the months left until your renewal.</p></details>
<details><summary>Is the website included?</summary><p>Yes. Every academy gets its own branded website, live on day one.</p></details></div></div></section>
@endsection
