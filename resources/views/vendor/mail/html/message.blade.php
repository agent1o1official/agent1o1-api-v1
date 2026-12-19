@php
    $brand = config('mail.brand');
@endphp
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="$brand['url']">
{{ $brand['name'] }}
</x-mail::header>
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
**{{ $brand['name'] }}**@if (filled($brand['tagline'])) · {{ $brand['tagline'] }}@endif


[Open {{ $brand['name'] }}]({{ $brand['url'] }})@if (filled($brand['support_email'])) · [{{ $brand['support_email'] }}](mailto:{{ $brand['support_email'] }})@endif


© {{ date('Y') }} {{ $brand['name'] }}. {{ __('All rights reserved.') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
