{{-- WT-3: the academy's page for employers and SETA partners: learnerships, the paperwork it handles and how to talk to it. --}}
@extends('site.layout', ['title' => $t('th_nav_employers').': '.$b['display_name'], 'description' => $t('th_emp_p'), 'path' => '/employers'])
@php
    $c = $site['contact'];
    $emp = (array) ($site['employers'] ?? []);
    $points = ($emp['points'] ?? []) !== [] ? $emp['points'] : $t('th_emp_ticks');
    $wa = preg_replace('/\D/', '', (string) ($c['whatsapp'] ?? ''));
    $wa = str_starts_with($wa, '0') ? '27'.substr($wa, 1) : $wa;
    $photo = (string) ($site['photos']['employers'] ?? '/site-defaults/photos/employer-team-laptop.jpg');
    $trust = (array) ($site['trust'] ?? []);
@endphp
@section('main')
<section class="hero hero-page"><div class="w">
  <div>
    <h1>{{ ($emp['headline'] ?? '') !== '' ? $emp['headline'] : $t('th_emp_h') }}</h1>
    <p class="lead">{{ ($emp['text'] ?? '') !== '' ? $emp['text'] : $t('th_emp_p') }}</p>
    <div class="cta">
      @if ($c['email'])<a class="btn btn-a" href="mailto:{{ $c['email'] }}">{{ $t('th_emp_cta') }}</a>@elseif ($wa !== '')<a class="btn btn-a" href="https://wa.me/{{ $wa }}" rel="noopener">{{ $t('th_emp_cta') }}</a>@endif
      @if ($c['phone'])<a class="btn btn-o" href="tel:{{ preg_replace('/\s/', '', $c['phone']) }}">{{ $c['phone'] }}</a>@endif
    </div>
  </div>
  <div class="stage"><img class="photo" src="{{ $photo }}" alt="" width="560" height="420"></div>
</div></section>

<section class="sec"><div class="w split">
  <div><h2>{{ $t('emp_what') }}</h2><p class="lead" style="margin-top:14px">{{ $t('emp_what_sub', ['academy' => $b['display_name']]) }}</p></div>
  <ul class="ticks">@foreach ($points as $line)<li><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6"/></svg><div><b>{{ $line }}</b></div></li>@endforeach</ul>
</div></section>

<section class="sec sec-mist"><div class="w">
  <div class="head"><h2>{{ $t('emp_how') }}</h2></div>
  <ol class="steps">@foreach ($t('emp_steps') as [$h, $txt])<li><h3>{{ $h }}</h3><p>{{ $txt }}</p></li>@endforeach</ol>
</div></section>

@if ($site['list'] !== [])
<section class="sec"><div class="w">
  <div class="head"><h2>{{ $t('emp_progs') }}</h2><p class="lead">{{ $t('emp_progs_sub') }}</p></div>
  <div class="rows">@foreach ($site['list'] as $p)<article class="row"><div><h3><a href="{{ $u('/programmes/'.$p['slug']) }}" style="color:inherit;text-decoration:none">{{ $p['title'] }}</a></h3>@if ($p['occupations'] !== [])<p>{{ \Illuminate\Support\Str::ucfirst(implode(', ', array_slice($p['occupations'], 0, 4))) }}</p>@endif</div></article>@endforeach</div>
</div></section>
@endif

@if (($trust['accreditation'] ?? '') !== '' || ($trust['setas'] ?? '') !== '' || ($trust['bbbee'] ?? '') !== '')
<section class="sec sec-mist"><div class="w"><dl class="meta">
  @if (($trust['accreditation'] ?? '') !== '')<dt>{{ $t('th_trust_qcto') }}</dt><dd>{{ $t('th_trust_no', ['no' => $trust['accreditation']]) }}</dd>@endif
  @if (($trust['setas'] ?? '') !== '')<dt>{{ $t('th_trust_seta') }}</dt><dd>{{ $trust['setas'] }}</dd>@endif
  @if (($trust['bbbee'] ?? '') !== '')<dt>B-BBEE</dt><dd>{{ $trust['bbbee'] }}</dd>@endif
</dl></div></section>
@endif
@endsection
