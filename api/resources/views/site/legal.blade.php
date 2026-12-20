@php
  // OB-5b: the academy's Terms of Use or POPIA notice, on its own branding (works whether or not its website is published).
  $primary = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $brand['primary']) ? $brand['primary'] : '#4338CA';
  $title = $doc === 'terms' ? 'Terms of Use' : 'POPIA notice (privacy)';
  $other = $doc === 'terms' ? ['/privacy', 'POPIA notice'] : ['/terms', 'Terms of Use'];
@endphp
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} · {{ $brand['display_name'] }}</title>
<style>
  *{box-sizing:border-box} body{margin:0;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#1b1d29;background:#f6f7fb;line-height:1.6}
  header{background:#fff;border-top:4px solid {{ $primary }};border-bottom:1px solid #e3e5ee}
  .bar{max-width:820px;margin:0 auto;padding:14px 20px;display:flex;align-items:center;gap:12px}
  .bar img{max-height:40px;max-width:160px} .mark{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;background:{{ $primary }}}
  .bar b{font-size:16px} .bar a.home{margin-left:auto;color:#4a4e60;font-size:14px;text-decoration:none}
  main{max-width:820px;margin:0 auto;padding:28px 20px 40px}
  h1{font-size:28px;margin:0 0 4px} .meta{color:#626679;font-size:14px;margin:0 0 22px}
  .doc{background:#fff;border:1px solid #e3e5ee;border-radius:16px;padding:28px 32px}
  .doc h2{font-size:18px;margin:26px 0 8px;color:#1b1d29} .doc h2:first-child{margin-top:0}
  .doc p,.doc li{color:#3a4152;font-size:15px} .doc ul{padding-left:20px} .doc a{color:{{ $primary }}}
  .links{display:flex;gap:16px;flex-wrap:wrap;margin-top:18px;font-size:14px} .links a{color:{{ $primary }};font-weight:600}
  footer{text-align:center;padding:18px;font-size:13px} footer a{color:#626679}
  @media print{header,.links{display:none} body{background:#fff} .doc{border:0;padding:0}}
  @media (max-width:600px){.doc{padding:20px 18px} h1{font-size:23px}}
</style></head>
<body>
<header><div class="bar">
  @if ($brand['logo_url'])<img src="{{ $brand['logo_url'] }}" alt="">@else<span class="mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($brand['display_name'], 0, 1)) }}</span>@endif
  <b>{{ $brand['display_name'] }}</b>
  <a class="home" href="/">Home</a>
</div></header>
<main>
  <h1>{{ $title }}</h1>
  <p class="meta">{{ $brand['display_name'] }} · Last updated {{ $updated }}</p>
  <article class="doc">{!! $html !!}</article>
  <p class="links"><a href="{{ $other[0] }}">{{ $other[1] }}</a></p>
</main>
<footer><a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">Developed and Maintained by Mayura Consultancy Services</a></footer>
</body></html>
