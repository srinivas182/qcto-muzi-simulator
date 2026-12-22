{{-- LP-1c: the guides index. --}}
@extends('platform.layout')
@section('title', 'Guides for training providers | '.$name)
@section('description', 'Free guides for QCTO training providers: preparing for a site visit, running a learnership, and POPIA.')
@section('page', 'guides')
@section('main')
<section class="phero" style="padding-bottom:70px"><div class="w" style="grid-template-columns:1fr"><div><span class="kick">Guides</span><h1>Free guides for training providers.</h1>
<p class="lead">Plain-language guidance with the official sources linked. Useful whether or not you use the platform.</p></div></div></section>
<section class="sec"><div class="w">@include('platform._guides')</div></section>
@endsection
