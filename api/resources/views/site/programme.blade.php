@extends('site.layout', ['title' => $p['title'].' · '.$b['display_name'], 'description' => $p['pitch'] ?: \Illuminate\Support\Str::limit($p['summary'], 155), 'path' => '/programmes/'.$p['slug']])
@section('jsonld')
<script type="application/ld+json">{!! json_encode(array_filter(['@context' => 'https://schema.org', '@type' => 'Course', 'name' => $p['title'], 'description' => $p['pitch'] ?: $p['summary'],
    'url' => $base.'/programmes/'.$p['slug'], 'provider' => ['@type' => 'EducationalOrganization', 'name' => $b['display_name'], 'url' => $base.'/'],
    'occupationalCredentialAwarded' => $p['occupations'][0] ?? null, 'coursePrerequisites' => $p['requirements'] ?: null, 'inLanguage' => 'en-ZA']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endsection
@section('main')
<section class="hero"><div class="w">
  <div>
    <h1>{{ $p['title'] }}</h1>
    <p>{{ $p['pitch'] ?: $p['summary'] }}</p>
    <a class="btn" href="{{ $u('/apply/'.$p['slug']) }}">{{ $t('apply_now') }}</a>
  </div>
  <div class="card" style="color:var(--ink)">
    @if ($p['cost'])<div><b>{{ $t('cost') }}:</b> {{ $p['cost'] }}</div>@endif
    @if ($p['intake'])<div><b>{{ $t('intake') }}:</b> {{ $p['intake'] }}</div>@endif
    @if ($p['requirements'])<div><b>{{ $t('requirements') }}:</b> {{ $p['requirements'] }}</div>@endif
    @if (!$p['cost'] && !$p['intake'] && !$p['requirements'])<div>{{ $t('apply_sub') }}</div>@endif
  </div>
</div></section>
@if ($p['purpose'])
<section><div class="w" style="max-width:820px">
  <h2>{{ $t('outcomes_title') }}</h2>
  <p>{{ $p['purpose'] }}</p>
</div></section>
@endif
@if ($p['occupations'] !== [])
<section class="alt"><div class="w">
  <h2>{{ $t('jobs_title') }}</h2>
  <div class="chips" style="margin-top:14px">@foreach ($p['occupations'] as $o)<span class="chip" style="font-size:15px;padding:6px 14px">{{ $o }}</span>@endforeach</div>
</div></section>
@endif
@if ($site['show_simulators'] && $p['simulators'] !== [])
<section><div class="w">
  <h2>{{ $t('practise_title') }}</h2>
  <p class="sub">{{ $t('sims_sub') }}</p>
  <div class="grid">
    @foreach ($p['simulators'] as $s)<article class="card"><div class="ico">@include('site.icons', ['kit' => $s['kit']])</div><h3>{{ $s['title'] }}</h3><p>{{ $s['summary'] }}</p><span class="chip" style="align-self:flex-start">{{ $t('minutes', ['n' => $s['minutes']]) }}</span></article>@endforeach
  </div>
</div></section>
@endif
<section class="alt"><div class="w" style="text-align:center"><a class="btn" href="{{ $u('/apply/'.$p['slug']) }}">{{ $t('apply_now') }}</a></div></section>
@endsection
