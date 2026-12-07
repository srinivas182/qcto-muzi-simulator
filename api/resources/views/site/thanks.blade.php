@extends('site.layout', ['title' => $t('thanks_title', ['name' => $name]), 'description' => $t('apply_sub'), 'path' => '/apply'])
@section('main')
<section><div class="w" style="max-width:640px;text-align:center">
  <div class="ico" style="margin:0 auto 16px;width:64px;height:64px;border-radius:99px">@include('site.icons', ['kit' => 'star'])</div>
  <h1 style="font-size:32px;margin:0 0 8px">{{ $t('thanks_title', ['name' => $name]) }}</h1>
  @if ($programme !== '')<p>{{ $t('thanks_body', ['programme' => $programme]) }}</p>@endif
  <ol style="text-align:left;display:inline-block;margin:16px auto">@foreach ($t('thanks_next') as $line)<li>{{ $line }}</li>@endforeach</ol>
  <p><a class="btn" href="{{ $u('/') }}">{{ $t('back_home') }}</a></p>
</div></section>
@endsection
