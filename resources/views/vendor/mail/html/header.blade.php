@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
<table cellpadding="0" cellspacing="0" role="presentation" align="center">
<tr>
<td style="vertical-align: middle;">
<img src="{{ config('mail.brand.logo_url') }}" class="logo" width="40" height="40" alt="{{ config('mail.brand.name') }}">
</td>
<td class="brand-name" style="vertical-align: middle; padding-left: 10px;">
{!! $slot !!}
</td>
</tr>
</table>
</a>
</td>
</tr>
