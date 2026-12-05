{{-- The flag of a language (inline SVG: emoji flags do not show on Windows). Decorative: the name of the language is always written next to it. --}}
@props(['code'])
@switch($code)
    @case('fr')
        <svg {{ $attributes->class('flag') }} viewBox="0 0 3 2" aria-hidden="true" focusable="false"><rect width="1" height="2" fill="#0055a4"/><rect x="1" width="1" height="2" fill="#fff"/><rect x="2" width="1" height="2" fill="#ef4135"/></svg>
        @break
    @case('en')
        <svg {{ $attributes->class('flag') }} viewBox="0 0 60 30" aria-hidden="true" focusable="false"><clipPath id="flag-uk-cut"><path d="M30,15h30v15zv15h-30zh-30v-15zv-15h30z"/></clipPath><rect width="60" height="30" fill="#012169"/><path d="M0,0L60,30M60,0L0,30" stroke="#fff" stroke-width="6"/><path d="M0,0L60,30M60,0L0,30" clip-path="url(#flag-uk-cut)" stroke="#c8102e" stroke-width="4"/><path d="M30,0v30M0,15h60" stroke="#fff" stroke-width="10"/><path d="M30,0v30M0,15h60" stroke="#c8102e" stroke-width="6"/></svg>
        @break
    @default
        <x-ui::icon name="language" />
@endswitch
