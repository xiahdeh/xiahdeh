@props(['preheader' => null])
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<style>
.button, .button:hover, .button:active, .button:visited, .button .button-text { text-decoration: none !important; }
/* Dark mode: the same pale-blue / white / blue charter turned into night blue; the blue buttons and the blue booking block keep their colours. The rules need
   !important because the theme is written inline in each element. */
@media (prefers-color-scheme: dark) {
body, .wrapper, .body { background-color: #0d1621 !important; border-color: #0d1621 !important; color: #e8eef5 !important; }
.inner-body { background-color: #16212f !important; border-color: #2a394b !important; box-shadow: none !important; }
h1, h2, h3, p, li, td, .table td { color: #e8eef5 !important; }
a { color: #7cc4ea !important; }
.button, .button-primary, .button-blue, .button-text { color: #ffffff !important; }
.button-primary, .button-blue { background-color: #117db0 !important; border-color: #117db0 !important; }
.subcopy { border-top-color: #2a394b !important; }
.subcopy p, .footer p, .footer a, p.sub { color: #9aa9bb !important; }
.panel-content { background-color: #1d2d40 !important; }
.header a { display: inline-block !important; padding: 8px 14px !important; background-color: #ffffff !important; border-radius: 10px !important; }
td[style*="e6e6dc"], th[style*="e6e6dc"] { border-color: #2a394b !important; }
span[style*="546175"], p[style*="546175"], td[style*="546175"] { color: #9aa9bb !important; }
td[style*="background:#117db0"], table[style*="background:#117db0"], table[style*="background:#117db0"] td, table[style*="background:#117db0"] p, table[style*="background:#117db0"] strong { color: #ffffff !important; }
table[style*="background:#117db0"] a { color: #0e6490 !important; }
}
@media only screen and (max-width: 600px) {
.inner-body {
width: 100% !important;
}

.footer {
width: 100% !important;
}
}

@media only screen and (max-width: 500px) {
.button {
width: 100% !important;
}
}
</style>
{!! $head ?? '' !!}
</head>
<body>
{{-- The preview text (the grey line after the subject in the mailbox) comes first in the page, hidden --}}
@if (filled($preheader))
<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">{{ $preheader }}</div>
@endif

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0" style="border: hidden !important;">
<table class="inner-body" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<!-- Body content -->
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
