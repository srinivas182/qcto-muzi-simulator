@php
  $copy = [
    'en' => ['title' => ':name: website coming soon', 'lead' => ":name's website is not published yet.", 'body' => 'Applications open here as soon as the academy publishes its website. Learners and staff of :name can sign in now.', 'signin' => 'Sign in'],
    'af' => ['title' => ':name: webwerf kom binnekort', 'lead' => ':name se webwerf is nog nie gepubliseer nie.', 'body' => 'Aansoeke open hier sodra die akademie sy webwerf publiseer. Leerders en personeel van :name kan nou aanmeld.', 'signin' => 'Meld aan'],
    'zu' => ['title' => ':name: iwebhusayithi izofika maduze', 'lead' => 'Iwebhusayithi ye-:name ayikashicilelwa.', 'body' => 'Izicelo zivulwa lapha uma i-akhademi ishicilela iwebhusayithi yayo. Abafundi nabasebenzi be-:name bangangena manje.', 'signin' => 'Ngena'],
    'xh' => ['title' => ':name: iwebhusayithi iza kufika kungekudala', 'lead' => 'Iwebhusayithi ye-:name ayikapapashwa.', 'body' => 'Izicelo zivulwa apha xa i-akhademi ipapasha iwebhusayithi yayo. Abafundi nabasebenzi be-:name banokungena ngoku.', 'signin' => 'Ngena'],
  ][$locale] ?? null;
  $c = fn (string $k) => str_replace(':name', $brand['display_name'], $copy[$k]);
  $primary = preg_match('/^#[0-9a-fA-F]{6}$/', $brand['primary']) ? $brand['primary'] : '#4338CA';
@endphp
<!doctype html>
<html lang="{{ $locale }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><title>{{ $c('title') }}</title>
<style>
  *{box-sizing:border-box} body{margin:0;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#1b1d29;background:#f6f7fb;min-height:100vh;display:flex;flex-direction:column}
  main{flex:1;display:flex;align-items:center;justify-content:center;padding:32px 20px}
  .card{max-width:520px;width:100%;background:#fff;border:1px solid #e3e5ee;border-radius:18px;padding:36px 32px;text-align:center}
  .logo{max-height:64px;max-width:220px;margin:0 auto 18px;display:block}
  .mark{width:56px;height:56px;border-radius:14px;margin:0 auto 18px;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:24px;background:{{ $primary }}}
  h1{font-size:22px;margin:0 0 10px} p{color:#4a4e60;line-height:1.55;margin:0 0 14px}
  .btn{display:inline-block;margin-top:8px;background:{{ $primary }};color:#fff;text-decoration:none;font-weight:600;padding:12px 22px;border-radius:12px}
  footer{text-align:center;padding:18px;font-size:13px} footer a{color:#626679}
</style></head>
<body>
<main><div class="card">
  @if ($brand['logo_url'])<img class="logo" src="{{ $brand['logo_url'] }}" alt="{{ $brand['display_name'] }}">@else<div class="mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($brand['display_name'], 0, 1)) }}</div>@endif
  <h1>{{ $c('lead') }}</h1>
  <p>{{ $c('body') }}</p>
  <a class="btn" href="/sign-in">{{ $c('signin') }}</a>
</div></main>
<footer><p><a href="/terms">Terms of Use</a> · <a href="/privacy">POPIA notice</a></p><a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">Developed and Maintained by Mayura Consultancy Services</a></footer>
</body></html>
