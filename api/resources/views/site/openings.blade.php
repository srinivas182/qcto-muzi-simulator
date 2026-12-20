@extends('site.layout', ['title' => $t('op_title').' · '.$b['display_name'], 'description' => $t('op_sub'), 'path' => '/openings'])
@section('main')
<section class="sec"><div class="w">
  <div class="head"><h1>{{ $t('op_title') }}</h1><p class="lead">{{ $t('op_sub') }}</p></div>
  @if ($openings->isEmpty())
    <p class="lead">{{ $t('op_none') }} <a href="{{ $u('/#programmes') }}">{{ $t('all_programmes') }}</a></p>
  @else
    <div class="rows">@foreach ($openings as $op)@include('site._opening', ['op' => $op])@endforeach</div>
  @endif
</div></section>
@endsection
