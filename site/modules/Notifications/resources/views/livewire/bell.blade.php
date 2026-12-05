<div class="dropdown" x-data="dropdown" x-on:keydown.escape.window="escape" x-on:click.outside="close" wire:poll.30s.visible>
    <button type="button" class="icon-btn icon-btn--counter" x-ref="trigger" x-on:click="toggle" x-bind:aria-expanded="open" aria-haspopup="true" aria-label="{{ __('Notifications') }}{{ $unread ? ' ('.$unread.')' : '' }}" title="{{ __('Notifications') }}">
        <x-ui::icon name="bell" />
        @if ($unread)<span class="counter" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
    </button>

    <div class="dropdown__panel notif-panel" x-cloak x-show="open" x-transition.opacity.duration.120ms>
        <div class="row row--between notif-panel__head">
            <strong>{{ __('Notifications') }}</strong>
            <div class="row">
                @if ($unread)<x-ui::icon-button square variant="primary" icon="envelope-open" :label="__('Mark all as read')" wire:click="markAllRead" />
                @elseif ($items->isNotEmpty())<x-ui::icon-button square icon="envelope" :label="__('Mark all as unread')" wire:click="markAllUnread" />@endif
            </div>
        </div>

        @forelse ($items as $item)
            @include('notifications::partials.item', ['item' => $item, 'key' => 'bn', 'closes' => true])
        @empty
            <p class="muted notif-panel__empty">{{ __('Nothing new for now.') }}</p>
        @endforelse

        <a class="dropdown__item" href="{{ route('notifications.index') }}" wire:navigate x-on:click="close"><x-ui::icon name="list-bullet" />{{ __('See all') }}</a>
    </div>
</div>
