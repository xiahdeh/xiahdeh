{{-- The strip of tabs of a page that modules fill (Core\Support\Tabs): <x-ui::tabs group="settings" />. Same look as the tabs of "My Bubbles". --}}
@props(['group', 'label' => null])
@php $tabs = app(\Modules\Core\Support\Tabs::class)->tabs($group); @endphp
@if (count($tabs) > 1)
    <nav class="segmented segmented--tabs" aria-label="{{ $label ?? __('Sections') }}">
        @foreach ($tabs as $tab)
            @php $current = \Modules\Core\Support\Nav::matches($tab['pattern'] ?? $tab['route']); @endphp
            <a href="{{ route($tab['route']) }}" wire:navigate.hover @class(['is-active' => $current]) @if ($current) aria-current="page" @endif>{{ __($tab['label']) }}</a>
        @endforeach
    </nav>
@endif
