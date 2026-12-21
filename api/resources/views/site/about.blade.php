{{-- WT-3: about the academy, in its own words, with its centres, programmes and how to reach it. Nothing invented: an empty
     story shows only the facts the platform knows. --}}
@extends('site.layout', ['title' => $t('about_title', ['academy' => $b['display_name']]), 'description' => \Illuminate\Support\Str::limit((string) ($site['about']['text'] ?? '') ?: (string) ($site['hero']['subline'] ?? ''), 155), 'path' => '/about'])
@php
    $about = (array) ($site['about'] ?? []);
    $c = $site['contact'];
    $photo = (string) ($site['photos']['about'] ?? '/site-defaults/photos/learners-with-facilitator.jpg');
    $paras = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', (string) ($about['text'] ?? '')) ?: [])));
@endphp
@section('main')
<section class="hero hero-page"><div class="w">
  <div>
    <h1>{{ ($about['headline'] ?? '') !== '' ? $about['headline'] : $t('about_title', ['academy' => $b['display_name']]) }}</h1>
    @if ($site['hero']['subline'])<p class="lead">{{ $site['hero']['subline'] }}</p>@endif
    <div class="cta"><a class="btn btn-a" href="{{ $u('/apply') }}">{{ $t('apply_now') }}</a><a class="btn btn-o" href="{{ $u('/employers') }}">{{ $t('th_nav_employers') }}</a></div>
  </div>
  <div class="stage"><img class="photo" src="{{ $photo }}" alt="" width="560" height="420"></div>
</div></section>

@if ($paras !== [])
<section class="sec"><div class="w" style="max-width:760px">@foreach ($paras as $para)<p class="lead" style="margin-bottom:18px;max-width:none">{{ $para }}</p>@endforeach</div></section>
@endif

<section class="sec sec-mist"><div class="w split">
  <div>
    <h2>{{ $t('about_where') }}</h2>
    @if (($site['centre_pages'] ?? []) !== [])<ul class="ticks" style="margin-top:22px">@foreach ($site['centre_pages'] as $centre)<li><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 21s-7-6.1-7-11a7 7 0 1 1 14 0c0 4.9-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg><div><b><a href="{{ $u('/centres/'.$centre['slug']) }}" style="color:inherit">{{ $centre['name'] }}</a></b>@if ($centre['page']['hours'] !== '')<p>{{ $centre['page']['hours'] }}</p>@endif</div></li>@endforeach</ul>@endif
    @if ($c['address'])<p class="lead" style="margin-top:18px">{{ $c['address'] }}</p>@endif
  </div>
  <div>
    <h2>{{ $t('nav_programmes') }}</h2>
    <ul class="ticks" style="margin-top:22px">@foreach ($site['list'] as $p)<li><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6"/></svg><div><b><a href="{{ $u('/programmes/'.$p['slug']) }}" style="color:inherit">{{ $p['title'] }}</a></b></div></li>@endforeach</ul>
  </div>
</div></section>
@endsection
