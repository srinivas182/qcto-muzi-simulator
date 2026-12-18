@extends('site.layout', ['title' => $t('apply_title').' · '.$b['display_name'], 'description' => $t('apply_sub'), 'path' => '/apply'])
@php
    $e = fn (string $k) => isset($errors[$k]) ? $t('e_'.$errors[$k]) : null;
    $o = fn (string $k) => $old[$k] ?? '';
    $step = $step ?? 'id';
    $scan = $scan ?? null;
    $passport = ($old['id_type'] ?? 'sa_id') === 'passport';
@endphp
@section('main')
<section class="sec" style="padding-top:56px"><div class="w form">
  <h1>{{ $t('apply_title') }}</h1>
  <p class="lead" style="margin:12px 0 32px">{{ $step === 'id' ? $t('id_step_sub') : $t('apply_sub') }}</p>
  @if (isset($errors['_']))<div class="alert" role="alert">{{ $t('e_busy') }}</div>@elseif ($errors !== [])<div class="alert" role="alert">{{ $t('e_fix') }}</div>@endif

  @if ($step === 'id')
  {{-- U7-3a: step 1 for an SA ID: a photo of the ID is read on our server and fills the form. --}}
  <form method="post" action="{{ $preview ? '#' : $u('/apply/id') }}" enctype="multipart/form-data" novalidate>
    <div class="f {{ $e('programme') ? 'bad' : '' }}"><label for="programme">{{ $t('f_programme') }}</label>
      <select id="programme" name="programme" required><option value="">{{ $t('choose') }}</option>@foreach ($site['list'] as $p)<option value="{{ $p['code'] }}" @selected($o('programme') === $p['code'])>{{ $p['title'] }}</option>@endforeach</select></div>
    <input type="hidden" name="heard_from" value="{{ $o('heard_from') }}">
    <div class="f {{ $e('id_photo') ? 'bad' : '' }}"><label for="id_photo">{{ $t('f_id_photo') }}</label>
      <input id="id_photo" name="id_photo" type="file" accept="image/jpeg,image/png,application/pdf" capture="environment" required>
      @if ($e('id_photo'))<span class="err">{{ $e('id_photo') }}</span>@endif</div>
    <ul class="lead" style="font-size:15px;margin:0 0 20px 18px">@foreach ($t('id_tips') as $tip)<li>{{ $tip }}</li>@endforeach</ul>
    <button class="btn btn-a" type="submit" @disabled($preview)>{{ $t('id_read_btn') }}</button>
    <p style="margin-top:16px"><a href="{{ $u('/apply?passport=1') }}">{{ $t('passport_instead') }}</a></p>
  </form>
  @else
  <form method="post" action="{{ $preview ? '#' : $u('/apply') }}" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="t" value="{{ $stamp }}">
    <div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
    <div class="f {{ $e('programme') ? 'bad' : '' }}"><label for="programme">{{ $t('f_programme') }}</label>
      <select id="programme" name="programme" required><option value="">{{ $t('choose') }}</option>@foreach ($site['list'] as $p)<option value="{{ $p['code'] }}" @selected($o('programme') === $p['code'])>{{ $p['title'] }}</option>@endforeach</select>
      @if ($e('programme'))<span class="err">{{ $e('programme') }}</span>@endif</div>
    @if ($scan)
      <input type="hidden" name="id_type" value="sa_id"><input type="hidden" name="id_scan" value="{{ $scan['token'] }}">
      <div class="alert" role="status" style="background:#E6F6F1;color:#0B5E47">{{ $t('id_read_ok', ['last4' => $scan['last4']]) }}</div>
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
      <div class="f {{ $e('id_photo') ? 'bad' : '' }}"><label for="id_photo">{{ $t('f_passport_photo') }}</label><input id="id_photo" name="id_photo" type="file" accept="image/jpeg,image/png,application/pdf" required>@if ($e('id_photo'))<span class="err">{{ $e('id_photo') }}</span>@endif</div>
    </div>
    <p style="margin:-8px 0 16px"><a href="{{ $u('/apply') }}">{{ $t('sa_id_instead') }}</a></p>
    @endif
    <div class="row2">
      <div class="f"><label for="certified_copy">{{ $t('f_certified') }}</label><input id="certified_copy" name="certified_copy" type="file" accept="image/jpeg,image/png,application/pdf"></div>
      <div class="f {{ $e('certified_on') ? 'bad' : '' }}"><label for="certified_on">{{ $t('f_certified_on') }}</label><input id="certified_on" name="certified_on" type="date" value="{{ $o('certified_on') }}">@if ($e('certified_on'))<span class="err">{{ $e('certified_on') }}</span>@endif</div>
    </div>
    <p class="lead" style="font-size:14px;margin:-8px 0 16px">{{ $t('certified_hint') }}</p>
    <div class="row2">
      <div class="f {{ $e('phone') ? 'bad' : '' }}"><label for="phone">{{ $t('f_phone') }}</label><input id="phone" name="phone" type="tel" value="{{ $o('phone') }}" autocomplete="tel" required maxlength="20">@if ($e('phone'))<span class="err">{{ $e('phone') }}</span>@endif</div>
      <div class="f {{ $e('email') ? 'bad' : '' }}"><label for="email">{{ $t('f_email') }}</label><input id="email" name="email" type="email" value="{{ $o('email') }}" autocomplete="email" maxlength="190">@if ($e('email'))<span class="err">{{ $e('email') }}</span>@endif</div>
    </div>
    @if (count($site['centres']) > 1)
    <div class="f"><label for="centre_id">{{ $t('f_centre') }}</label><select id="centre_id" name="centre_id"><option value="">{{ $t('any_centre') }}</option>@foreach ($site['centres'] as $ce)<option value="{{ $ce['id'] }}" @selected($o('centre_id') === $ce['id'])>{{ $ce['name'] }}</option>@endforeach</select></div>
    @endif
    <div class="f"><label for="start">{{ $t('f_start') }}</label><input id="start" name="start" value="{{ $o('start') }}" maxlength="40"></div>
    <div class="row2">
      <div class="f"><label for="highest_grade">{{ $t('f_grade') }}</label><select id="highest_grade" name="highest_grade"><option value="">{{ $t('choose') }}</option>@foreach ($t('grades') as $k => $v)<option value="{{ $k }}" @selected($o('highest_grade') === $k)>{{ $v }}</option>@endforeach</select></div>
      <div class="f"><label for="heard_from">{{ $t('f_heard') }}</label><select id="heard_from" name="heard_from"><option value="">{{ $t('choose') }}</option>@foreach ($t('heard') as $k => $v)<option value="{{ $k }}" @selected($o('heard_from') === $k)>{{ $v }}</option>@endforeach</select></div>
    </div>
    <div class="f {{ $e('consent') ? 'bad' : '' }}"><label class="check"><input type="checkbox" name="consent" value="1" @checked(!empty($old['consent']))> <span>{{ $t('consent', ['academy' => $b['display_name']]) }}</span></label>@if ($e('consent'))<span class="err">{{ $e('consent') }}</span>@endif</div>
    <button class="btn btn-a" type="submit" @disabled($preview)>{{ $t('submit') }}</button>
  </form>
  @endif
</div></section>
@endsection
