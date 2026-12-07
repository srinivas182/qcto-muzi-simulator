{{-- Sprint 10: the public site's frame. Inline CSS, no JavaScript. The MCS footer is locked: no setting changes it. --}}
@php
    $layout = $site['layout'] ?? 'bold';
    $p1 = $b['primary']; $acc = $b['accent']; $nav = $b['nav'];
    $c = $site['contact'] ?? [];
    $wa = preg_replace('/\D/', '', (string) ($c['whatsapp'] ?? ''));
    if ($wa !== '' && str_starts_with($wa, '0')) { $wa = '27'.substr($wa, 1); }
@endphp
<!DOCTYPE html>
<html lang="{{ $L }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ $base }}{{ $path }}">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $base }}{{ $path }}">
@if (!empty($site['hero']['image_url']))<meta property="og:image" content="{{ $base }}{{ $site['hero']['image_url'] }}">@endif
<meta name="theme-color" content="{{ $p1 }}">
@if ($preview)<meta name="robots" content="noindex">@endif
@foreach ($langs as $code => $name)<link rel="alternate" hreflang="{{ $code }}" href="{{ $base }}{{ $path }}{{ $code === $default ? '' : '?lang='.$code }}">@endforeach
@yield('jsonld')
<style>
:root{--p:{{ $p1 }};--a:{{ $acc }};--n:{{ $nav }};--ink:#14181f;--mut:#5b6472;--line:#e3e6eb;--bg:#fff;--card:#fff;--r:10px}
@if ($layout === 'warm'):root{--bg:#fbf6ef;--card:#fffdf9;--line:#eadfce;--r:18px}@endif
*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}
body{margin:0;font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--ink);background:var(--bg)}
a{color:var(--p)}img{max-width:100%;height:auto}
.w{max-width:1080px;margin:0 auto;padding:0 20px}
header.top{background:{{ $layout === 'bold' ? 'var(--n)' : 'var(--card)' }};border-bottom:1px solid var(--line);position:sticky;top:0;z-index:5}
header.top .w{display:flex;align-items:center;gap:16px;min-height:60px;flex-wrap:wrap}
.brand{display:flex;align-items:center;gap:10px;font-weight:700;font-size:18px;text-decoration:none;color:{{ $layout === 'bold' ? '#fff' : 'var(--ink)' }}}
.brand img{height:36px;width:auto}
nav.links{margin-left:auto;display:flex;gap:14px;align-items:center;flex-wrap:wrap}
nav.links a{text-decoration:none;color:{{ $layout === 'bold' ? '#fff' : 'var(--ink)' }};font-weight:500}
.btn{display:inline-block;background:var(--a);color:#fff !important;padding:12px 20px;border-radius:var(--r);text-decoration:none;font-weight:700;border:0;font-size:16px;cursor:pointer}
.btn.ghost{background:transparent;border:2px solid currentColor;color:inherit !important}
.btn.sm{padding:8px 14px}
.hero{background:{{ $layout === 'bold' ? 'var(--p)' : ($layout === 'warm' ? 'linear-gradient(135deg,var(--bg),#f3e6d3)' : 'var(--bg)') }};color:{{ $layout === 'bold' ? '#fff' : 'var(--ink)' }};padding:56px 0}
.hero .w{display:grid;gap:28px;align-items:center}
@media(min-width:820px){.hero .w{grid-template-columns:1.1fr .9fr}}
.hero h1{font-size:clamp(30px,6vw,50px);line-height:1.1;margin:0 0 14px;letter-spacing:-.02em}
.hero p{font-size:19px;margin:0 0 24px;opacity:.92}
.hero img{border-radius:var(--r);display:block}
.hero .art{border-radius:var(--r);background:{{ $layout === 'bold' ? 'rgba(255,255,255,.12)' : 'var(--card)' }};border:1px solid {{ $layout === 'bold' ? 'rgba(255,255,255,.25)' : 'var(--line)' }};padding:22px;display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
.hero .art span{aspect-ratio:1;border-radius:var(--r);display:grid;place-items:center;background:{{ $layout === 'bold' ? 'rgba(255,255,255,.15)' : 'color-mix(in srgb,var(--p) 10%,transparent)' }}}
section{padding:48px 0}
section.alt{background:{{ $layout === 'warm' ? '#f6ecdf' : '#f5f7fa' }}}
h2{font-size:clamp(24px,4vw,32px);margin:0 0 6px;letter-spacing:-.01em}
.sub{color:var(--mut);margin:0 0 24px}
.grid{display:grid;gap:16px;grid-template-columns:repeat(auto-fill,minmax(250px,1fr))}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:20px;display:flex;flex-direction:column;gap:8px}
.card h3{margin:0;font-size:18px}
.card p{margin:0;color:var(--mut)}
.card .more{margin-top:auto;font-weight:600}
.chips{display:flex;gap:6px;flex-wrap:wrap}
.chip{font-size:13px;padding:3px 10px;border-radius:99px;background:color-mix(in srgb,var(--p) 10%,transparent);color:var(--p);font-weight:600}
.ico{width:44px;height:44px;border-radius:12px;display:grid;place-items:center;background:color-mix(in srgb,var(--a) 14%,transparent);color:var(--a)}
.stats{display:flex;gap:28px;flex-wrap:wrap}
.stat b{display:block;font-size:34px;color:var(--p);line-height:1.1}
.stat span{color:var(--mut)}
details{border-bottom:1px solid var(--line);padding:14px 0}
summary{font-weight:600;cursor:pointer}
details p{color:var(--mut);margin:8px 0 0}
.contact{display:grid;gap:8px}
form .f{display:grid;gap:6px;margin-bottom:16px}
label{font-weight:600}
input,select{font:inherit;padding:12px;border:1px solid #b9c0cb;border-radius:8px;width:100%;background:#fff}
.row2{display:grid;gap:0 16px}@media(min-width:640px){.row2{grid-template-columns:1fr 1fr}}
.err{color:#b42318;font-size:14px}
.f.bad input,.f.bad select{border-color:#b42318}
.alert{background:#fef3f2;border:1px solid #fecdca;color:#b42318;padding:12px;border-radius:8px;margin-bottom:16px}
.check{display:flex;gap:10px;align-items:flex-start;font-weight:400}.check input{width:22px;height:22px;flex:none;margin-top:2px}
.hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
.lang{display:flex;gap:10px;flex-wrap:wrap;font-size:14px}
.wa{position:fixed;right:16px;bottom:16px;background:#1f9d55;color:#fff;border-radius:99px;padding:12px 16px;font-weight:700;text-decoration:none;box-shadow:0 4px 14px rgba(0,0,0,.2)}
footer.site{border-top:1px solid var(--line);padding:24px 0 72px;color:var(--mut);font-size:14px}
footer.site .w{display:flex;gap:16px;flex-wrap:wrap;justify-content:space-between}
.mcs{font-weight:600}
@if ($preview).pv{background:#fff4cc;color:#6b4e00;text-align:center;padding:6px;font-size:14px}@endif
</style>
</head>
<body>
@if ($preview)<div class="pv">Preview: only you can see this until you publish.</div>@endif
<header class="top"><div class="w">
  <a class="brand" href="{{ $u('/') }}">@if ($b['logo_url'])<img src="{{ $b['logo_url'] }}" alt="">@endif<span>{{ $b['display_name'] }}</span></a>
  <nav class="links" aria-label="Main">
    <a href="{{ $u('/#programmes') }}">{{ $t('nav_programmes') }}</a>
    <a href="/sign-in">{{ $t('nav_sign_in') }}</a>
    <a class="btn sm" href="{{ $u('/apply') }}">{{ $t('nav_apply') }}</a>
  </nav>
</div></header>
<main>
@yield('main')
</main>
@if ($wa !== '')<a class="wa" href="https://wa.me/{{ $wa }}" rel="noopener">{{ $t('chat_whatsapp') }}</a>@endif
<footer class="site"><div class="w">
  <div>© {{ date('Y') }} {{ $b['display_name'] }}
    <nav class="lang" aria-label="{{ $t('language') }}">@foreach ($langs as $code => $name)<a href="{{ $path }}{{ $code === $default ? '' : (str_contains($path, '?') ? '&' : '?').'lang='.$code }}" @if ($code === $L) aria-current="true" @endif>{{ $name }}</a>@endforeach</nav>
  </div>
  <a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">Developed and Maintained by Mayura Consultancy Services</a>
</div></footer>
</body>
</html>
