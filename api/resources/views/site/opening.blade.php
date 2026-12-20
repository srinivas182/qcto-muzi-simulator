@extends('site.layout', ['title' => $op->title.' · '.$b['display_name'], 'description' => \Illuminate\Support\Str::limit((string) ($op->summary ?: $op->programme->title), 155), 'path' => '/openings/'.$op->slug])
@section('jsonld')
@if ($op->taking())
<script type="application/ld+json">{!! json_encode(array_filter(['@context' => 'https://schema.org', '@type' => 'JobPosting', 'title' => $op->title,
    'description' => $op->summary ?: $op->programme->title, 'datePosted' => $op->created_at->toDateString(), 'validThrough' => $op->closes_on?->toDateString(),
    'employmentType' => 'INTERN', 'hiringOrganization' => ['@type' => 'Organization', 'name' => $op->company?->name ?? $b['display_name']],
    'jobLocation' => ['@type' => 'Place', 'address' => ['@type' => 'PostalAddress', 'addressCountry' => 'ZA', 'addressLocality' => $op->centre?->name]],
    'url' => $base.'/openings/'.$op->slug]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endif
@endsection
@section('main')
<section class="hero hero-{{ $site['layout'] }}"><div class="w">
  <div>
    <a class="back" href="{{ $u('/openings') }}" style="color:inherit">{{ $t('op_all') }}</a>
    <p class="ap-kicker">{{ $op->project ? $op->project->funding_seta.' '.$t('op_type_'.$op->project->type) : $t('op_kicker') }}</p>
    <h1>{{ $op->title }}</h1>
    <p class="lead">{{ $op->summary ?: $op->programme->title }}</p>
    <div class="cta">
      @if ($op->taking())<a class="btn btn-a" href="{{ $u('/apply?opening='.$op->slug) }}">{{ $t('apply_now') }}</a>
      @else<p class="lead"><b>{{ $t('op_closed') }}</b> <a href="{{ $u('/openings') }}">{{ $t('op_others') }}</a></p>@endif
    </div>
  </div>
  <div class="stage">
    <div class="job" style="width:min(100%,420px)">
      <h3 style="margin-top:0">{{ $t('at_a_glance') }}</h3>
      <dl class="meta" style="margin-top:14px">
        <dt>{{ $t('op_programme') }}</dt><dd>{{ $op->programme->title }}</dd>
        @if ($op->company)<dt>{{ $t('op_company') }}</dt><dd>{{ $op->company->name }}</dd>@endif
        @if ($op->centre)<dt>{{ $t('op_where') }}</dt><dd>{{ $op->centre->name }}</dd>@endif
        @if ($op->seats)<dt>{{ $t('op_seats') }}</dt><dd>{{ $op->seats }}</dd>@endif
        @if ($op->project?->allowance_cents)<dt>{{ $t('op_allowance') }}</dt><dd>R {{ number_format($op->project->allowance_cents / 100, 0, '.', ' ') }} {{ $t('op_per_month') }}</dd>@endif
        @if ($op->closes_on)<dt>{{ $t('op_closes') }}</dt><dd>{{ $op->closes_on->translatedFormat('j F Y') }}</dd>@endif
      </dl>
    </div>
  </div>
</div></section>
@if ($op->requirements)
<section class="sec"><div class="w split">
  <h2>{{ $t('op_who') }}</h2>
  <p class="lead" style="color:var(--ink);white-space:pre-line">{{ $op->requirements }}</p>
</div></section>
@endif
<section class="sec sec-mist"><div class="w split">
  <h2>{{ $t('op_how') }}</h2>
  <ol class="steps">@foreach ($t('op_steps') as [$h, $txt])<li><h3>{{ $h }}</h3><p>{{ $txt }}</p></li>@endforeach</ol>
</div></section>
@if ($op->taking())
<section class="band"><div class="w">
  <div><h2>{{ $op->closes_on ? $t('op_band_closes', ['date' => $op->closes_on->translatedFormat('j F Y')]) : $t('band_title') }}</h2><p>{{ $t('apply_sub') }}</p></div>
  <a class="btn btn-a" href="{{ $u('/apply?opening='.$op->slug) }}">{{ $t('apply_now') }}</a>
</div></section>
@endif
@endsection
