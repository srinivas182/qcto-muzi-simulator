{{-- LP-1a (Srini, 21 Dec 2026): the platform's own website on the bare domain. Server-rendered, no JavaScript. --}}
@php
    $pages = ['providers' => ['/training-providers', 'For Training Providers'], 'quality' => ['/quality-bodies', 'For Quality Bodies'], 'learners' => ['/learners', 'For Learners'], 'pricing' => ['/pricing', 'Pricing']];
    $current = trim((string) $__env->yieldContent('page'));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title')</title>
<meta name="description" content="@yield('description', 'One platform for QCTO occupational training providers: recruitment, delivery, evidence, SETA projects and compliance, with lessons, workplace simulators and quizzes for learners.')">
<link rel="preload" href="/site-fonts/bricolage-grotesque-700.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/site-fonts/instrument-sans-400.woff2" as="font" type="font/woff2" crossorigin>
<meta name="theme-color" content="#0B0A24">
<style>
@include('platform._css')
.nav .menu{position:relative}.nav .menu summary{list-style:none;cursor:pointer;display:grid;place-items:center;width:40px;height:40px;border-radius:10px;border:1px solid rgba(255,255,255,.25)}.nav .menu summary::-webkit-details-marker{display:none}
.nav .menu .panel{position:absolute;right:0;top:50px;width:min(300px,calc(100vw - 32px));background:#fff;color:var(--ink);border-radius:16px;padding:10px;box-shadow:0 30px 60px -20px rgba(0,0,0,.5);display:grid}
.nav .menu .panel a{padding:12px 14px;border-radius:10px;font-size:16px;font-weight:600}.nav .menu .panel a[aria-current]{background:var(--mist);color:var(--brand)}
.phero .kick{color:var(--gold)}
a:focus-visible,summary:focus-visible,button:focus-visible,input:focus-visible,textarea:focus-visible{outline:3px solid var(--gold);outline-offset:3px}
.demo-s{padding:110px 0 0}.demo-s .w{display:grid;grid-template-columns:.9fr 1.1fr;gap:60px;align-items:start}
.demo-s ul{list-style:none;padding:0;margin-top:24px;display:grid;gap:10px;color:var(--ink2)}.demo-s li::before{content:"✓";color:var(--ok);font-weight:700;margin-right:10px}
form.demo{display:grid;grid-template-columns:1fr 1fr;gap:16px 18px;background:var(--mist);border:1px solid var(--line);border-radius:22px;padding:32px}
form.demo label{display:flex;flex-direction:column;gap:6px;font-size:14.5px;font-weight:600}
form.demo .opt{font-weight:400;color:var(--ink2);font-size:13px;margin-left:4px}
form.demo .full{grid-column:1/-1}
form.demo input:not([type=checkbox]),form.demo textarea{font:inherit;font-size:16px;font-weight:400;color:var(--ink);border:1px solid #CFD1E0;border-radius:10px;padding:12px 14px;background:#fff;width:100%}
form.demo .chk{flex-direction:row;align-items:flex-start;gap:10px;font-weight:400;font-size:14px;color:var(--ink2)}
form.demo .chk input{width:20px;height:20px;margin:2px 0 0;flex:none;accent-color:var(--brand)}
form.demo button{border:0;cursor:pointer;font:inherit;font-weight:600;font-size:17px}
form.demo .alt{text-align:center;font-size:14px;color:var(--ink2)}form.demo .alt a{color:var(--brand);font-weight:600}
form.demo .hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
footer a:hover,.nav .l a:hover{text-decoration:underline}
@@media(max-width:980px){.demo-s{padding:72px 0 0}.demo-s .w{grid-template-columns:1fr;gap:28px}form.demo{grid-template-columns:1fr;padding:22px}}
@@media(min-width:981px){.nav .menu{display:none}}
.qz ol{list-style:none;padding:0;margin:24px 0 0;display:grid;gap:10px;counter-reset:q}
.qz li{counter-increment:q}.qz fieldset{border:1px solid var(--line);border-radius:14px;padding:14px 16px;display:grid;grid-template-columns:1fr auto auto;gap:8px 10px;align-items:center;background:#fff}
.qz legend{float:left;font-weight:600;font-size:15.5px;line-height:1.4}.qz legend::before{content:counter(q) ". ";color:var(--brand2)}
.qz label{position:relative}.qz label input{position:absolute;opacity:0;inset:0}.qz label span{display:inline-flex;min-width:64px;min-height:40px;justify-content:center;align-items:center;border:1.5px solid #CFD1E0;border-radius:10px;font-weight:600;font-size:14.5px;cursor:pointer}
.qz input[value=yes]:checked+span{background:var(--ok);border-color:var(--ok);color:#fff}.qz input[value=no]:checked+span{background:var(--ink);border-color:var(--ink);color:#fff}
.qz input:focus-visible+span{outline:3px solid var(--gold);outline-offset:2px}.qz button{margin-top:22px;border:0;cursor:pointer;font:inherit;font-weight:600}.qz .sample{margin-top:10px}
.nums{display:grid;gap:14px;margin-top:24px;max-width:560px}.nums label{display:grid;gap:6px;font-weight:600;font-size:15px}
.nums input,.pcalc input{font:inherit;font-size:17px;border:1px solid #CFD1E0;border-radius:10px;padding:12px 14px;width:100%;background:#fff;color:var(--ink)}
.nums button,.pcalc button{border:0;cursor:pointer;font:inherit;font-weight:600;justify-self:start}
.score{display:grid;grid-template-columns:auto 1fr;gap:36px;align-items:center}
.ring{width:150px;height:150px;border-radius:50%;background:conic-gradient(var(--brand) calc(var(--p)*1%),var(--line) 0);display:grid;place-items:center}
.ring b{width:118px;height:118px;border-radius:50%;background:#fff;display:grid;place-items:center;font:700 44px Bricolage,sans-serif}.ring small{font-size:18px;color:var(--ink2)}
.ring b{grid-auto-flow:column;align-content:center}
.gaps{margin-top:36px;padding:0;list-style:none;display:grid;gap:12px;counter-reset:g}.gaps li{counter-increment:g;border:1px solid var(--line);border-left:4px solid var(--warn);border-radius:12px;padding:16px 18px;display:grid;gap:6px}
.gaps b::before{content:counter(g) ". ";color:var(--warn)}.gaps span{color:var(--ink2)}
.totals{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}.totals div{background:var(--mist);border-radius:16px;padding:22px}.totals b{display:block;font:700 clamp(32px,4vw,48px)/1.1 Bricolage,sans-serif;color:var(--brand)}.totals span{color:var(--ink2)}
.pcalc{display:grid;grid-template-columns:1fr 1fr;gap:40px;align-items:start;margin-top:40px}
.pcalc>*{min-width:0}.pcalc form{display:grid;gap:10px}.pcalc .row{display:grid;grid-template-columns:1fr 110px;gap:12px;align-items:center;border-bottom:1px solid var(--line);padding:8px 0}.pcalc .row span{font-size:15px}.pcalc .row small{display:block;color:var(--ink2);font-size:13px}
.pcalc .bill{background:var(--night);color:#fff;border-radius:20px;padding:28px;overflow-wrap:anywhere}.pcalc .bill table{width:100%;border-collapse:collapse;font-size:14.5px}.pcalc .bill td{padding:9px 0;border-bottom:1px solid rgba(255,255,255,.12);vertical-align:top}.pcalc .bill td:last-child{text-align:right;white-space:nowrap;padding-left:12px}
.pcalc .bill .tot td{font:700 22px Bricolage,sans-serif;border:0;padding-top:16px}.pcalc .bill p{color:#C9C8E6;font-size:14px;margin-top:10px}.pcalc .err{background:#FCEFDF;color:#7A4A12;border-radius:12px;padding:14px 16px;font-weight:600}
@@media(max-width:980px){.pcalc .bill{padding:22px 18px}.pcalc .row{grid-template-columns:1fr 90px}.score{grid-template-columns:1fr;gap:20px}.totals{grid-template-columns:1fr}.pcalc{grid-template-columns:1fr}.qz fieldset{grid-template-columns:1fr 1fr}.qz legend{grid-column:1/-1;margin-bottom:4px}.qz label span{width:100%}}
.guides{display:grid;grid-template-columns:repeat(3,1fr);gap:18px;margin-top:44px}.g{border-radius:18px;overflow:hidden;background:#fff;border:1px solid var(--line)}.g .c{height:130px;display:grid;place-items:center;font:700 44px Bricolage;color:#fff}.g .t{padding:20px}.g h3{font-size:19px}.g p{color:var(--ink2);font-size:14.5px;margin-top:6px}
.g{display:block;color:inherit;transition:none}.g:hover h3{color:var(--brand)}
@@media(max-width:980px){.guides{grid-template-columns:1fr}}
.askb{position:fixed;right:20px;bottom:20px;z-index:20;display:inline-flex;gap:8px;align-items:center;background:var(--brand);color:#fff;font-weight:600;padding:12px 18px;border-radius:999px;box-shadow:0 14px 30px -10px rgba(75,69,214,.6)}
@@media print{.askb{display:none}}
@@media(prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important;scroll-behavior:auto!important}}
@yield('css')
</style>
</head>
<body>
<header class="nav"><div class="w"><a class="logo" href="/"><b>{{ $initials }}</b>{{ $name }}</a>
<nav class="l" aria-label="Main">@foreach ($pages as $key => [$href, $label])<a href="{{ $href }}"@if ($current === $key) aria-current="page"@endif>{{ $label }}</a>@endforeach</nav>
<div class="r"><a href="{{ $hq }}">Sign In</a><a class="btn b-gold" href="{{ $__env->hasSection('nodemo') ? '/#demo' : '#demo' }}">Book a Demo</a>
<details class="menu"><summary aria-label="Menu"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></summary>
<div class="panel"><a href="/"@if ($current === 'home') aria-current="page"@endif>Home</a>@foreach ($pages as $key => [$href, $label])<a href="{{ $href }}"@if ($current === $key) aria-current="page"@endif>{{ $label }}</a>@endforeach<a href="{{ $hq }}">Sign In</a></div></details></div></div></header>
<main>
@yield('main')
@unless ($__env->hasSection('nodemo'))
<section class="w"><div class="final"><div><h2 class="h2" style="max-width:17ch">See your own academy on it.</h2><p class="lead" style="margin-top:16px">A 30-minute walk-through with your team, set up with your programmes and centres.</p></div>
<div style="display:grid;gap:12px"><a class="btn b-gold" href="#demo">Book a Demo</a>@if ($start)<a class="btn b-line" href="{{ $start }}">{{ $trial_cta }}</a>@endif</div></div></section>
<section class="demo-s" id="demo"><div class="w">
  <div><span class="kick">Book a Demo</span><h2 class="h2">See it with your own programmes.</h2><p class="lead" style="margin-top:16px">Tell us a little about your academy and we will set up a walk-through for your team.</p>
    <ul><li>30 minutes, online</li><li>Your programmes, centres and SETA</li><li>No obligation</li></ul></div>
  <form class="demo" method="post" action="/demo">
    <input type="hidden" name="t" value="{{ $form_t }}">
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <label>Your name<input name="name" required minlength="2" maxlength="120" autocomplete="name"></label>
    <label>Academy or company<input name="academy" required minlength="2" maxlength="160" autocomplete="organization"></label>
    <label>Work email<input name="email" type="email" required maxlength="190" autocomplete="email"></label>
    <label><span>Mobile <span class="opt">optional</span></span><input name="phone" type="tel" maxlength="30" autocomplete="tel" placeholder="082 123 4567"></label>
    <label><span>Learners a year <span class="opt">optional</span></span><input name="learners" type="number" min="1" max="100000" inputmode="numeric" placeholder="e.g. 60"></label>
    <label class="full"><span>Anything we should know <span class="opt">optional</span></span><textarea name="message" rows="3" maxlength="1000" placeholder="Programmes you run, your SETA, timing"></textarea></label>
    <label class="full chk"><input type="checkbox" name="consent" value="1" required><span>We may use these details to contact you about a demo (POPIA). We never share them.</span></label>
    <button class="btn b-brand full" type="submit">Book My Demo</button>
    @if ($whatsapp)<p class="full alt">Prefer WhatsApp? <a href="https://wa.me/{{ $whatsapp }}" rel="noopener">Message us</a></p>@endif
  </form>
</div></section>
@endunless
</main>
@if ($current !== 'ask' && ! $__env->hasSection('nodemo'))<a class="askb" href="/ask"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 21l1.9-5.4A8 8 0 1 1 21 12z"/></svg>Ask Julo</a>@endif
<footer><div class="w"><div class="fc"><div><a class="logo" href="/" style="color:var(--ink)"><b>{{ $initials }}</b>{{ $name }}</a><p style="margin-top:14px;max-width:32ch">The platform for QCTO occupational training providers.</p></div>
<div><h4>Who It's For</h4><p><a href="/training-providers">Training Providers</a></p><p><a href="/quality-bodies">Quality Bodies</a></p><p><a href="/learners">Learners</a></p></div>
<div><h4>Platform</h4><p><a href="/pricing">Pricing</a></p><p><a href="/#programmes">Programmes</a></p><p><a href="/guides">Guides</a></p><p><a href="/ask">Ask Julo</a></p><p><a href="#demo">Book a Demo</a></p><p><a href="{{ $hq }}">Sign In</a></p></div>
<div><h4>Contact</h4>@if ($email)<p><!--email_off--><a href="mailto:{{ $email }}">{{ $email }}</a><!--/email_off--></p>@endif @if ($whatsapp)<p><a href="https://wa.me/{{ $whatsapp }}" rel="noopener">WhatsApp</a></p>@endif<p><a href="/privacy">Privacy (POPIA)</a></p><p><a href="/terms">Terms</a></p><p><a href="/quality-bodies/summary">Quality Bodies Summary</a></p></div></div>
<div class="mcs"><span>© {{ date('Y') }} {{ $name }}</span><a href="https://www.mayuraconsultancy.com" rel="noopener">Developed and Maintained by Mayura Consultancy Services</a></div></div></footer>
</body>
</html>
