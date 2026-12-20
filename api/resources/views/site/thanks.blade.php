@extends('site.layout', ['title' => $t('thanks_title', ['name' => $name]), 'description' => $t('apply_sub'), 'path' => '/apply'])
@php
    $chosen = collect($site['list'])->firstWhere('title', $programme);
    $c = $site['contact'] ?? [];
@endphp
@section('main')
{{-- 20 Dec 2026 (Srini: "after apply it became a box"): the same branded layout as the apply page: what was sent, the
     reference, what happens next as a timeline, and something to do while waiting. --}}
<section class="ap"><div class="w ap-grid">
  <aside class="ap-side">
    <p class="ap-kicker">{{ $t('aside_kicker') }}</p>
    <h1 class="ap-prog">{{ $programme !== '' ? $programme : $t('aside_any') }}</h1>
    @if (! empty($chosen['summary']))<p class="ap-sum">{{ \Illuminate\Support\Str::limit($chosen['summary'], 180) }}</p>@endif
    @if (! empty($c['phone']) || ! empty($c['email']))
      <div class="ap-contact"><b>{{ $t('aside_contact') }}</b>
        @if (! empty($c['phone']))<a href="tel:{{ preg_replace('/[^+0-9]/', '', (string) $c['phone']) }}">{{ $c['phone'] }}</a>@endif
        @if (! empty($c['email']))<a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>@endif
      </div>
    @endif
  </aside>

  <div class="ap-card">
    <ol class="ap-steps" aria-label="{{ $t('apply_title') }}">
      @foreach ($t('steps') as $i => $label)
        <li class="{{ $i < 2 ? 'done' : 'now' }}" @if ($i === 2) aria-current="step" @endif><span>{{ $i < 2 ? '✓' : $i + 1 }}</span>{{ $label }}</li>
      @endforeach
    </ol>
    <div class="ty-head">
      <span class="ty-tick" aria-hidden="true"><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
      <div>
        <p class="ap-kicker" style="color:#0B7A5C">{{ $t('thanks_kicker') }}</p>
        <h2 class="ap-title">{{ $t('thanks_title', ['name' => $name]) }}</h2>
      </div>
    </div>
    @if ($programme !== '')<p class="ap-lead">{{ $t('thanks_body', ['programme' => $programme]) }}</p>@endif
    @if (($ref ?? '') !== '')<p class="ty-ref">{{ $t('thanks_ref', ['ref' => $ref]) }}</p>@endif

    <h3 class="ty-next">{{ $t('thanks_next_title') }}</h3>
    <ol class="ty-line">@foreach ($t('thanks_next') as $i => $line)<li><span>{{ $i + 1 }}</span><p>{{ $line }}</p></li>@endforeach</ol>
    <p class="ap-hint" style="margin:0 0 22px">{{ $t('thanks_email') }}</p>

    <div class="ty-actions">
      @if (! empty($chosen['try']) && ! empty($chosen['slug']))<a class="btn btn-a" href="{{ $u('/try/'.$chosen['slug']) }}">{{ $t('thanks_try') }}</a>@elseif ($site['try'] ?? false)<a class="btn btn-a" href="{{ $u('/try') }}">{{ $t('thanks_try') }}</a>@endif
      <a class="btn btn-o" href="{{ $u('/') }}">{{ $t('back_home') }}</a>
    </div>
  </div>
</div></section>
@endsection
