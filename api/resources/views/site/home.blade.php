@extends('site.layout', ['title' => $b['display_name'].': '.$site['hero']['headline'], 'description' => $site['hero']['subline'] ?: $site['hero']['headline'], 'path' => '/'])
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
    // Simulators across the programmes, one of each kind of work first, for the hero stack and the showcase.
    $all = collect($site['list'])->flatMap(fn ($p) => array_map(fn ($s) => $s + ['prog' => $p['title']], $p['simulators']));
    // The hero carousel: one job card for each programme (W7), so every programme gets its turn.
    $withSims = collect($site['list'])->filter(fn ($p) => $p['simulators'] !== [])->take(8)->values();
    $slides = $withSims->map(fn ($p, $i) => [
        's' => $p['simulators'][0], 'prog' => $p['title'],
        'kicker' => $t('slide_kicker', ['n' => $i + 1, 'total' => count($site['list'])]),
        'sub' => trans_choice('site.slide_sims', $p['sim_count'] ?? count($p['simulators']), ['n' => $p['sim_count'] ?? count($p['simulators'])], $L),
        'tag' => $t('slide_tag'),
        'href' => ($p['try'] ?? false) ? '/try/'.$p['slug'].($L === $default ? '' : '?lang='.$L) : null, 'cta' => $t('try_guided'),
        'more' => $u('/programmes/'.$p['slug']), 'more_label' => $t('slide_more'),
    ])->all();
    $showcase = $site['show_simulators'] ? $all->take(6) : collect();
    $stats = $site['stats'];
    $facts = [];
    if ($stats && $stats['learners'] > 0) $facts[] = [number_format($stats['learners']), $t('fact_learners')];
    if ($stats && $stats['runs'] > 0) $facts[] = [number_format($stats['runs']), $t('fact_runs')];
    if ($stats && $stats['attendance'] !== null) $facts[] = [$stats['attendance'].'%', $t('stats_attendance')];
    $facts[] = [count($site['list']), trans_choice('site.fact_programmes', count($site['list']), [], $L)];
    if (count($facts) < 4) $facts[] = ['4', $t('fact_languages')];
    if (count($facts) < 4 && $all->isNotEmpty()) $facts[] = [collect($site['list'])->sum(fn ($p) => $p['sim_count'] ?? count($p['simulators'])), $t('fact_sims_label')];
    $intake = collect($site['list'])->pluck('intake')->filter()->first();
@endphp
@section('jsonld')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endsection
@section('main')
<section class="hero hero-{{ $site['layout'] }}"><div class="w">
  <div>
    <h1>{{ $site['hero']['headline'] }}</h1>
    @if ($site['hero']['subline'])<p class="lead">{{ $site['hero']['subline'] }}</p>@endif
    <div class="cta">
      <a class="btn btn-a" href="{{ $u('/apply') }}">{{ $t('apply_now') }}</a>
      @if ($site['try'] ?? false)<a class="btn btn-o" href="/try{{ $L === $default ? '' : '?lang='.$L }}">{{ $t('try_now') }}</a>@else<a class="btn btn-o" href="{{ $u('/#programmes') }}">{{ $t('nav_programmes') }}</a>@endif
    </div>
  </div>
  <div class="stage">
    @if ($site['hero']['image_url'])
      <img class="photo" src="{{ $site['hero']['image_url'] }}" alt="" width="560" height="420" fetchpriority="high">
      @if ($slides !== [])<div class="over">@include('site._carousel', ['slides' => $slides, 'label' => $t('nav_programmes')])</div>@endif
    @elseif ($slides !== [])
      @include('site._carousel', ['slides' => $slides, 'label' => $t('nav_programmes')])
    @endif
  </div>
</div></section>

<section class="facts" aria-label="{{ $t('facts_label') }}"><div class="w">
  @foreach ($facts as [$n, $label])<div class="fact"><b>{{ $n }}</b><span>{{ $label }}</span></div>@endforeach
</div></section>

<section class="sec" id="programmes"><div class="w">
  <div class="head"><h2>{{ $t('programmes_title') }}</h2><p class="lead">{{ $t('programmes_sub') }}</p></div>
  <div class="rows">
    @foreach ($site['list'] as $p)
    <article class="row">
      <div><h3><a href="{{ $u('/programmes/'.$p['slug']) }}" style="color:inherit;text-decoration:none">{{ $p['title'] }}</a></h3><p>{{ $p['pitch'] ?: \Illuminate\Support\Str::limit($p['summary'], 200) }}</p></div>
      <dl class="meta">
        @if ($p['intake'])<dt>{{ $t('intake') }}</dt><dd>{{ $p['intake'] }}</dd>@endif
        @if ($p['cost'])<dt>{{ $t('cost') }}</dt><dd>{{ $p['cost'] }}</dd>@endif
        @if ($p['requirements'])<dt>{{ $t('requirements') }}</dt><dd>{{ $p['requirements'] }}</dd>@endif
        @if (count($p['simulators']))<dt>{{ $t('fact_sims') }}</dt><dd>{{ $p['sim_count'] ?? count($p['simulators']) }}</dd>@endif
      </dl>
      <div class="acts">
        @if ($p['try'] ?? false)<a class="btn btn-p btn-sm" href="{{ '/try/'.$p['slug'].($L === $default ? '' : '?lang='.$L) }}" aria-label="{{ $t('try_guided') }}: {{ $p['title'] }}">{{ $t('try_guided') }}</a>@endif
        <a class="btn btn-o btn-sm" href="{{ $u('/programmes/'.$p['slug']) }}" aria-label="{{ $t('learn_more') }}: {{ $p['title'] }}">{{ $t('learn_more') }}</a>
      </div>
    </article>
    @endforeach
  </div>
</div></section>

@if (($openings ?? collect())->isNotEmpty())
{{-- OB-7: learnerships open now, each with its own page and apply link --}}
<section class="sec sec-mist" id="openings"><div class="w">
  <div class="head"><h2>{{ $t('op_title') }}</h2><p class="lead">{{ $t('op_sub') }}</p></div>
  <div class="rows">@foreach ($openings->take(4) as $op)@include('site._opening', ['op' => $op])@endforeach</div>
  @if ($openings->count() > 4)<p><a class="btn btn-o btn-sm" href="{{ $u('/openings') }}">{{ $t('op_all') }}</a></p>@endif
</div></section>
@endif
<section class="sec sec-mist" id="how"><div class="w">
  <div class="head"><h2>{{ $t('how_title') }}</h2></div>
  <ol class="steps">@foreach ($t('how_steps') as [$h, $txt])<li><h3>{{ $h }}</h3><p>{{ $txt }}</p></li>@endforeach</ol>
</div></section>

@if ($showcase->isNotEmpty())
<section class="sec"><div class="w">
  <div class="head"><h2>{{ $t('sims_title') }}</h2><p class="lead">{{ $t('sims_sub') }}</p></div>
  <div class="jobs">@foreach ($showcase as $s)@include('site._job', ['s' => $s, 'prog' => $s['prog']])@endforeach</div>
  @if ($site['try'] ?? false)<p style="margin-top:28px"><a class="btn btn-p" href="/try{{ $L === $default ? '' : '?lang='.$L }}">{{ $t('try_now') }}</a></p>@endif
</div></section>
@endif

@if ($site['why'] !== [])
<section class="sec sec-mist"><div class="w split">
  <div><h2>{{ $t('why_title') }}</h2><p class="lead" style="margin-top:14px">{{ $t('why_sub', ['academy' => $b['display_name']]) }}</p></div>
  <ul class="ticks">@foreach ($site['why'] as $w)<li><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6"/></svg><div><b>{{ $w['title'] }}</b><p>{{ $w['text'] }}</p></div></li>@endforeach</ul>
</div></section>
@endif

@if ($site['faqs'] !== [])
<section class="sec" id="questions"><div class="w split">
  <div>
    <h2>{{ $t('faq_title') }}</h2><p class="lead" style="margin-top:14px">{{ $t('faq_help') }}</p>
    <div class="help">
      @if ($c['whatsapp'])<a class="btn btn-p btn-sm" href="https://wa.me/{{ preg_replace('/^0/', '27', preg_replace('/\D/', '', $c['whatsapp'])) }}" rel="noopener">{{ $t('chat_whatsapp') }}</a>@endif
      @if ($c['phone'])<a class="btn btn-o btn-sm" href="tel:{{ preg_replace('/\s/', '', $c['phone']) }}">{{ $c['phone'] }}</a>@endif
    </div>
  </div>
  <div>@foreach ($site['faqs'] as $f)<details><summary>{{ $f['q'] }}</summary><p>{{ $f['a'] }}</p></details>@endforeach</div>
</div></section>
@endif

<section class="band"><div class="w">
  <div><h2>{{ $intake ? $t('band_title_intake', ['intake' => $intake]) : $t('band_title') }}</h2><p>{{ $t('apply_sub') }}</p></div>
  <a class="btn btn-a" href="{{ $u('/apply') }}">{{ $t('apply_now') }}</a>
</div></section>
@endsection
