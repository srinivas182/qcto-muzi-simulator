<x-mail::message>
{{-- Greeting --}}
{{-- OB-5: a personal greeting ("Hi Lilli,"); a plain "Hello," when the name is not known. --}}
@if (! empty($greeting))
## {{ $greeting }}
@else
## Hello,
@endif

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{!! nl2br(e($salutation)) !!}
@else
Kind regards,<br>
The {{ \App\Mail\MailBrand::current()['name'] }} team
@endif

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
@lang(
    "If the \":actionText\" button does not work, copy this link into your browser:",
    [
        'actionText' => $actionText,
    ]
) <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
