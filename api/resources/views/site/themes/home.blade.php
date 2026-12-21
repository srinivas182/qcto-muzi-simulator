{{-- WT-1: the Jacaranda home page. Written as the academy: learners and employers first, the learning platform in one
     section. Only real facts: the academy's own fields and live platform numbers; anything empty stays hidden. --}}
@extends('site.layout', ['title' => $b['display_name'].': '.$site['hero']['headline'], 'description' => $site['hero']['subline'] ?: $site['hero']['headline'], 'path' => '/', 'bodyClass' => 'is-home'])
@php
    $c = $site['contact'];
    $trust = (array) ($site['trust'] ?? []);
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
    $photo = fn (string $name): string => '/site-defaults/photos/'.$name.'.jpg';
    // WT-3: the academy's own photos where it has uploaded them, its section order and the sections it hides.
    $pic = fn (string $slot, string $default): string => (string) ($site['photos'][$slot] ?? $photo($default));
    $secs = (array) ($site['sections'] ?? []);
    $on = fn (string $key): bool => $secs === [] || (bool) (collect($secs)->firstWhere('key', $key)['on'] ?? true);
    $ord = fn (string $key): string => $secs === [] ? '' : ' style="order:'.(array_search($key, array_column($secs, 'key'), true) + 1).'"';
    $emp = (array) ($site['employers'] ?? []);
    $intake = collect($site['list'])->pluck('intake')->filter()->first();
    $stats = $site['stats'];
    $facts = [];
    if ($stats && $stats['learners'] > 0) $facts[] = [number_format($stats['learners'], 0, '.', ' '), $t('fact_learners')];
    if ($stats && $stats['runs'] > 0) $facts[] = [number_format($stats['runs'], 0, '.', ' '), $t('fact_runs')];
    if ($stats && $stats['attendance'] !== null) $facts[] = [$stats['attendance'].'%', $t('stats_attendance')];
    $bars = collect($site['list'])->filter(fn ($p) => ($p['learners'] ?? 0) > 0)->sortByDesc('learners')->take(6)->values();
    $top = max(1, (int) $bars->max('learners'));
    $wa = preg_replace('/\D/', '', (string) ($c['whatsapp'] ?? ''));
    $wa = str_starts_with($wa, '0') ? '27'.substr($wa, 1) : $wa;
    $talk = $c['email'] ? 'mailto:'.$c['email'] : ($wa !== '' ? 'https://wa.me/'.$wa : ($c['phone'] ? 'tel:'.preg_replace('/\s/', '', $c['phone']) : $u('/#questions')));
    $tick = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6"/></svg>';
    $icons = ['<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8"/>', '<path d="M12 3 3 8l9 5 9-5zM3 16l9 5 9-5"/>', '<path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/>', '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 21l1.9-5.4A8 8 0 1 1 21 12z"/>'];
@endphp
@section('jsonld')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endsection
@section('main')
<section class="j-hero cover">
  @if ($site['hero']['image_url'])<img src="{{ $site['hero']['image_url'] }}" alt="" fetchpriority="high">@else<img src="{{ $photo('learners-with-facilitator') }}" alt="" fetchpriority="high" style="object-position:20% 30%">@endif
  <div class="j-hc"><div class="w">
    <div>
      @if ($intake)<span class="j-kick">{{ $t('band_title_intake', ['intake' => $intake]) }}</span>@endif
      <h1>{{ $site['hero']['headline'] }}</h1>
      @if ($site['hero']['subline'])<p class="lead">{{ $site['hero']['subline'] }}</p>@endif
      <div class="cta"><a class="btn btn-a" href="{{ $u('/#programmes') }}">{{ $t('th_find') }}</a><a class="btn btn-o" href="{{ $u('/#employers') }}">{{ $t('th_train') }}</a></div>
    </div>
    @if ($site['list'] !== [])
    <form class="j-pick" method="get" action="/apply">
      <h2>{{ $t('th_pick_title') }}</h2><p>{{ $t('th_pick_sub') }}</p>
      @if ($L !== $default)<input type="hidden" name="lang" value="{{ $L }}">@endif
      <fieldset><legend class="sr">{{ $t('nav_programmes') }}</legend>
        @foreach (array_slice($site['list'], 0, 8) as $i => $p)<label><input type="radio" name="programme" value="{{ $p['code'] }}" @if ($i === 0) checked @endif>{{ $p['title'] }}</label>@endforeach
      </fieldset>
      <button class="btn btn-a" type="submit">{{ $t('th_pick_go') }}</button>
    </form>
    @endif
  </div></div>
  <div class="j-trust"><div class="w">
    <span><b>{{ $t('th_trust_qcto') }}</b>{{ ($trust['accreditation'] ?? '') !== '' ? $t('th_trust_no', ['no' => $trust['accreditation']]) : $t('th_trust_qcto_sub') }}</span>
    @if (($trust['setas'] ?? '') !== '')<span><b>{{ $t('th_trust_seta') }}</b>{{ $trust['setas'] }}</span>@endif
    @if (($trust['bbbee'] ?? '') !== '')<span><b>B-BBEE</b>{{ $trust['bbbee'] }}</span>@endif
    <span><b>{{ $t('th_trust_lang') }}</b>English, isiZulu, isiXhosa, Afrikaans</span>
  </div></div>
</section>

@if ($on('doors'))
<section class="j-doors"{!! $ord('doors') !!}>
  <div class="j-door cover"><img src="{{ $pic('door_learners', 'learner-at-laptop') }}" alt="" loading="lazy"><div class="t"><small>{{ $t('th_door_l_k') }}</small><h2>{{ $t('th_door_l_h') }}</h2><p>{{ $t('th_door_l_p') }}</p><a href="{{ $u('/#programmes') }}">{{ $t('th_find') }}</a></div></div>
  <div class="j-door cover"><img src="{{ $pic('door_employers', 'employer-meeting') }}" alt="" loading="lazy"><div class="t"><small>{{ $t('th_door_e_k') }}</small><h2>{{ $t('th_door_e_h') }}</h2><p>{{ $t('th_door_e_p') }}</p><a href="{{ $u('/employers') }}">{{ $t('th_train') }}</a></div></div>
</section>
@endif

@if ($facts !== [] && $on('results'))
{{-- Live numbers only; the whole section stays hidden until the academy has learners. --}}
<section class="j-sec j-out"{!! $ord('results') !!} aria-label="{{ $t('facts_label') }}"><div class="w">
  <h2 class="j-h2">{{ $t('th_res_h') }}</h2>
  <div class="og">
    <div><p class="j-lead" style="margin:0">{{ $t('th_res_p') }}</p>
      <div class="j-big">@foreach ($facts as [$n, $label])<div><b>{{ $n }}</b><span>{{ $label }}</span></div>@endforeach</div></div>
    @if ($bars->count() >= 2)
    <figure class="j-chart" style="margin:0"><h3>{{ $t('th_res_chart') }}</h3><small>{{ $t('th_res_chart_sub') }}</small>
      <ul class="j-bars">@foreach ($bars as $p)<li class="j-bar"><span>{{ $p['title'] }}</span><i style="width:{{ max(2, (int) round(100 * $p['learners'] / $top)) }}%"></i><b>{{ $p['learners'] }}</b></li>@endforeach</ul>
    </figure>
    @endif
  </div>
</div></section>
@endif

<section class="j-sec j-progs" id="programmes"{!! $ord('programmes') !!}@unless ($on('programmes')) hidden @endunless><div class="w">
  <h2 class="j-h2">{{ $t('th_prog_h') }}</h2><p class="j-lead">{{ $t('th_prog_p') }}</p>
  <div class="j-plist">
    @foreach ($site['list'] as $p)
    <article class="j-pr">
      <img src="{{ $p['photo'] }}" alt="" loading="lazy" width="150" height="104">
      <div>@if ($p['intake'])<small>{{ $t('intake') }}: {{ $p['intake'] }}</small>@endif<h3><a href="{{ $u('/programmes/'.$p['slug']) }}">{{ $p['title'] }}</a></h3></div>
      <p class="j-jobs">@if ($p['occupations'] !== [])<b>{{ $t('th_leads') }}</b>{{ \Illuminate\Support\Str::ucfirst(implode(', ', array_slice($p['occupations'], 0, 3))) }}@else{{ \Illuminate\Support\Str::limit($p['pitch'] ?: $p['summary'], 110) }}@endif</p>
      <p class="j-meta">@if ($p['cost'])<b>{{ $p['cost'] }}</b><br>@endif @if (($p['sim_count'] ?? 0) > 0){{ trans_choice('site.th_sims', $p['sim_count'], ['n' => $p['sim_count']], $L) }}@endif
        @if ($p['try'] ?? false)<br><a href="{{ '/try/'.$p['slug'].($L === $default ? '' : '?lang='.$L) }}" aria-label="{{ $t('try_guided') }}: {{ $p['title'] }}">{{ $t('try_guided') }}</a>@endif</p>
    </article>
    @endforeach
  </div>
</div></section>

@if (($openings ?? collect())->isNotEmpty() && $on('openings'))
<section class="j-sec" id="openings"{!! $ord('openings') !!}><div class="w">
  <h2 class="j-h2">{{ $t('op_title') }}</h2><p class="j-lead">{{ $t('op_sub') }}</p>
  <div class="rows" style="margin-top:32px">@foreach ($openings->take(4) as $op)@include('site._opening', ['op' => $op])@endforeach</div>
  @if ($openings->count() > 4)<p style="margin-top:20px"><a class="btn btn-o btn-sm" href="{{ $u('/openings') }}">{{ $t('op_all') }}</a></p>@endif
</div></section>
@endif

@if ($site['why'] !== [] && $on('why'))
<section class="j-sec j-why"{!! $ord('why') !!}><div class="w wg">
  <div class="j-photo"><img src="{{ $pic('why', 'phone-repair-microscope') }}" alt=""" loading="lazy" width="600" height="750"></div>
  <div><h2 class="j-h2">{{ $t('th_why_h') }}</h2><p class="j-lead">{{ $t('why_sub', ['academy' => $b['display_name']]) }}</p>
    <ul class="j-feats">@foreach ($site['why'] as $i => $w)<li><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">{!! $icons[$i % 4] !!}</svg><span><b>{{ $w['title'] }}</b>{{ $w['text'] }}</span></li>@endforeach</ul>
    @if ($site['try'] ?? false)<p style="margin-top:26px"><a class="btn btn-p" href="/try{{ $L === $default ? '' : '?lang='.$L }}">{{ $t('try_now') }}</a></p>@endif
  </div>
</div></section>
@endif

@if ($on('employers'))
<section class="j-emp" id="employers"{!! $ord('employers') !!}>
  <div class="er"><h2 class="j-h2">{{ ($emp['headline'] ?? '') !== '' ? $emp['headline'] : $t('th_emp_h') }}</h2><p class="j-lead">{{ ($emp['text'] ?? '') !== '' ? $emp['text'] : $t('th_emp_p') }}</p>
    <ul class="j-ticks">@foreach (($emp['points'] ?? []) !== [] ? $emp['points'] : $t('th_emp_ticks') as $line)<li>{!! $tick !!}<span>{{ $line }}</span></li>@endforeach</ul>
    <p style="margin-top:30px"><a class="btn btn-a" href="{{ $talk }}" @if (str_starts_with($talk, 'https:')) rel="noopener" @endif>{{ $t('th_emp_cta') }}</a></p></div>
  <div class="cover"><img src="{{ $pic('employers', 'employer-team-laptop') }}" alt="" loading="lazy"></div>
</section>
@endif

@if ($on('funding'))
<section class="j-sec" id="funding"{!! $ord('funding') !!}><div class="w">
  <h2 class="j-h2">{{ $t('th_fund_h') }}</h2><p class="j-lead">{{ $t('th_fund_p') }}</p>
  <div class="j-fg">@foreach ($t('th_fund') as [$k, $h, $txt])<div class="j-f"><small>{{ $k }}</small><h3>{{ $h }}</h3><p>{{ $txt }}</p></div>@endforeach</div>
</div></section>
@endif

@if ($on('graduates'))
<section class="j-grad cover"{!! $ord('graduates') !!}><img src="{{ $pic('graduates', 'graduates-caps') }}" alt="" loading="lazy"><div class="w">
  <h2 class="j-h2">{{ $t('th_grad_h') }}</h2><a class="btn" href="{{ $u('/apply') }}">{{ $t('apply_now') }}</a>
</div></section>
@endif

@if ($on('path'))
<section class="j-sec" id="how"{!! $ord('path') !!}><div class="w">
  <h2 class="j-h2">{{ $t('th_path_h') }}</h2>
  <ol class="j-steps">@foreach ($t('th_path') as $i => [$h, $txt])<li><b>{{ $i + 1 }}</b><h3>{{ $h }}</h3><p>{{ $txt }}</p></li>@endforeach</ol>
</div></section>
@endif

@if ($site['faqs'] !== [] && $on('questions'))
<section class="j-sec j-qs" id="questions"{!! $ord('questions') !!}><div class="w j-faq">
  <div><h2 class="j-h2">{{ $t('faq_title') }}</h2><p class="j-lead">{{ $t('faq_help') }}</p>
    <div class="j-help">
      @if ($wa !== '')<a class="btn btn-p btn-sm" href="https://wa.me/{{ $wa }}" rel="noopener">{{ $t('chat_whatsapp') }}</a>@endif
      @if ($c['phone'])<a class="btn btn-o btn-sm" href="tel:{{ preg_replace('/\s/', '', $c['phone']) }}">{{ $c['phone'] }}</a>@endif
    </div></div>
  <div>@foreach ($site['faqs'] as $i => $f)<details @if ($i === 0) open @endif><summary>{{ $f['q'] }}</summary><p>{{ $f['a'] }}</p></details>@endforeach</div>
</div></section>
@endif
@endsection
