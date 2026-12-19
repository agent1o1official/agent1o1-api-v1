<x-mail::message>
{{-- Greeting --}}
@if (! empty($greeting))
# {{ $greeting }}
@else
@if ($level === 'error')
# @lang('Action needed')
@else
# @lang('Hi there,')
@endif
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

{{-- Sign-off --}}
@lang('Thanks,')<br>
@lang('The :brand team', ['brand' => config('mail.brand.name')])

{{-- Subcopy: why the email was sent, then the button's link spelled out --}}
@if (! empty($salutation) || isset($actionText))
<x-slot:subcopy>
@if (! empty($salutation))
{{ $salutation }}

@endif
@isset($actionText)
@lang(
    "If the \":actionText\" button doesn't work, copy and paste this link into your browser:",
    [
        'actionText' => $actionText,
    ]
) <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
@endisset
</x-slot:subcopy>
@endif
</x-mail::message>
