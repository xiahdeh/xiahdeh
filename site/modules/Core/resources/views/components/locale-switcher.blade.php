{{-- Language links (only when more than one language is configured). A link reloads the page in that language and remembers the choice. --}}
@php $locales = \Modules\Core\Support\Locales::available(); @endphp
@if (count($locales) > 1)
    <nav {{ $attributes->class('locale-switcher') }} aria-label="{{ __('Language') }}">
        @foreach ($locales as $code => $name)
            <a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}" hreflang="{{ $code }}" @if (app()->getLocale() === $code) aria-current="true" @endif><x-ui::flag :code="$code" />{{ $name }}</a>
        @endforeach
    </nav>
@endif
