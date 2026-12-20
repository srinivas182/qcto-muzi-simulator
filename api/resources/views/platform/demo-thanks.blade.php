{{-- OB-1: after "Book a demo" on the platform's landing page. --}}
@php
    $p1 = $brand['primary']; $acc = $brand['accent']; $nav = $brand['nav'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Thank you: {{ $name }}</title>
@include('site._css', ['layout' => 'clean'])
</head>
<body>
<main><section class="hero"><div class="w">
  <div>
    <h1>Thank you. We will be in touch.</h1>
    <p class="lead">We have your request for a demo and will contact you within one working day to set a time that suits your team.</p>
    <div class="cta"><a class="btn btn-a" href="/">Back to {{ $name }}</a>@if ($start)<a class="btn btn-o" href="{{ $start }}">{{ $trial_days > 0 ? "Start a free {$trial_days}-day trial" : 'Set up your academy' }}</a>@endif</div>
  </div>
</div></section></main>
<footer class="foot"><div class="w"><div class="base"><span>© {{ date('Y') }} {{ $name }}</span><a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">Developed and Maintained by Mayura Consultancy Services</a></div></div></footer>
</body>
</html>
