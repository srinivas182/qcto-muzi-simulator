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
  .band .w{align-items:start}
  form.demo{display:grid;grid-template-columns:1fr 1fr;gap:12px;background:#fff;color:#14161f;border-radius:16px;padding:20px;max-width:560px;width:100%}
  form.demo label{display:flex;flex-direction:column;gap:4px;font-size:14px;font-weight:600}
  form.demo .full{grid-column:1/-1} form.demo .chk{flex-direction:row;align-items:flex-start;gap:8px;font-weight:400}
  form.demo input,form.demo textarea{font:inherit;font-weight:400;border:1px solid #cfd3e0;border-radius:10px;padding:10px 12px}
  form.demo button{grid-column:1/-1;justify-self:start}
  form.demo .hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
  @media (max-width:640px){form.demo{grid-template-columns:1fr}}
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

<section class="band" id="demo"><div class="w">
  <div><h2>See it with your own programme</h2><p>A 30-minute walk-through with your team, on your phones. Tell us how to reach you and we will set a time.</p>
    @if ($whatsapp)<p><a class="btn btn-o btn-sm" href="https://wa.me/{{ $whatsapp }}" rel="noopener">Or WhatsApp us</a></p>@endif
  </div>
  <form class="demo" method="post" action="/demo">
    <input type="hidden" name="t" value="{{ $form_t }}">
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <label>Your name<input name="name" required minlength="2" maxlength="120" autocomplete="name"></label>
    <label>Academy or company<input name="academy" required minlength="2" maxlength="160" autocomplete="organization"></label>
    <label>Work email<input name="email" type="email" required maxlength="190" autocomplete="email"></label>
    <label>Mobile (optional)<input name="phone" type="tel" maxlength="30" autocomplete="tel"></label>
    <label>Learners a year (optional)<input name="learners" type="number" min="1" max="100000" inputmode="numeric"></label>
    <label class="full">Anything we should know (optional)<textarea name="message" rows="3" maxlength="1000"></textarea></label>
    <label class="full chk"><input type="checkbox" name="consent" value="1" required> We may use these details to contact you about a demo (POPIA).</label>
    <button class="btn btn-a" type="submit">Book a demo</button>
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
