{{-- OB-5 (20 Dec 2026): one branded layout for every email: the sender's name, logo and colour on top, the message on a
     white card, the sender's contact details, and the locked "Developed and Maintained by Mayura Consultancy Services". --}}
@php($brand = \App\Mail\MailBrand::current())
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<tr>
<td class="header" style="padding: 28px 0 18px; text-align: center;">
<a href="{{ $brand['url'] }}" style="display: inline-block; text-decoration: none;">
@if ($brand['logo'])
<img src="{{ $brand['logo'] }}" alt="{{ $brand['name'] }}" style="max-height: 52px; max-width: 220px; border: 0;">
@else
<table role="presentation" cellpadding="0" cellspacing="0" style="margin: 0 auto;"><tr>
<td style="background: {{ $brand['colour'] }}; color: #ffffff; width: 40px; height: 40px; border-radius: 10px; text-align: center; vertical-align: middle; font-weight: 700; font-size: 16px; font-family: Arial, sans-serif;">{{ $brand['initials'] }}</td>
<td style="padding-left: 12px; font-size: 20px; font-weight: 700; color: #1B1D29; font-family: Arial, sans-serif;">{{ $brand['name'] }}</td>
</tr></table>
@endif
</a>
</td>
</tr>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
**{{ $brand['name'] }}**@if ($brand['phone']) · {{ $brand['phone'] }}@endif @if ($brand['email']) · [{{ $brand['email'] }}](mailto:{{ $brand['email'] }})@endif<br>
@if ($brand['academy'])[{{ preg_replace('#^https?://#', '', $brand['url']) }}]({{ $brand['url'] }})<br>@endif
Developed and Maintained by [Mayura Consultancy Services](https://www.mayuraconsultancy.com)
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
