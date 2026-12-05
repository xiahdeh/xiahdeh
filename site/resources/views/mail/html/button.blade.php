@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
{{-- The framework button, with the text-decoration, the colour and the weight written on the link AND on a span inside it: mail apps on
     Android (Gmail, Outlook) underline link text again when the rule only comes from the stylesheet. --}}
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener" style="text-decoration:none !important;color:#ffffff !important;"><span class="button-text" style="text-decoration:none !important;color:#ffffff !important;">{!! $slot !!}</span></a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
