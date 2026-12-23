{{-- W7: the academy website's frame. Inline CSS, no JavaScript. The MCS footer is locked: no setting changes it. --}}
@php
    $layout = $site['layout'] ?? 'bold';
    $themed = in_array($layout, \App\Sites\ProviderSite::THEMES, true); // WT-1: a photo-led design with its own type and styles
    $p1 = $b['primary']; $acc = $b['accent']; $nav = $b['nav'];
    $c = $site['contact'] ?? [];
    $wa = preg_replace('/\D/', '', (string) ($c['whatsapp'] ?? ''));
    $wa = str_starts_with($wa, '0') ? '27'.substr($wa, 1) : (strlen($wa) === 9 ? '27'.$wa : $wa); // 20 Dec 2026: wa.me needs the country code
    if ($wa !== '' && str_starts_with($wa, '0')) { $wa = '27'.substr($wa, 1); }
    $initials = mb_strtoupper(collect(preg_split('/\s+/', trim($b['display_name'])) ?: [])->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode(''));
    $langHref = fn (string $code) => $path.($code === $default ? '' : (str_contains($path, '?') ? '&' : '?').'lang='.$code);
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
<meta property="og:site_name" content="{{ $b['display_name'] }}">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $base }}{{ $path }}">
@if (!empty($site['hero']['image_url']))<meta property="og:image" content="{{ $base }}{{ $site['hero']['image_url'] }}">@endif
<meta name="theme-color" content="{{ $nav }}">
@if ($preview)<meta name="robots" content="noindex">@endif
@foreach ($langs as $code => $name)<link rel="alternate" hreflang="{{ $code }}" href="{{ $base }}{{ $langHref($code) }}">@endforeach
@yield('jsonld')
@include('site._css', ['layout' => $layout, 'lean' => $themed && ($bodyClass ?? '') === 'is-home'])
@if ($themed)@include('site.themes._base')@include('site.themes.'.$layout.'._css')@endif
</head>
<body class="t-{{ $layout }}{{ $themed ? ' themed' : '' }}{{ ($bodyClass ?? '') !== '' ? ' '.$bodyClass : '' }}">
@if ($preview)<div class="pv" role="note">Preview: only you can see this until you publish. {{-- OB-8 --}}{{ $t('builder_note') }}</div>@endif
<header class="top"><div class="w">
  <a class="brand" href="{{ $u('/') }}">@if ($b['logo_url'])<img src="{{ $b['logo_url'] }}" alt="">@else<span class="mono" aria-hidden="true">{{ $initials }}</span>@endif<span>{{ $b['display_name'] }}</span></a>
  <nav class="nav" aria-label="Main">
    <a class="hide-s" href="{{ $u('/#programmes') }}">{{ $t('nav_programmes') }}</a>
    @if ($themed)
    <a class="hide-s" href="{{ $u('/employers') }}">{{ $t('th_nav_employers') }}</a>
    <a class="hide-s" href="{{ $u('/#funding') }}">{{ $t('th_nav_funding') }}</a>
    <a class="hide-s" href="{{ $u('/about') }}">{{ $t('nav_about') }}</a>
    @else
    <a class="hide-s" href="{{ $u('/#how') }}">{{ $t('nav_how') }}</a>
    @endif
    <a class="hide-s" href="{{ $u('/#questions') }}">{{ $t('nav_faq') }}</a>
    <a href="/sign-in">{{ $t('nav_sign_in') }}</a>
    <a class="btn btn-a btn-sm" href="{{ $u('/apply') }}">{{ $t('nav_apply') }}</a>
  </nav>
</div></header>
<main>
@yield('main')
</main>
@if ($wa !== '')<a class="wa" href="https://wa.me/{{ $wa }}" rel="noopener" aria-label="{{ $t('chat_whatsapp') }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.7-1.4.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2s.2-1.1.1-1.2l-.4-.3Z"/></svg><span>{{ $t('chat_whatsapp') }}</span></a>@endif
<footer class="foot"><div class="w">
  <div class="cols">
    <div>
      <div class="brand">@if ($b['logo_url'])<img src="{{ $b['logo_url'] }}" alt="">@else<span class="mono" aria-hidden="true">{{ $initials }}</span>@endif<span>{{ $b['display_name'] }}</span></div>
      @if ($site['hero']['subline'] ?? '')<p>{{ $site['hero']['subline'] }}</p>@endif
    </div>
    <div><h3>{{ $t('footer_explore') }}</h3><ul>
      <li><a href="{{ $u('/#programmes') }}">{{ $t('nav_programmes') }}</a></li>
      @if ($site['try'] ?? false)<li><a href="/try{{ $L === $default ? '' : '?lang='.$L }}">{{ $t('try_short') }}</a></li>@endif
      <li><a href="{{ $u('/apply') }}">{{ $t('nav_apply') }}</a></li>
      <li><a href="{{ $u('/employers') }}">{{ $t('th_nav_employers') }}</a></li>
      <li><a href="{{ $u('/about') }}">{{ $t('nav_about') }}</a></li>
      <li><a href="/sign-in">{{ $t('nav_sign_in') }}</a></li>
    </ul></div>
    @if (($c['phone'] ?? '') || ($c['email'] ?? '') || $wa !== '')
    <div><h3>{{ $t('contact_title') }}</h3><ul>
      @if ($c['phone'] ?? '')<li><a href="tel:{{ preg_replace('/\s/', '', $c['phone']) }}">{{ $c['phone'] }}</a></li>@endif
      @if ($c['email'] ?? '')<li><a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a></li>@endif
      @if ($wa !== '')<li><a href="https://wa.me/{{ $wa }}" rel="noopener">{{ $t('chat_whatsapp') }}</a></li>@endif
    </ul></div>
    @endif
    @if (($c['address'] ?? '') || ($c['hours'] ?? ''))
    <div><h3>{{ $t('footer_visit') }}</h3><ul>
      @if ($c['address'] ?? '')<li>{{ $c['address'] }}</li><li><a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($c['address']) }}" rel="noopener">{{ $t('map') }}</a></li>@endif
      @if ($c['hours'] ?? '')<li>{{ $c['hours'] }}</li>@endif
    </ul></div>
    @endif
  </div>
  <div class="base">
    <span>© {{ date('Y') }} {{ $b['display_name'] }}</span>
    <nav class="lang" aria-label="{{ $t('language') }}">@foreach ($langs as $code => $name)<a href="{{ $langHref($code) }}" @if ($code === $L) aria-current="true" @endif>{{ $name }}</a>@endforeach</nav>
    <nav class="legal" aria-label="{{ $t('privacy_link') }}"><a href="/terms">{{ $t('terms_link') }}</a> · <a href="/privacy">{{ $t('privacy_link') }}</a></nav>
    <a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">Developed and Maintained by Mayura Consultancy Services</a>
  </div>
</div></footer>
</body>
</html>
