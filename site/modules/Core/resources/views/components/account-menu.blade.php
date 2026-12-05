{{-- The member's menu. `side`: the version at the bottom of the side menu (avatar + name, opens upwards).
     Modules add lines under the name (slot account.menu.team) and sub-menus (slot account.menu.items); the language is a sub-menu too. --}}
@props(['user', 'items' => [], 'side' => false])
@php $locales = \Modules\Core\Support\Locales::available(); @endphp
<div @class(['dropdown', 'dropdown--side' => $side]) x-data="dropdown" x-on:keydown.escape.window="escape" x-on:click.outside="close" x-on:close-menus.window="close">
    <button type="button" @class(['avatar-btn', 'avatar-btn--side' => $side]) x-ref="trigger" x-on:click="toggle" x-bind:aria-expanded="open" aria-haspopup="true" aria-label="{{ __('Account menu') }}">
        <x-ui::avatar :name="$user->name" :src="$user->avatarUrl()" />
        @if ($side)
            <span class="avatar-btn__who">
                <strong>{{ $user->name }}</strong>
                <small>{{ $user->email }}</small>
                <small class="avatar-btn__team"><x-ui::zone name="account.menu.team" /></small>
            </span>
            <x-ui::icon name="chevron-up-down" class="avatar-btn__chevron" />
        @endif
    </button>
    <div class="dropdown__panel" x-cloak x-show="open" x-transition.opacity.duration.120ms>
        <div class="pro dropdown__who">
            <div>
                <div class="pro__name">{{ $user->name }}</div>
                <div class="pro__meta">{{ $user->email }}</div>
                <div class="pro__meta"><x-ui::zone name="account.menu.team" /></div>
            </div>
        </div>
        <div class="dropdown__sep"></div>
        @foreach ($items as $item)
            <a class="dropdown__item" href="{{ route($item['route']) }}" wire:navigate.hover x-on:click="close"><x-ui::icon :name="$item['icon']" />{{ __($item['label']) }}</a>
        @endforeach
        <x-ui::zone name="account.menu.items" />
        @if (count($locales) > 1)
            <div class="submenu" x-data="submenu">
                <button type="button" class="dropdown__item submenu__toggle" x-on:click="toggle" x-bind:aria-expanded="open" aria-haspopup="true">
                    <x-ui::icon name="language" />{{ __('Language') }}<x-ui::icon name="chevron-right" class="submenu__chevron" />
                </button>
                <div class="submenu__list" x-show="open" x-cloak>
                    @foreach ($locales as $code => $name)
                        <a class="dropdown__item" href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}" hreflang="{{ $code }}" @if (app()->getLocale() === $code) aria-current="true" @endif>
                            <x-ui::flag :code="$code" />{{ $name }}@if (app()->getLocale() === $code)<x-ui::icon name="check" class="submenu__check" />@endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
        <div class="dropdown__sep"></div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="dropdown__item dropdown__item--danger"><x-ui::icon name="arrow-right-on-rectangle" />{{ __('Log out') }}</button>
        </form>
    </div>
</div>