{{-- WT-4: a centre's own page. The centre's staff write the story, hours and WhatsApp number; the platform adds the
     address, phone and the programmes this centre has seats for. --}}
@extends('site.layout', ['title' => $centre->name.': '.$b['display_name'], 'description' => \Illuminate\Support\Str::limit($page['about'] !== '' ? $page['about'] : $t('centre_lead', ['academy' => $b['display_name'], 'centre' => $centre->name]), 155), 'path' => '/centres/'.\App\Sites\CentrePages::slug($centre)])
@php
    $wa = preg_replace('/\D/', '', $page['whatsapp'] !== '' ? $page['whatsapp'] : (string) ($site['contact']['whatsapp'] ?? ''));
    $wa = str_starts_with($wa, '0') ? '27'.substr($wa, 1) : $wa;
    $phone = (string) ($centre->phone ?? '');
    $paras = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', $page['about']) ?: [])));
@endphp
@section('jsonld')
<script type="application/ld+json">{!! json_encode(array_filter(['@context' => 'https://schema.org', '@type' => 'EducationalOrganization', 'name' => $b['display_name'].', '.$centre->name,
    'url' => $base.'/centres/'.\App\Sites\CentrePages::slug($centre), 'address' => $centre->address ?: null, 'telephone' => $phone ?: null]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endsection
@section('main')
<section class="hero hero-page"><div class="w">
  <div>
    <a class="back" href="{{ $u('/about') }}" style="color:inherit">{{ $b['display_name'] }}</a>
    <h1>{{ $centre->name }}</h1>
    <p class="lead">{{ $paras[0] ?? $t('centre_lead', ['academy' => $b['display_name'], 'centre' => $centre->name]) }}</p>
    <div class="cta">
      <a class="btn btn-a" href="{{ $u('/apply?centre='.$centre->id) }}">{{ $t('centre_apply') }}</a>
      @if ($wa !== '')<a class="btn btn-o" href="https://wa.me/{{ $wa }}" rel="noopener">{{ $t('chat_whatsapp') }}</a>@elseif ($phone !== '')<a class="btn btn-o" href="tel:{{ preg_replace('/\s/', '', $phone) }}">{{ $phone }}</a>@endif
    </div>
  </div>
  <div class="stage"><img class="photo" src="{{ $page['photo'] ?? '/site-defaults/photos/learners-in-library.jpg' }}" alt="" width="560" height="420"></div>
</div></section>

<section class="sec"><div class="w split">
  <div>
    <h2>{{ $t('centre_visit') }}</h2>
    <dl class="meta" style="margin-top:20px">
      @if ($centre->address)<dt>{{ $t('centre_address') }}</dt><dd>{{ $centre->address }}<br><a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($centre->address) }}" rel="noopener">{{ $t('map') }}</a></dd>@endif
      @if ($page['hours'] !== '')<dt>{{ $t('centre_hours') }}</dt><dd>{{ $page['hours'] }}</dd>@endif
      @if ($phone !== '')<dt>{{ $t('centre_phone') }}</dt><dd><a href="tel:{{ preg_replace('/\s/', '', $phone) }}">{{ $phone }}</a></dd>@endif
    </dl>
    @foreach (array_slice($paras, 1) as $para)<p class="lead" style="margin-top:18px">{{ $para }}</p>@endforeach
  </div>
  <div>
    <h2>{{ $t('centre_programmes') }}</h2>
    @if ($programmes !== [])
    <ul class="ticks" style="margin-top:20px">@foreach ($programmes as $p)<li><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6"/></svg><div><b><a href="{{ $u('/programmes/'.$p['slug']) }}" style="color:inherit">{{ $p['title'] }}</a></b>@if ($p['occupations'] !== [])<p>{{ \Illuminate\Support\Str::ucfirst(implode(', ', array_slice($p['occupations'], 0, 3))) }}</p>@endif</div></li>@endforeach</ul>
    @else
    <p class="lead" style="margin-top:14px">{{ $t('centre_none') }}</p>
    @endif
  </div>
</div></section>
@endsection
