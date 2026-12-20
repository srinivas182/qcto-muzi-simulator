{{-- W7: the platform's landing page for training providers (bare domain and www.). Server-rendered, no JavaScript. --}}
@php
    $p1 = $brand['primary']; $acc = $brand['accent']; $nav = $brand['nav'];
    $t = fn (string $k, array $r = []) => __("site.{$k}", $r, 'en');
    $initials = mb_strtoupper(mb_substr($name, 0, 1).mb_substr(preg_replace('/^.*?(?=[A-Z][a-z]*$)/u', '', $name) ?: $name, 0, 1));
    $demo = '#demo'; // OB-1: a form on this page (an email link is rewritten by Cloudflare's email protection)
    $title = $name.': workplace simulators for QCTO occupational programmes';
    $desc = 'Learners practise the real job in 3D on their phones, in their own language. Academies get attendance, assessment evidence and reports for QCTO and the SETAs.';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<meta name="description" content="{{ $desc }}">
<meta property="og:type" content="website"><meta property="og:title" content="{{ $title }}"><meta property="og:description" content="{{ $desc }}">
<meta name="theme-color" content="{{ $nav }}">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => $name, 'applicationCategory' => 'EducationalApplication', 'operatingSystem' => 'Web, Android', 'description' => $desc], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@include('site._css', ['layout' => 'clean'])
<style>
  .demo-s{background:var(--n);color:#fff;padding:72px 0;position:relative;overflow:hidden}
  .demo-s::before{content:"";position:absolute;width:520px;height:520px;border-radius:50%;background:var(--p);opacity:.35;filter:blur(90px);top:-220px;right:-160px}
  .demo-s .w{position:relative;display:grid;grid-template-columns:1fr minmax(0,560px);gap:56px;align-items:start}
  .demo-head p{color:rgba(255,255,255,.8);margin-top:12px;font-size:18px}
  .why{list-style:none;padding:0;margin:32px 0 0;display:grid;gap:22px}
  .why li{display:flex;gap:16px;align-items:flex-start}
  .why .ic{flex:none;width:46px;height:46px;border-radius:12px;display:grid;place-items:center;background:rgba(255,255,255,.08);color:var(--a)}
  .why b{display:block;font:700 19px/1.2 var(--hd);color:#fff}.why p{margin-top:6px;font-size:16px;color:rgba(255,255,255,.78)}
  .demo-pts{list-style:none;padding:24px 0 0;margin:28px 0 0;border-top:1px solid rgba(255,255,255,.14);display:flex;flex-wrap:wrap;gap:10px 24px;font-size:15px;color:rgba(255,255,255,.9)}
  .demo-pts li{display:flex;align-items:center;gap:8px}.demo-pts svg{color:var(--a)}
  form.demo{margin-top:0;display:grid;grid-template-columns:1fr 1fr;gap:16px 18px;background:#fff;color:var(--ink);border-radius:18px;padding:32px;max-width:720px;width:100%;text-align:left;box-shadow:0 24px 60px rgba(0,0,0,.28)}
  form.demo label{display:flex;flex-direction:column;gap:6px;font-size:14px;font-weight:600;color:var(--ink)}
  form.demo .opt{font-weight:400;color:var(--ink2);font-size:13px;margin-left:4px}
  form.demo .lt{display:block}
  form.demo .full{grid-column:1/-1}
  form.demo input:not([type=checkbox]),form.demo textarea{font:inherit;font-size:16px;font-weight:400;color:var(--ink);border:1px solid var(--line);border-radius:10px;padding:12px 14px;background:#fff;width:100%}
  form.demo input:not([type=checkbox]):focus,form.demo textarea:focus{outline:none;border-color:var(--p);box-shadow:0 0 0 3px color-mix(in srgb,var(--p) 22%,transparent)}
  form.demo .chk{flex-direction:row;align-items:center;gap:10px;font-weight:400;font-size:14px;color:var(--ink2)}
  form.demo .chk input{width:20px;height:20px;margin:0;flex:none;accent-color:var(--p)}
  form.demo button{justify-content:center;min-height:52px;font-size:17px}
  form.demo .alt{text-align:center;font-size:14px;color:var(--ink2)}
  form.demo .hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
  @media (max-width:960px){.demo-s .w{grid-template-columns:1fr;gap:36px}}
  @media (max-width:640px){form.demo{grid-template-columns:1fr;padding:22px}.demo-s{padding:52px 0}}
</style>
</head>
<body>
<header class="top"><div class="w">
  <a class="brand" href="/"><span class="mono" aria-hidden="true">{{ $initials }}</span><span>{{ $name }}</span></a>
  <nav class="nav" aria-label="Main">
    <a class="hide-s" href="#programmes">Programmes</a>
    <a class="hide-s" href="#how">How it works</a>
    <a class="hide-s" href="#privacy">Privacy</a>
    <a href="{{ $hq }}">Sign in</a>
    @if ($start)<a class="btn btn-o btn-sm hide-s" href="{{ $start }}">{{ $trial_days > 0 ? 'Start free trial' : 'Get started' }}</a>@endif
    <a class="btn btn-a btn-sm" href="{{ $demo }}">Book a demo</a>
  </nav>
</div></header>
<main>
<section class="hero hero-bold"><div class="w">
  <div>
    <h1>Workplace practice for QCTO occupational programmes</h1>
    <p class="lead">Learners do the real job in 3D simulators on their phones, in their own language, before they reach the workplace. Your academy gets the attendance, assessment evidence and reports that QCTO and your SETA ask for.</p>
    <div class="cta">
      @if ($start)<a class="btn btn-a" href="{{ $start }}">{{ $trial_days > 0 ? "Start a free {$trial_days}-day trial" : 'Set up your academy' }}</a>@endif
      @if ($try)<a class="btn {{ $start ? 'btn-o' : 'btn-a' }}" href="{{ $try }}">Try a simulator now</a>@endif
      <a class="btn btn-o" href="{{ $demo }}">Book a demo</a>
    </div>
  </div>
  @if ($stack !== [])
  <div class="stage">@include('site._carousel', ['slides' => $stack, 'label' => 'Programmes'])</div>
  @endif
</div></section>

<section class="facts" aria-label="The platform in numbers"><div class="w">
  <div class="fact"><b>{{ count($programmes) }}</b><span>Services SETA occupational programmes</span></div>
  <div class="fact"><b>{{ $sims }}</b><span>job simulators to practise on</span></div>
  <div class="fact"><b>3</b><span>kinds of practice: workbench, computer and customer conversation</span></div>
  <div class="fact"><b>4</b><span>languages: English, isiZulu, isiXhosa, Afrikaans</span></div>
</div></section>

<section class="sec" id="programmes"><div class="w">
  <div class="head"><h2>Programmes</h2><p class="lead">Each programme follows the QCTO curriculum, with simulators for the tasks learners meet in the workplace module.</p></div>
  <div class="plist">
    @foreach ($programmes as $p)
    <div class="pitem"><span>{{ $p['title'] }}</span><span class="pc">{{ $p['sims'] > 0 ? trans_choice(':n simulator|:n simulators', $p['sims'], ['n' => $p['sims']]) : 'Simulators in production' }}@if (($p['open'] ?? 0) > 0) · {{ trans_choice(':n more job free to try|:n more jobs free to try', $p['open'], ['n' => $p['open']]) }} @endif @if ($p['try'])<a class="ptry" href="{{ $p['try'] }}">Try it, guided</a>@endif</span></div>
    @endforeach
  </div>
</div></section>

<section class="sec sec-mist" id="how"><div class="w">
  <div class="head"><h2>How an academy starts</h2></div>
  <ol class="steps four">
    <li><h3>Choose programmes</h3><p>Pick the programmes you are accredited for and the number of learner seats.</p></li>
    <li><h3>Add classes and learners</h3><p>Import a spreadsheet or share a join link. Learners set up their own accounts.</p></li>
    <li><h3>Learn and practise</h3><p>Short lessons, daily review and 3D simulators. Facilitators run registers with a QR code.</p></li>
    <li><h3>Assess and report</h3><p>Assessors and moderators sign off evidence. Reports are ready for QCTO and your SETA.</p></li>
  </ol>
</div></section>

<section class="sec"><div class="w split">
  <div><h2>Everything an academy runs on</h2><p class="lead" style="margin-top:14px">One platform for learners, facilitators, assessors, moderators and admins, on the web and in an Android app that works on budget phones.</p></div>
  <ul class="ticks">
    @foreach ([
      ['3D job simulators', 'Fix a PC, take a customer call, plan a drone flight, write code that passes tests. Mistakes are safe, and every step gets feedback.'],
      ['Short courses that stick', 'Lessons with a presenter and animated explainers, then a daily review built from each learner’s own mistakes.'],
      ['Attendance without paper', 'A rotating QR code per class, with lateness and location flags. Registers export to CSV and PDF.'],
      ['Assessment and moderation', 'Assessors review simulator runs and workplace evidence; moderators sample and sign off.'],
      ['Reports and a Monday email', 'Progress, hardest steps and attendance per class and learner, emailed to your team every week.'],
      ['Your own website', 'A branded academy site with programmes, a free simulator taster and online applications.'],
    ] as [$h, $txt])
    <li><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6"/></svg><div><b>{{ $h }}</b><p>{{ $txt }}</p></div></li>
    @endforeach
  </ul>
</div></section>

<section class="sec sec-mist" id="privacy"><div class="w split">
  <div><h2>Built for POPIA</h2><p class="lead" style="margin-top:14px">Learner data belongs to the academy, and it is treated that way.</p></div>
  <ul class="ticks">
    @foreach ([
      ['Each academy’s data stays separate', 'Database row-level security keeps every academy apart, and it is tested on every change.'],
      ['ID numbers are encrypted', 'Only the last four digits are ever shown, and they never appear in exports or emails.'],
      ['Consent and an audit log', 'Consent is recorded per learner, and sensitive actions are logged.'],
      ['No face recognition', 'Attendance selfies are optional, kept only with consent and deleted on a timer.'],
    ] as [$h, $txt])
    <li><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6z"/></svg><div><b>{{ $h }}</b><p>{{ $txt }}</p></div></li>
    @endforeach
  </ul>
</div></section>

<section class="demo-s" id="demo"><div class="w">
  <div class="demo-head">
    <h2>See it with your own programme</h2>
    <p>A 30-minute walk-through with your team, on your own phones. Here is what changes for each of you.</p>
    <ul class="why">
      <li><span class="ic" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6"/></svg></span>
        <div><b>Training providers</b><p>Every class runs apply to exit in one place: QCTO and SETA reports, the MICT exit pack and NLRD sheet built from your records, not retyped.</p></div></li>
      <li><span class="ic" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 21s-7-6.1-7-11.5A7 7 0 0 1 19 9.5C19 14.9 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg></span>
        <div><b>Training centres</b><p>Attendance with location check-in, assessor and moderator desks, and evidence filed as it happens, so the verifier's visit is a check, not a scramble.</p></div></li>
      <li><span class="ic" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg></span>
        <div><b>Learners</b><p>They practise the real job in 3D on their phones, in their own language, and arrive at the workplace already knowing what to do.</p></div></li>
    </ul>
    <ul class="demo-pts">
      <li><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6"/></svg>30 minutes, online</li>
      <li><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6"/></svg>Your programme and SETA</li>
      <li><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6"/></svg>No obligation</li>
    </ul>
  </div>
  <form class="demo" method="post" action="/demo">
    <input type="hidden" name="t" value="{{ $form_t }}">
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <label>Your name<input name="name" required minlength="2" maxlength="120" autocomplete="name"></label>
    <label>Academy or company<input name="academy" required minlength="2" maxlength="160" autocomplete="organization"></label>
    <label>Work email<input name="email" type="email" required maxlength="190" autocomplete="email"></label>
    <label><span class="lt">Mobile <span class="opt">optional</span></span><input name="phone" type="tel" maxlength="30" autocomplete="tel" placeholder="082 123 4567"></label>
    <label><span class="lt">Learners a year <span class="opt">optional</span></span><input name="learners" type="number" min="1" max="100000" inputmode="numeric" placeholder="e.g. 60"></label>
    <label class="full"><span class="lt">Anything we should know <span class="opt">optional</span></span><textarea name="message" rows="3" maxlength="1000" placeholder="Programmes you run, your SETA, timing"></textarea></label>
    <label class="full chk"><input type="checkbox" name="consent" value="1" required><span>We may use these details to contact you about a demo (POPIA). We never share them.</span></label>
    <button class="btn btn-a full" type="submit">Book my demo</button>
    @if ($whatsapp)<p class="full alt">Prefer WhatsApp? <a href="https://wa.me/{{ $whatsapp }}" rel="noopener">Message us</a></p>@endif
  </form>
</div></section>
</main>
<footer class="foot"><div class="w">
  <div class="cols">
    <div><div class="brand"><span class="mono" aria-hidden="true">{{ $initials }}</span><span>{{ $name }}</span></div><p>Workplace simulators and short courses for QCTO occupational programmes.</p></div>
    <div><h3>Explore</h3><ul><li><a href="#programmes">Programmes</a></li><li><a href="#how">How it works</a></li><li><a href="#privacy">Privacy</a></li>@if ($try)<li><a href="{{ $try }}">Try a simulator</a></li>@endif</ul></div>
    <div><h3>Contact</h3><ul><li><a href="#demo">Book a demo</a></li>@if ($email)<li><!--email_off--><a href="mailto:{{ $email }}">{{ $email }}</a><!--/email_off--></li>@endif @if ($whatsapp)<li><a href="https://wa.me/{{ $whatsapp }}" rel="noopener">WhatsApp</a></li>@endif<li><a href="{{ $hq }}">Sign in</a></li></ul></div>
  </div>
  <div class="base">
    <span>© {{ date('Y') }} {{ $name }}</span>
    <a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">Developed and Maintained by Mayura Consultancy Services</a>
  </div>
</div></footer>
</body>
</html>
