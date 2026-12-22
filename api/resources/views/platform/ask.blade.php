{{-- LP-2: "Ask Julo": answers only from the website's own words. No JavaScript, no cookies. --}}
@extends('platform.layout')
@section('title', 'Ask Julo | '.$name)
@section('description', 'Ask a question about the platform. Julo answers from this website’s own pages.')
@section('page', 'ask')
@section('css')
.askw{max-width:820px}.askf{display:grid;gap:12px;margin-top:8px}.askf textarea{font:inherit;font-size:17px;border:1px solid #CFD1E0;border-radius:14px;padding:14px 16px;width:100%;min-height:110px;resize:vertical;color:var(--ink)}
.askf button{border:0;cursor:pointer;font:inherit;font-weight:600;justify-self:start}.askf .hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
.popia{font-size:14px;color:var(--ink2)}.ans{margin-top:30px;border-radius:18px;padding:24px 26px;background:var(--mist);border:1px solid var(--line)}
.ans .who{display:flex;gap:10px;align-items:center;font-weight:600}.ans .who i{width:30px;height:30px;border-radius:50%;background:var(--brand);color:#fff;display:grid;place-items:center;font-style:normal;font-size:13px}
.ans p{margin-top:12px;font-size:18px;line-height:1.65}.ans .q{font-size:15px;color:var(--ink2);margin-top:0}.ans ul{margin-top:14px;padding:0;list-style:none;display:flex;gap:8px;flex-wrap:wrap}.ans li a{display:inline-block;border:1px solid var(--line);background:#fff;border-radius:999px;padding:7px 14px;font-size:14px;font-weight:600;color:var(--brand)}
.prob{margin-top:20px;background:#FCEFDF;color:#7A4A12;border-radius:12px;padding:14px 16px;font-weight:600}
.try{margin-top:28px;display:flex;gap:8px;flex-wrap:wrap}.try button{border:1px solid var(--line);background:#fff;border-radius:999px;padding:8px 14px;font:inherit;font-size:14.5px;cursor:pointer}
@endsection
@section('main')
<section class="phero" style="padding-bottom:70px"><div class="w" style="grid-template-columns:1fr"><div><span class="kick">Ask Julo</span><h1>Ask a question about the platform.</h1>
<p class="lead">Julo answers from this website’s own pages and links you to where it found the answer. For anything else, book a demo and our team will help.</p></div></div></section>
<section class="sec" style="padding-top:56px"><div class="w askw">
@if (! $available)
  <p class="prob">Julo is not available right now. Use the demo form below and our team will answer your question.</p>
@else
  @if ($result)
  <div class="ans" aria-live="polite"><p class="q">You asked: {{ $question }}</p><div class="who" style="margin-top:12px"><i aria-hidden="true">J</i>Julo</div><p>{{ $result['answer'] }}</p>
    @if ($result['links'] !== [])<ul>@foreach ($result['links'] as $l)<li><a href="{{ $l['path'] }}">{{ $l['title'] }}</a></li>@endforeach</ul>@endif
  </div>
  @endif
  @if ($problem)<p class="prob" role="alert">{{ $problem }}</p>@endif
  <form class="askf" method="post" action="/ask" style="margin-top:30px">
    <input type="hidden" name="t" value="{{ $form_t }}">
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <label for="q" style="font-weight:600">{{ $result ? 'Ask another question' : 'Your question' }}</label>
    <textarea id="q" name="question" required minlength="3" maxlength="{{ \App\Sites\WebsiteAssistant::MAX_LENGTH }}" placeholder="e.g. Does it work for learners without laptops?">{{ $result ? '' : $question }}</textarea>
    <p class="popia">Please don’t include personal details (ID numbers, email addresses or phone numbers). We keep the questions people ask, without any details about who asked, to improve this website.</p>
    <button class="btn b-brand" type="submit">Ask Julo</button>
  </form>
  <div class="try" aria-label="Questions people ask">
    @foreach (['How does attendance work?', 'Which programmes are ready?', 'Is the website included?', 'How is learner data protected?'] as $s)
    <form method="post" action="/ask"><input type="hidden" name="t" value="{{ $form_t }}"><input type="hidden" name="question" value="{{ $s }}"><button type="submit">{{ $s }}</button></form>
    @endforeach
  </div>
@endif
</div></section>
@endsection
