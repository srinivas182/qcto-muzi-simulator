@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
@php($c = $color === 'error' ? '#B42318' : ($color === 'success' ? '#0B7A5C' : \App\Mail\MailBrand::current()['colour']))
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener" style="background-color: {{ $c }}; border-bottom: 10px solid {{ $c }}; border-left: 22px solid {{ $c }}; border-right: 22px solid {{ $c }}; border-top: 10px solid {{ $c }}; border-radius: 8px; color: #ffffff; font-weight: 600; font-size: 15px;">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
