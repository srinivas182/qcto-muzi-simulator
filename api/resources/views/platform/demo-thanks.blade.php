{{-- OB-1, LP-1a: after "Book a Demo" on the platform website. --}}
@extends('platform.layout')
@section('title', 'Thank you | '.$name)
@section('page', 'thanks')
@section('nodemo', '1')
@section('css')
.thanks{background:var(--night);color:#fff;padding:110px 0 120px}.thanks h1{font-size:clamp(38px,5vw,64px);max-width:16ch}.thanks .lead{color:#C9C8E6;margin-top:20px}
@endsection
@section('main')
<section class="thanks"><div class="w">
  <h1>Thank you. We will be in touch.</h1>
  <p class="lead">We have your request for a demo and will contact you within one working day to set a time that suits your team.</p>
  <div class="cta"><a class="btn b-gold" href="/">Back to {{ $name }}</a>@if ($start)<a class="btn b-line" href="{{ $start }}">{{ $trial_cta }}</a>@endif</div>
</div></section>
@endsection
