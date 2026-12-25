@extends('site.layout', ['title' => $t('apply_title').' · '.$b['display_name'], 'description' => $t('apply_sub'), 'path' => '/apply'])
@php
    $e = fn (string $k) => isset($errors[$k]) ? $t('e_'.$errors[$k]) : null;
    $o = fn (string $k) => $old[$k] ?? '';
    $step = $step ?? 'id';
    $scan = $scan ?? null;
    $manual = $scan !== null && ! empty($scan['manual']);
    $passport = ($old['id_type'] ?? 'sa_id') === 'passport';
    $chosen = collect($site['list'])->firstWhere('code', $o('programme'));
    $c = $site['contact'] ?? [];
    $now = $step === 'id' ? 1 : 2;
    $kept = $kept ?? []; // OB-13 (Varad #1): files already uploaded, kept when the form came back with a mistake
    $keptNote = fn (string $k) => isset($kept[$k]) ? '<input type="hidden" name="kept_'.$k.'" value="'.e($kept[$k]['token']).'"><span class="ap-kept">'.e($t('kept', ['name' => $kept[$k]['name']])).'</span>' : '';
    $opening = $opening ?? null; // OB-7: applying through a learnership opening's link
    $sel = '<select id="programme" name="programme" required><option value="">'.e($t('choose')).'</option>'.collect($site['list'])->map(fn ($p) => '<option value="'.e($p['code']).'"'.($o('programme') === $p['code'] ? ' selected' : '').'>'.e($p['title']).'</option>')->implode('').'</select>';
@endphp
@section('main')
{{-- 20 Dec 2026 (Srini: "make it professional and modern; students must not get frustrated"): a branded panel with
     what happens next, a step bar, the form in short groups, and no dead end at the ID step. --}}
<section class="ap"><div class="w ap-grid">
  <aside class="ap-side">
    <p class="ap-kicker">{{ $t('aside_kicker') }}</p>
    <h1 class="ap-prog">{{ $opening?->title ?? $chosen['title'] ?? $t('aside_any') }}</h1>
    @if (! empty($chosen['summary']))<p class="ap-sum">{{ \Illuminate\Support\Str::limit($chosen['summary'], 180) }}</p>@endif
    <ul class="ap-points">@foreach ($t('aside_points') as $pt)<li>{{ $pt }}</li>@endforeach</ul>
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
        <li class="{{ $i + 1 < $now ? 'done' : ($i + 1 === $now ? 'now' : '') }}" @if ($i + 1 === $now) aria-current="step" @endif><span>{{ $i + 1 }}</span>{{ $label }}</li>
      @endforeach
    </ol>
    <h2 class="ap-title">{{ $t('apply_title') }}</h2>
    <p class="ap-lead">{{ $step === 'id' ? $t('id_step_sub') : $t('apply_sub') }}</p>
    @if ($opening)
      <div class="ap-opening" role="note"><b>{{ $t('op_applying', ['title' => $opening->title]) }}</b>
        <span>{{ collect([$opening->project ? $opening->project->funding_seta.' '.$t('op_type_'.$opening->project->type) : null, $opening->company?->name, $opening->closes_on ? $t('op_closes').' '.$opening->closes_on->translatedFormat('j F Y') : null])->filter()->implode(' · ') }}</span></div>
    @endif
    @if (isset($errors['opening']))<div class="alert" role="alert">{{ $t('e_opening_closed') }} <a href="{{ $u('/openings') }}">{{ $t('op_others') }}</a></div>
    @elseif (isset($errors['_']))<div class="alert" role="alert">{{ $t('e_busy') }}</div>@elseif ($errors !== [])<div class="alert" role="alert">{{ $t('e_fix') }}</div>@endif

    @if ($step === 'id')
    {{-- U7-3a: step 1 for an SA ID: a photo of the ID is read on our server and fills the form. --}}
    <form method="post" action="{{ $preview ? '#' : $u('/apply/id') }}" enctype="multipart/form-data">
      <div class="f {{ $e('programme') ? 'bad' : '' }}"><label for="programme">{{ $t('f_programme') }}</label>
        @if ($opening)<input type="hidden" name="programme" value="{{ $opening->programme->code }}"><p class="ap-fixed">{{ $opening->programme->title }}</p>@else{!! $sel !!}@endif</div>
      <input type="hidden" name="heard_from" value="{{ $o('heard_from') }}">
      <input type="hidden" name="opening" value="{{ $o('opening') }}">
      <input type="hidden" name="centre_id" value="{{ $o('centre_id') }}">
      <div class="f {{ $e('id_photo') ? 'bad' : '' }}"><label for="id_photo">{{ $t('f_id_photo') }}</label>
        <label class="ap-drop" for="id_photo">
          <svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2.2"/><path d="M14 10h4M14 13h3M6.5 16h5"/></svg>
          <span>{{ $t('f_id_file') }}</span>
          <input id="id_photo" name="id_photo" type="file" accept="image/jpeg,image/png,application/pdf" capture="environment" required>
        </label>
        @if ($e('id_photo'))<span class="err">{{ $e('id_photo') }}</span>@endif</div>
      <ul class="ap-tips">@foreach ($t('id_tips') as $tip)<li>{{ $tip }}</li>@endforeach</ul>
      {{-- OB-11 (Varad #14): the button turns grey and says it is reading, so the applicant knows the click worked (no script on this page). --}}
      <button class="btn btn-a ap-go" type="submit" @disabled($preview)><span class="go-idle">{{ $t('id_read_btn') }}</span><span class="go-busy">{{ $t('id_reading') }}</span></button>
      <p class="ap-alt"><a href="{{ $u('/apply?passport=1'.($opening ? '&opening='.$opening->slug : '')) }}">{{ $t('passport_instead') }}</a></p>
    </form>
    @else
    <form method="post" action="{{ $preview ? '#' : $u('/apply') }}" enctype="multipart/form-data">
      <input type="hidden" name="t" value="{{ $stamp }}">
      <input type="hidden" name="opening" value="{{ $o('opening') }}">
      <div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>

      <fieldset class="ap-group"><legend>{{ $t('sec_identity') }}</legend>
        <div class="f {{ $e('programme') ? 'bad' : '' }}"><label for="programme">{{ $t('f_programme') }}</label>
          @if ($opening)<input type="hidden" name="programme" value="{{ $opening->programme->code }}"><p class="ap-fixed">{{ $opening->programme->title }}</p>@else{!! $sel !!}@endif
          @if ($e('programme'))<span class="err">{{ $e('programme') }}</span>@endif</div>
        @if ($scan)
          <input type="hidden" name="id_type" value="sa_id"><input type="hidden" name="id_scan" value="{{ $scan['token'] }}">
          @if ($manual)
            {{-- 20 Dec 2026: the photo could not be read: no dead end, the applicant types the number. --}}
            <div class="ap-note" role="status">{{ $t(($scan['problem'] ?? null) === 'id_checksum' ? 'id_checksum' : 'id_manual') }} <a href="{{ $u('/apply') }}">{{ $t('id_retake') }}</a></div>
            <div class="f {{ $e('id_number') ? 'bad' : '' }}"><label for="id_number">{{ $t('f_sa_id_number') }}</label>
              <input id="id_number" name="id_number" inputmode="numeric" autocomplete="off" required maxlength="16" pattern="[0-9 ]{13,16}" aria-describedby="id_need"><span class="need" id="id_need">{{ $t('need_id') }}</span>
              @if ($e('id_number'))<span class="err">{{ $e('id_number') }}</span>@endif</div>
          @else
            <div class="ap-ok" role="status">{{ $t('id_read_ok', ['last4' => $scan['last4']]) }}</div>
          @endif
        @elseif (! $passport)
          <div class="f bad"><span class="err">{{ $t('e_id_scan') }}</span> <a href="{{ $u('/apply') }}">{{ $t('id_read_btn') }}</a></div>
        @endif
        <div class="row2">
          <div class="f {{ $e('first_names') ? 'bad' : '' }}"><label for="first_names">{{ $t('f_first_names') }}</label><input id="first_names" name="first_names" value="{{ $o('first_names') }}" autocomplete="given-name" required maxlength="120">@if ($e('first_names'))<span class="err">{{ $e('first_names') }}</span>@endif</div>
          <div class="f {{ $e('surname') ? 'bad' : '' }}"><label for="surname">{{ $t('f_surname') }}</label><input id="surname" name="surname" value="{{ $o('surname') }}" autocomplete="family-name" required maxlength="120">@if ($e('surname'))<span class="err">{{ $e('surname') }}</span>@endif</div>
        </div>
        @if ($passport && ! $scan)
        <input type="hidden" name="id_type" value="passport">
        <div class="row2">
          <div class="f {{ $e('id_number') ? 'bad' : '' }}"><label for="id_number">{{ $t('f_passport_number') }}</label><input id="id_number" name="id_number" autocomplete="off" required maxlength="30">@if ($e('id_number'))<span class="err">{{ $e('id_number') }}</span>@endif</div>
          <div class="f {{ $e('id_photo') ? 'bad' : '' }}"><label for="id_photo">{{ $t('f_passport_photo') }}</label><input id="id_photo" name="id_photo" type="file" accept="image/jpeg,image/png,application/pdf" @if (! isset($kept['id_photo'])) required @endif>{!! $keptNote('id_photo') !!}@if ($e('id_photo'))<span class="err">{{ $e('id_photo') }}</span>@endif</div>
        </div>
        <p class="ap-alt" style="margin:-6px 0 14px"><a href="{{ $u('/apply') }}">{{ $t('sa_id_instead') }}</a></p>
        @endif
        {{-- 20 Dec 2026: the ID file already uploaded can be the certified copy: no second upload. --}}
        <div class="ap-cert">
          <label class="check"><input type="checkbox" name="certified_same" value="1" @checked(!empty($old['certified_same']))> <span>{{ $t('certified_same') }}</span></label>
          <div class="row2">
            <div class="f ap-cert-file"><label for="certified_copy">{{ $t('f_certified') }}</label><input id="certified_copy" name="certified_copy" type="file" accept="image/jpeg,image/png,application/pdf">{!! $keptNote('certified_copy') !!}</div>
            <div class="f {{ $e('certified_on') ? 'bad' : '' }}"><label for="certified_on">{{ $t('f_certified_on') }}</label>{{-- OB-11 (Varad #15): the browser checks the date before sending: not in the future, not older than 6 months. --}}<input id="certified_on" name="certified_on" type="date" min="{{ today()->subMonths(6)->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ $o('certified_on') }}" aria-describedby="cert_need"><span class="need" id="cert_need">{{ $t('need_cert') }}</span>@if ($e('certified_on'))<span class="err">{{ $e('certified_on') }}</span>@endif</div>
          </div>
          <p class="ap-hint">{{ $t('certified_hint') }}</p>
        </div>
      </fieldset>

      <fieldset class="ap-group"><legend>{{ $t('sec_contact') }}</legend>
        <div class="row2">
          <div class="f {{ $e('phone') ? 'bad' : '' }}"><label for="phone">{{ $t('f_phone') }}</label><div style="display:flex;gap:8px">{{-- 21 Dec 2026: the same country code as sign-in, so this number signs in later --}}
            <select name="phone_cc" aria-label="Country code" style="width:110px;flex:none">@foreach (['+27' => '🇿🇦', '+263' => '🇿🇼', '+267' => '🇧🇼', '+266' => '🇱🇸', '+268' => '🇸🇿', '+258' => '🇲🇿', '+264' => '🇳🇦', '+260' => '🇿🇲', '+265' => '🇲🇼', '+254' => '🇰🇪', '+234' => '🇳🇬', '+91' => '🇮🇳', '+44' => '🇬🇧', '+1' => '🇺🇸'] as $cc => $flag)<option value="{{ $cc }}" @selected(($old['phone_cc'] ?? '+27') === $cc)>{{ $flag }} {{ $cc }}</option>@endforeach</select>
            <input id="phone" name="phone" type="tel" value="{{ $o('phone') }}" autocomplete="tel-national" required maxlength="20" style="flex:1;min-width:0"></div>@if ($e('phone'))<span class="err">{{ $e('phone') }}</span>@endif</div>
          <div class="f {{ $e('email') ? 'bad' : '' }}"><label for="email">{{ $t('f_email') }}</label><input id="email" name="email" type="email" value="{{ $o('email') }}" autocomplete="email" maxlength="190" aria-describedby="email_need"><span class="need" id="email_need">{{ $t('need_email') }}</span>@if ($e('email'))<span class="err">{{ $e('email') }}</span>@endif</div>
        </div>
        @if (count($site['centres']) > 1)
        <div class="f"><label for="centre_id">{{ $t('f_centre') }}</label><select id="centre_id" name="centre_id"><option value="">{{ $t('any_centre') }}</option>@foreach ($site['centres'] as $ce)<option value="{{ $ce['id'] }}" @selected($o('centre_id') === $ce['id'])>{{ $ce['name'] }}</option>@endforeach</select></div>
        @endif
      </fieldset>

      <fieldset class="ap-group"><legend>{{ $t('sec_about') }}</legend>
        {{-- 20 Dec 2026 (Srini): a date picker, from today onwards. --}}
        <div class="f {{ $e('start') ? 'bad' : '' }}"><label for="start">{{ $t('f_start') }}</label><input id="start" name="start" type="date" min="{{ now()->toDateString() }}" value="{{ preg_match('/^\d{4}-\d{2}-\d{2}$/', $o('start')) ? $o('start') : '' }}">@if ($e('start'))<span class="err">{{ $e('start') }}</span>@endif</div>
        <div class="row2">
          <div class="f"><label for="highest_grade">{{ $t('f_grade') }}</label><select id="highest_grade" name="highest_grade"><option value="">{{ $t('choose') }}</option>@foreach ($t('grades') as $k => $v)<option value="{{ $k }}" @selected($o('highest_grade') === $k)>{{ $v }}</option>@endforeach</select></div>
          <div class="f"><label for="heard_from">{{ $t('f_heard') }}</label><select id="heard_from" name="heard_from"><option value="">{{ $t('choose') }}</option>@foreach ($t('heard') as $k => $v)<option value="{{ $k }}" @selected($o('heard_from') === $k)>{{ $v }}</option>@endforeach</select></div>
        </div>
        {{-- 20 Dec 2026: an optional CV. --}}
        <div class="f {{ $e('cv') ? 'bad' : '' }}"><label for="cv">{{ $t('f_cv') }}</label>
          <input id="cv" name="cv" type="file" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
          {!! $keptNote('cv') !!}
          <span class="ap-hint" style="margin:0">{{ $t('cv_hint_only') }}</span>
          @if ($e('cv'))<span class="err">{{ $e('cv') }}</span>@endif</div>
        @if ($opening && ($opening->company || $opening->project))
          {{-- OB-7: the CV goes to the host company only if the applicant says so. --}}
          <div class="f"><label class="check"><input type="checkbox" name="cv_share" value="1" @checked(!empty($old['cv_share']))> <span>{{ $opening->company ? $t('op_cv_share', ['company' => $opening->company->name]) : $t('op_cv_share_any') }}</span></label></div>
        @endif
      </fieldset>

      <div class="f {{ $e('consent') ? 'bad' : '' }}"><label class="check"><input type="checkbox" name="consent" value="1" @checked(!empty($old['consent']))> <span>{{ $t('consent', ['academy' => $b['display_name']]) }} <a href="/privacy" target="_blank" rel="noopener">{{ $t('read_privacy') }}</a></span></label>@if ($e('consent'))<span class="err">{{ $e('consent') }}</span>@endif</div>
      <button class="btn btn-a ap-go" type="submit" @disabled($preview)><span class="go-idle">{{ $t('submit') }}</span><span class="go-busy">{{ $t('sending') }}</span></button>
    </form>
    @endif
    <p class="ap-secure"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>{{ $t('secure_note') }}</p>
  </div>
</div></section>
@endsection
