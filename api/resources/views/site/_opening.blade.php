{{-- OB-7: one learnership opening as a row (home page and the openings list). --}}
<article class="row">
  <div>
    <h3><a href="{{ $u('/openings/'.$op->slug) }}" style="color:inherit;text-decoration:none">{{ $op->title }}</a></h3>
    <p>{{ $op->summary ? \Illuminate\Support\Str::limit($op->summary, 200) : $op->programme->title }}</p>
  </div>
  <dl class="meta">
    @if ($op->project)<dt>{{ $t('op_funded') }}</dt><dd>{{ $op->project->funding_seta }} {{ $t('op_type_'.$op->project->type) }}</dd>@endif
    @if ($op->company)<dt>{{ $t('op_company') }}</dt><dd>{{ $op->company->name }}</dd>@endif
    @if ($op->seats)<dt>{{ $t('op_seats') }}</dt><dd>{{ $op->seats }}</dd>@endif
    @if ($op->closes_on)<dt>{{ $t('op_closes') }}</dt><dd>{{ $op->closes_on->translatedFormat('j F Y') }}</dd>@endif
  </dl>
  <div class="acts">
    <a class="btn btn-a btn-sm" href="{{ $u('/apply?opening='.$op->slug) }}" aria-label="{{ $t('apply_now') }}: {{ $op->title }}">{{ $t('apply_now') }}</a>
    <a class="btn btn-o btn-sm" href="{{ $u('/openings/'.$op->slug) }}" aria-label="{{ $t('op_details') }}: {{ $op->title }}">{{ $t('op_details') }}</a>
  </div>
</article>
