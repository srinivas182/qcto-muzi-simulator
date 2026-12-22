{{-- LP-1c: the three guides as cards. --}}
<div class="guides">@foreach (\App\Sites\PlatformGuides::GUIDES as $gslug => $g)
<a class="g" href="/guides/{{ $gslug }}"><div class="c" style="background:{{ $g['colour'] }}">{{ $g['n'] }}</div><div class="t"><h3>{{ $g['title'] }}</h3><p>{{ $g['short'] }}</p></div></a>
@endforeach</div>
