@extends('site.layout', ['title' => $p['title'].': '.$b['display_name'], 'description' => $p['pitch'] ?: \Illuminate\Support\Str::limit($p['summary'], 155), 'path' => '/programmes/'.$p['slug']])
@section('jsonld')
<script type="application/ld+json">{!! json_encode(array_filter(['@context' => 'https://schema.org', '@type' => 'Course', 'name' => $p['title'], 'description' => $p['pitch'] ?: $p['summary'],
    'url' => $base.'/programmes/'.$p['slug'], 'provider' => ['@type' => 'EducationalOrganization', 'name' => $b['display_name'], 'url' => $base.'/'],
    'occupationalCredentialAwarded' => $p['occupations'][0] ?? null, 'coursePrerequisites' => $p['requirements'] ?: null, 'inLanguage' => 'en-ZA']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endsection
@section('main')
<section class="hero hero-{{ $site['layout'] }}"><div class="w">
  <div>
    <a class="back" href="{{ $u('/#programmes') }}" style="color:inherit">{{ $t('all_programmes') }}</a>
    <h1>{{ $p['title'] }}</h1>
    <p class="lead">{{ $p['pitch'] ?: $p['summary'] }}</p>
    <div class="cta"><a class="btn btn-a" href="{{ $u('/apply/'.$p['slug']) }}">{{ $t('apply_now') }}</a>@if ($p['try'] ?? false)<a class="btn btn-o" href="{{ '/try/'.$p['slug'].($L === $default ? '' : '?lang='.$L) }}">{{ $t('try_guided_long') }}</a>@endif</div>
  </div>
  <div class="stage">
    <div class="job" style="width:min(100%,420px)">
      <h3 style="margin-top:0">{{ $t('at_a_glance') }}</h3>
      <dl class="meta" style="margin-top:14px">
        @if ($p['intake'])<dt>{{ $t('intake') }}</dt><dd>{{ $p['intake'] }}</dd>@endif
        @if ($p['cost'])<dt>{{ $t('cost') }}</dt><dd>{{ $p['cost'] }}</dd>@endif
        @if ($p['requirements'])<dt>{{ $t('requirements') }}</dt><dd>{{ $p['requirements'] }}</dd>@endif
        <dt>{{ $t('fact_sims') }}</dt><dd>{{ $p['sim_count'] ?? count($p['simulators']) }}</dd>
        <dt>{{ $t('language') }}</dt><dd>{{ implode(', ', array_values($langs)) }}</dd>
      </dl>
    </div>
  </div>
</div></section>
@if ($p['purpose'])
<section class="sec"><div class="w split">
  <h2>{{ $t('outcomes_title') }}</h2>
  <p class="lead" style="color:var(--ink)">{{ $p['purpose'] }}</p>
</div></section>
@endif
@if ($p['occupations'] !== [])
<section class="sec sec-mist"><div class="w split">
  <h2>{{ $t('jobs_title') }}</h2>
  <ul class="ticks">@foreach ($p['occupations'] as $o)<li><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6"/></svg><div><b>{{ \Illuminate\Support\Str::ucfirst($o) }}</b></div></li>@endforeach</ul>
</div></section>
@endif
@if ($site['show_simulators'] && $p['simulators'] !== [])
<section class="sec"><div class="w">
  <div class="head"><h2>{{ $t('practise_title') }}</h2><p class="lead">{{ $t('sims_sub') }}</p></div>
  <div class="jobs">@foreach ($p['simulators'] as $s)@include('site._job', ['s' => $s, 'prog' => $p['title']])@endforeach</div>
</div></section>
@endif
<section class="band"><div class="w">
  <div><h2>{{ $p['intake'] ? $t('band_title_intake', ['intake' => $p['intake']]) : $t('band_title') }}</h2><p>{{ $t('apply_sub') }}</p></div>
  <a class="btn btn-a" href="{{ $u('/apply/'.$p['slug']) }}">{{ $t('apply_now') }}</a>
</div></section>
@endsection
