@extends('site.layout', ['title' => $b['display_name'].' · '.$site['hero']['headline'], 'description' => $site['hero']['subline'] ?: $site['hero']['headline'], 'path' => '/'])
@php
    $c = $site['contact'];
    $org = array_filter(['@type' => 'EducationalOrganization', 'name' => $b['display_name'], 'url' => $base.'/', 'logo' => $b['logo_url'],
        'telephone' => $c['phone'] ?: null, 'email' => $c['email'] ?: null, 'address' => $c['address'] ?: null]);
    $graph = [$org];
    foreach ($site['list'] as $p) {
        $graph[] = array_filter(['@type' => 'Course', 'name' => $p['title'], 'description' => $p['pitch'] ?: $p['summary'], 'url' => $base.'/programmes/'.$p['slug'],
            'provider' => ['@type' => 'EducationalOrganization', 'name' => $b['display_name']], 'inLanguage' => 'en-ZA']);
    }
    if ($site['faqs'] !== []) {
        $graph[] = ['@type' => 'FAQPage', 'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']]], $site['faqs'])];
    }
    $sims = $site['show_simulators'] ? collect($site['list'])->flatMap(fn ($p) => array_map(fn ($s) => $s + ['programme' => $p['title']], array_slice($p['simulators'], 0, 2)))->take(6) : collect();
    $stats = $site['stats'];
@endphp
@section('jsonld')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endsection
@section('main')
<section class="hero"><div class="w">
  <div>
    <h1>{{ $site['hero']['headline'] }}</h1>
    @if ($site['hero']['subline'])<p>{{ $site['hero']['subline'] }}</p>@endif
    <a class="btn" href="{{ $u('/apply') }}">{{ $t('apply_now') }}</a>
    @if ($site['try'] ?? false)<a class="btn ghost" href="/try{{ $L === $default ? '' : '?lang='.$L }}" style="margin-left:8px">{{ $t('try_now') }}</a>@else<a class="btn ghost" href="{{ $u('/#programmes') }}" style="margin-left:8px">{{ $t('nav_programmes') }}</a>@endif
  </div>
  @if ($site['hero']['image_url'])
    <img src="{{ $site['hero']['image_url'] }}" alt="" width="520" height="360" fetchpriority="high">
  @else
    <div class="art" aria-hidden="true">@foreach (['bench', 'desk', 'talk', 'star', 'bench', 'desk'] as $k)<span>@include('site.icons', ['kit' => $k])</span>@endforeach</div>
  @endif
</div></section>

@if ($stats && ($stats['learners'] > 0 || $stats['runs'] > 0))
<section style="padding:28px 0"><div class="w stats">
  @if ($stats['learners'] > 0)<div class="stat"><b>{{ number_format($stats['learners']) }}</b><span>{{ $t('stats_learners') }}</span></div>@endif
  @if ($stats['runs'] > 0)<div class="stat"><b>{{ number_format($stats['runs']) }}</b><span>{{ $t('stats_runs') }}</span></div>@endif
  @if ($stats['attendance'] !== null)<div class="stat"><b>{{ $stats['attendance'] }}%</b><span>{{ $t('stats_attendance') }}</span></div>@endif
</div></section>
@endif

<section id="programmes" class="alt"><div class="w">
  <h2>{{ $t('programmes_title') }}</h2>
  <p class="sub">{{ $t('programmes_sub') }}</p>
  <div class="grid">
    @foreach ($site['list'] as $p)
    <article class="card">
      <h3>{{ $p['title'] }}</h3>
      <p>{{ $p['pitch'] ?: \Illuminate\Support\Str::limit($p['summary'], 160) }}</p>
      <div class="chips">@if ($p['cost'])<span class="chip">{{ $p['cost'] }}</span>@endif @if ($p['intake'])<span class="chip">{{ $t('intake') }}: {{ $p['intake'] }}</span>@endif</div>
      <a class="more" href="{{ $u('/programmes/'.$p['slug']) }}">{{ $t('learn_more') }} →</a>
    </article>
    @endforeach
  </div>
</div></section>

@if ($sims->isNotEmpty())
<section><div class="w">
  <h2>{{ $t('sims_title') }}</h2>
  <p class="sub">{{ $t('sims_sub') }}</p>
  <div class="grid">
    @foreach ($sims as $s)
    <article class="card"><div class="ico">@include('site.icons', ['kit' => $s['kit']])</div><h3>{{ $s['title'] }}</h3><p>{{ \Illuminate\Support\Str::limit($s['summary'], 120) }}</p><span class="chip" style="align-self:flex-start">{{ $s['programme'] }} · {{ $t('minutes', ['n' => $s['minutes']]) }}</span></article>
    @endforeach
  </div>
</div></section>
@endif

@if ($site['why'] !== [])
<section class="alt"><div class="w">
  <h2>{{ $t('why_title') }}</h2>
  <div class="grid" style="margin-top:20px">
    @foreach ($site['why'] as $i => $w)<article class="card"><div class="ico">@include('site.icons', ['kit' => ['star', 'bench', 'talk', 'desk'][$i % 4]])</div><h3>{{ $w['title'] }}</h3><p>{{ $w['text'] }}</p></article>@endforeach
  </div>
</div></section>
@endif

@if ($site['faqs'] !== [])
<section><div class="w" style="max-width:760px">
  <h2>{{ $t('faq_title') }}</h2>
  @foreach ($site['faqs'] as $f)<details><summary>{{ $f['q'] }}</summary><p>{{ $f['a'] }}</p></details>@endforeach
</div></section>
@endif

@if (array_filter($c))
<section class="alt" id="contact"><div class="w">
  <h2>{{ $t('contact_title') }}</h2>
  <div class="contact" style="margin-top:16px">
    @if ($c['phone'])<div><b>{{ $t('phone') }}:</b> <a href="tel:{{ preg_replace('/\s/', '', $c['phone']) }}">{{ $c['phone'] }}</a></div>@endif
    @if ($c['email'])<div><b>{{ $t('email') }}:</b> <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a></div>@endif
    @if ($c['address'])<div><b>{{ $t('address') }}:</b> {{ $c['address'] }} · <a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($c['address']) }}" rel="noopener">{{ $t('map') }}</a></div>@endif
    @if ($c['hours'])<div><b>{{ $t('hours') }}:</b> {{ $c['hours'] }}</div>@endif
  </div>
  <p style="margin-top:24px"><a class="btn" href="{{ $u('/apply') }}">{{ $t('apply_now') }}</a></p>
</div></section>
@endif
@endsection
