{{-- W7: a job card, the website's signature element. $s: code, title, summary, minutes, kit; $prog: programme title (optional). --}}
<article class="job">
  <div class="jh"><b>{{ $s['code'] ?? '' }}</b><span>{{ $prog ?? '' }}</span></div>
  <h3>{{ $s['title'] }}</h3>
  <p>{{ \Illuminate\Support\Str::limit($s['summary'] ?? '', 130) }}</p>
  <div class="jf"><span class="kit">@include('site.icons', ['kit' => $s['kit'] ?? 'bench']){{ $t('kit_'.($s['kit'] ?? 'bench')) }}</span><span>{{ $t('minutes', ['n' => $s['minutes'] ?? 5]) }}</span></div>
</article>
