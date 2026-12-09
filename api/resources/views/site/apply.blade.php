@extends('site.layout', ['title' => $t('apply_title').' · '.$b['display_name'], 'description' => $t('apply_sub'), 'path' => '/apply'])
@php
    $e = fn (string $k) => isset($errors[$k]) ? $t('e_'.$errors[$k]) : null;
    $o = fn (string $k) => $old[$k] ?? '';
@endphp
@section('main')
<section class="sec" style="padding-top:56px"><div class="w form">
  <h1>{{ $t('apply_title') }}</h1>
  <p class="lead" style="margin:12px 0 32px">{{ $t('apply_sub') }}</p>
  @if (isset($errors['_']))<div class="alert" role="alert">{{ $t('e_busy') }}</div>@elseif ($errors !== [])<div class="alert" role="alert">{{ $t('e_fix') }}</div>@endif
  <form method="post" action="{{ $preview ? '#' : $u('/apply') }}" novalidate>
    <input type="hidden" name="t" value="{{ $stamp }}">
    <div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
    <div class="f {{ $e('programme') ? 'bad' : '' }}"><label for="programme">{{ $t('f_programme') }}</label>
      <select id="programme" name="programme" required><option value="">{{ $t('choose') }}</option>@foreach ($site['list'] as $p)<option value="{{ $p['code'] }}" @selected($o('programme') === $p['code'])>{{ $p['title'] }}</option>@endforeach</select>
      @if ($e('programme'))<span class="err">{{ $e('programme') }}</span>@endif</div>
    <div class="row2">
      <div class="f {{ $e('first_names') ? 'bad' : '' }}"><label for="first_names">{{ $t('f_first_names') }}</label><input id="first_names" name="first_names" value="{{ $o('first_names') }}" autocomplete="given-name" required maxlength="120">@if ($e('first_names'))<span class="err">{{ $e('first_names') }}</span>@endif</div>
      <div class="f {{ $e('surname') ? 'bad' : '' }}"><label for="surname">{{ $t('f_surname') }}</label><input id="surname" name="surname" value="{{ $o('surname') }}" autocomplete="family-name" required maxlength="120">@if ($e('surname'))<span class="err">{{ $e('surname') }}</span>@endif</div>
    </div>
    <div class="row2">
      <div class="f"><label for="id_type">{{ $t('f_id_type') }}</label><select id="id_type" name="id_type"><option value="sa_id">{{ $t('sa_id') }}</option><option value="passport" @selected($o('id_type') === 'passport')>{{ $t('passport') }}</option></select></div>
      <div class="f {{ $e('id_number') ? 'bad' : '' }}"><label for="id_number">{{ $t('f_id_number') }}</label><input id="id_number" name="id_number" inputmode="numeric" autocomplete="off" required maxlength="30">@if ($e('id_number'))<span class="err">{{ $e('id_number') }}</span>@endif</div>
    </div>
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
</div></section>
@endsection
