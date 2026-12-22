{{-- LP-1b: the site-visit self-check (ten yes/no questions); answered on /site-visit-check, nothing saved. --}}
<form class="qz" method="get" action="/site-visit-check">
  <ol>
  @foreach (\App\Sites\PlatformTools::CHECK as $key => [$q, $fix])
    <li><fieldset><legend>{{ $q }}</legend>
      <label><input type="radio" name="{{ $key }}" value="yes" required @checked(($answers[$key] ?? null) === 'yes')><span>Yes</span></label>
      <label><input type="radio" name="{{ $key }}" value="no" @checked(($answers[$key] ?? null) === 'no')><span>No</span></label>
    </fieldset></li>
  @endforeach
  </ol>
  <button class="btn b-ink" type="submit">See My Score</button>
  <p class="sample">We don’t save your answers.</p>
</form>
