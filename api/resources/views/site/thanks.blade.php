@extends('site.layout', ['title' => $t('thanks_title', ['name' => $name]), 'description' => $t('apply_sub'), 'path' => '/apply'])
@section('main')
<section class="sec" style="padding-top:56px"><div class="w form">
  <h1>{{ $t('thanks_title', ['name' => $name]) }}</h1>
  @if ($programme !== '')<p class="lead" style="margin-top:12px">{{ $t('thanks_body', ['programme' => $programme]) }}</p>@endif
  <ol class="steps" style="margin:40px 0;grid-template-columns:1fr">@foreach ($t('thanks_next') as $line)<li><p style="color:var(--ink)">{{ $line }}</p></li>@endforeach</ol>
  <p><a class="btn btn-a" href="{{ $u('/') }}">{{ $t('back_home') }}</a></p>
</div></section>
@endsection
